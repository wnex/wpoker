<?php

namespace App\Models;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use App\Enums\StagesOfRoom;
use App\Services\RoundTiming;
use Orchid\Filters\Filterable;
use Orchid\Screen\AsSource;

/**
 * App\Models\Rooms
 *
 * @property int $id
 * @property string $name
 * @property string $hash
 * @property int $stage
 * @property string $owner
 * @property string $cardset
 * @property array|null $settings
 * @property int|null $active_task_id
 * @property string $password
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Tasks|null $activeTask
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Tasks[] $tasks
 * @property-read int|null $tasks_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms whereActiveTaskId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms whereHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms whereOwner($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms whereStage($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Rooms whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Rooms extends Model {

	use Filterable;
	use AsSource;


	/** @var array */
	protected $fillable = ['name', 'owner', 'active_task_id', 'cardset', 'settings'];

	/** @var array */
	protected $casts = [
		'cardset' => 'array',
		'settings' => 'array',
	];

	protected $appends = ['hasPassword'];
	protected $hidden = ['password'];

	/**
	 * @return void
	 */
	protected static function boot() {
		parent::boot();

		static::creating(function(Model $query) {
			$query->hash = trim(file_get_contents('/proc/sys/kernel/random/uuid'));
		});
	}

	/**
	 * @return \Illuminate\Database\Eloquent\Relations\HasMany
	 */
	public function tasks() {
		return $this->hasMany(Tasks::class, 'room_id');
	}

	/**
	 * @return bool
	 */
	public function getHasPasswordAttribute() {
		return !empty($this->password);
	}

	/**
	 * @return \Illuminate\Database\Eloquent\Relations\HasOne
	 */
	public function activeTask() {
		return $this->hasOne(Tasks::class, 'id', 'active_task_id');
	}

	/**
	 * @return Tasks
	 */
	public function getNextTask() {
		return $this->tasks()->whereNull('story_point')->orderBy('order', 'asc')->firstOrNew([]);
	}

	/**
	 * @return bool
	 */
	public function haveActiveStage() {
		return $this->stage === StagesOfRoom::vote || $this->stage === StagesOfRoom::result;
	}

	/** Serializes room transitions and snapshots across BusinessWorkers. */
	public static function withLockedRoom(string $hash, callable $callback): mixed {
		return DB::transaction(function () use ($hash, $callback) {
			$room = self::where('hash', $hash)->lockForUpdate()->first();
			return $room === null ? null : $callback($room);
		});
	}

	/**
	 * @param  string $user
	 * @return bool
	 */
	public function isOwner($user) {
		return $this->owner === $user;
	}

	/**
	 * @param  string $client_id
	 * @return bool
	 */
	public function clientIsOwner($client_id) {
		return Connections::where('id', $client_id)->where('uid', $this->owner)->exists();
	}

	/**
	 * @param  bool $withVote
	 * @return array
	 */
	public function getRoomUsers($withVote = false)
	{
		$connects = Connections::where('room_id', $this->hash)->distinct('uid')->get();

		$users = [];
		foreach ($connects as $connect) {
			$user = [
				'id' => $connect->id,
				'name' => $connect->name,
				'active' => $connect->active,
				'isVoted' => isset($connect->vote['is_voted']) ? $connect->vote['is_voted'] : false,
				'isOwner' => $this->isOwner($connect['uid']),
				'hasVote' => $connect->vote['has_vote'],
			];

			if ($withVote AND isset($connect->vote['value'])) {
				$user['vote'] = $connect->vote['value'];
				$user['voteView'] = $connect->vote['view'];
			}

			$users[] = $user;
		}

		return $users;
	}

	/**
	 * Значение настройки комнаты с значением по умолчанию.
	 *
	 * @param  string $key
	 * @param  mixed  $default
	 * @return mixed
	 */
	public function setting($key, $default = null) {
		$settings = is_array($this->settings) ? $this->settings : [];

		return array_key_exists($key, $settings) ? $settings[$key] : $default;
	}

	/**
	 * Записать настройку комнаты (остальные ключи сохраняются).
	 *
	 * @param  string $key
	 * @param  mixed  $value
	 * @return Rooms
	 */
	public function setSetting($key, $value) {
		$settings = is_array($this->settings) ? $this->settings : [];
		$settings[$key] = $value;
		$this->settings = $settings;

		return $this;
	}

	/**
	 * Скопировать запрошенный режим анонимности в применённый к текущему раунду.
	 * Вызывается только из VoteStart — поэтому изменение настройки владельцем
	 * действует со следующего раунда и не раскрывает уже скрытые оценки.
	 *
	 * @return Rooms
	 */
	public function applyAnonymousForRound() {
		return $this->setSetting('anonymous_active', (bool) $this->setting('anonymous', false));
	}

	/** Begin a round under the room row lock. Null means an ad hoc vote. */
	public function startVoteRound(?Tasks $task = null): ?Tasks {
		$task ??= $this->getNextTask();
		if (!$task->exists) $task = null;

		$this->stage = StagesOfRoom::vote;
		$this->active_task_id = $task?->id;
		$this->applyAnonymousForRound();
		$this->save();

		$task?->openRound()->save();
		return $task;
	}

	/** Close the active round and clear votes atomically with its stage. */
	public function resetVoteRound(): void {
		$task = $this->activeTask()->first();
		if ($task !== null) {
			if ($task->lastRound() === null) $task->openRound(false);
			$task->closeRound()->save();
		}

		$this->active_task_id = null;
		$this->stage = StagesOfRoom::wait;
		$this->save();
		Connections::where('room_id', $this->hash)->update([
			'vote->is_voted' => false,
			'vote->value' => null,
			'vote->view' => null,
		]);
	}

	/** Reconcile data written before VoteFinish persisted the result stage. */
	public function voteStage(?Tasks $task): int {
		if ($this->stage === StagesOfRoom::vote && $task !== null && !$task->roundIsClosed() && $task->roundSummary() !== null) {
			return StagesOfRoom::result;
		}
		return $this->stage;
	}

	/** @return array{seconds: ?int, partial: bool, running: bool}|null */
	public function voteClock(?Tasks $task): ?array {
		if (!$this->haveActiveStage()) return null;
		if ($task === null) return ['seconds' => null, 'partial' => true, 'running' => false];

		$timing = RoundTiming::measure($task, $this->voteStage($task));
		return ['seconds' => $timing['total_seconds'], 'partial' => $timing['timing_partial'], 'running' => $timing['running']];
	}

	/** @return array{stage: int, task: ?Tasks, anonymous: bool, clock: ?array} */
	public function voteStartedPayload(?Tasks $task): array {
		return [
			'stage' => $this->stage,
			'task' => $task,
			'anonymous' => $this->roundIsAnonymous(),
			'clock' => $this->voteClock($task),
		];
	}

	/**
	 * @return bool
	 */
	public function roundIsAnonymous() {
		return (bool) $this->setting('anonymous_active', false);
	}

	/**
	 * Get the route key for the model.
	 *
	 * @return string
	 */
	public function getRouteKeyName()
	{
		return 'hash';
	}

}

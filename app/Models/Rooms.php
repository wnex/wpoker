<?php

namespace App\Models;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Model;
use App\Enums\StagesOfRoom;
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
		return $this->stage === 1 OR $this->stage === 2;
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

	/**
	 * Начать голосование по следующей неоценённой задаче и открыть раунд.
	 * Используется слушателем VoteStart и удалением активной задачи
	 * (TasksRepository::delete), чтобы побочные действия не расходились.
	 *
	 * @return Tasks|null
	 */
	public function startVoteRound() {
		$this->stage = StagesOfRoom::vote;
		$this->active_task_id = $this->getNextTask()->id;
		$this->applyAnonymousForRound();
		$this->save();

		$task = $this->activeTask()->first();

		if (!is_null($task) AND !is_null($task->id)) {
			$task->openRound();
			$task->save();
		}

		return $task;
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

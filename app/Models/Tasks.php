<?php

namespace App\Models;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Model;
use Orchid\Filters\Filterable;
use Orchid\Screen\AsSource;

/**
 * App\Models\Tasks
 *
 * @property int $id
 * @property string $text
 * @property int $order
 * @property int $room_id
 * @property string|null $story_point
 * @property string|null $story_point_view
 * @property array|null $reactions
 * @property array|null $rounds
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read array $reaction_counts
 * @property-read \App\Models\Rooms $room
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks whereOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks whereRoomId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks whereStoryPoint($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks whereStoryPointView($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks whereText($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Tasks whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Tasks extends Model {

	use Filterable;
	use AsSource;


	/**
	 * Доступные реакции (коды). Эмодзи и подписи живут на клиенте
	 * (resources/js/modules/Reactions.ts), в данных хранятся только коды.
	 *
	 * @var array<int, string>
	 */
	const REACTIONS = ['think', 'risk', 'research', 'clear'];

	/** @var int — сколько последних раундов хранить в JSON (защита от разрастания) */
	const ROUNDS_LIMIT = 50;

	/** @var array */
	protected $fillable = ['text', 'order', 'story_point', 'story_point_view', 'room_id'];

	/** @var array */
	protected $casts = [
		'reactions' => 'array',
		'rounds' => 'array',
	];

	/** @var array */
	protected $hidden = ['reactions', 'rounds'];

	/** @var array */
	protected $appends = ['reaction_counts'];

	/**
	 * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
	 */
	public function room() {
		return $this->belongsTo(Rooms::class, 'room_id');
	}

	/**
	 * Счётчики реакций для клиента: {"think": 2, "risk": 1}.
	 * Связь «реакция → uid» наружу не отдаётся никогда.
	 *
	 * @return array<string, int>
	 */
	public function reactionCounts() {
		$reactions = is_array($this->reactions) ? $this->reactions : [];
		$counts = [];

		foreach (self::REACTIONS as $code) {
			$uids = isset($reactions[$code]) && is_array($reactions[$code]) ? $reactions[$code] : [];
			if (count($uids) > 0) {
				$counts[$code] = count($uids);
			}
		}

		return $counts;
	}

	/**
	 * @return array<string, int>
	 */
	public function getReactionCountsAttribute() {
		return $this->reactionCounts();
	}

	/**
	 * Свои реакции участника (уходят только ему).
	 *
	 * @param  string $uid
	 * @return array<int, string>
	 */
	public function ownReactions($uid) {
		if (empty($uid)) {
			return [];
		}

		$reactions = is_array($this->reactions) ? $this->reactions : [];
		$own = [];

		foreach (self::REACTIONS as $code) {
			$uids = isset($reactions[$code]) && is_array($reactions[$code]) ? $reactions[$code] : [];
			if (in_array($uid, $uids, true)) {
				$own[] = $code;
			}
		}

		return $own;
	}

	/**
	 * Поставить или снять реакцию участника: один uid — не более одного раза на код.
	 *
	 * @param  string $uid
	 * @param  string $code
	 * @return Tasks
	 */
	public function toggleReaction($uid, $code) {
		if (empty($uid) OR !in_array($code, self::REACTIONS, true)) {
			return $this;
		}

		$reactions = is_array($this->reactions) ? $this->reactions : [];
		$uids = isset($reactions[$code]) && is_array($reactions[$code]) ? $reactions[$code] : [];
		$found = array_search($uid, $uids, true);

		if ($found === false) {
			$uids[] = $uid;
		} else {
			unset($uids[$found]);
			$uids = array_values($uids);
		}

		if (count($uids) === 0) {
			unset($reactions[$code]);
		} else {
			$reactions[$code] = $uids;
		}

		$this->reactions = $reactions;

		return $this;
	}

	/**
	 * История раундов голосования по задаче.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function roundsList() {
		return is_array($this->rounds) ? $this->rounds : [];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function lastRound() {
		$rounds = $this->roundsList();

		return count($rounds) === 0 ? null : $rounds[count($rounds) - 1];
	}

	/**
	 * Открыть новый раунд голосования (старт голосования или переголосование).
	 *
	 * @param  bool $withStartTime  false — раунд восстановлен по факту раскрытия,
	 *                              времени старта нет, тайминги не считаются
	 * @return Tasks
	 */
	public function openRound($withStartTime = true) {
		$rounds = $this->roundsList();
		$rounds[] = [
			'started' => $withStartTime ? date('c') : null,
			'revealed' => null,
			'voters' => 0,
			'counts' => [],
			'points' => [],
			'average' => null,
			'cancelled' => false,
			'approved' => null,
			'approved_point' => null,
			'approved_view' => null,
			'events' => [],
		];

		$this->rounds = array_slice($rounds, -self::ROUNDS_LIMIT);

		return $this;
	}

	/**
	 * Зафиксировать раскрытие раунда. Повторный вызов (голос, присланный после
	 * раскрытия) снимок не перезаписывает — иначе показанное распределение
	 * разошлось бы с сохранённым.
	 *
	 * @param  array<string, int>   $counts
	 * @param  int                  $voters
	 * @param  float|null           $average
	 * @param  array<string, mixed> $points  view → point (для расчёта расхождений)
	 * @return bool  true, если раскрытие зафиксировано впервые
	 */
	public function revealRound(array $counts, $voters, $average = null, array $points = []) {
		$rounds = $this->roundsList();

		if (count($rounds) === 0) {
			return false;
		}

		$last = count($rounds) - 1;

		if (!empty($rounds[$last]['revealed']) || $this->roundIsClosed()) {
			return false;
		}

		$rounds[$last]['revealed'] = date('c');
		$rounds[$last]['counts'] = $counts;
		$rounds[$last]['points'] = $points;
		$rounds[$last]['voters'] = (int) $voters;
		$rounds[$last]['average'] = $average;

		$this->rounds = $rounds;

		return true;
	}

	public function roundIsClosed(): bool {
		$round = $this->lastRound();
		return !empty($round['approved']) || !empty($round['cancelled']) || !empty($round['ended']);
	}

	/**
	 * Закрыть последний раунд: подтверждением оценки или отменой.
	 * Уже подтверждённый раунд отменой не перетирается (порядок вызовов
	 * «подтвердил → сброс» в TaskApprove/VoteReset).
	 *
	 * @param  array{point?: string, view?: string}|null $approved
	 * @return Tasks
	 */
	public function closeRound($approved = null) {
		$rounds = $this->roundsList();

		if ($rounds === [] || $this->roundIsClosed()) {
			return $this;
		}

		$last = count($rounds) - 1;

		if (is_array($approved)) {
			$rounds[$last]['approved'] = date('c');
			$rounds[$last]['approved_point'] = isset($approved['point']) ? (string) $approved['point'] : null;
			$rounds[$last]['approved_view'] = isset($approved['view']) ? (string) $approved['view'] : null;
			$rounds[$last]['cancelled'] = false;
		} else {
			$rounds[$last]['cancelled'] = true;
			$rounds[$last]['ended'] = date('c');
		}

		$this->rounds = $rounds;

		return $this;
	}

	/**
	 * Записать сработавшее командное событие в последний раунд (защита от повторов).
	 *
	 * @param  string $key
	 * @return Tasks
	 */
	public function markEvent($key) {
		$rounds = $this->roundsList();

		if (count($rounds) === 0) {
			return $this;
		}

		$last = count($rounds) - 1;
		$events = isset($rounds[$last]['events']) && is_array($rounds[$last]['events']) ? $rounds[$last]['events'] : [];

		if (!in_array($key, $events, true)) {
			$events[] = $key;
		}

		$rounds[$last]['events'] = $events;
		$this->rounds = $rounds;

		return $this;
	}

	/**
	 * Агрегат раскрытого раунда — то, что видит клиент вместо чужих оценок.
	 *
	 * @return array{counts: array<string, int>, voters: int, average: float|null, distinct: int}|null
	 */
	public function roundSummary() {
		$round = $this->lastRound();

		if (is_null($round) OR empty($round['revealed'])) {
			return null;
		}

		$counts = isset($round['counts']) && is_array($round['counts']) ? $round['counts'] : [];

		return [
			'counts' => $counts,
			'voters' => isset($round['voters']) ? (int) $round['voters'] : 0,
			'average' => isset($round['average']) ? $round['average'] : null,
			'distinct' => count($counts),
		];
	}

}

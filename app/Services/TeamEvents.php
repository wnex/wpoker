<?php
namespace App\Services;

use App\Models\Rooms;
use App\Models\Tasks;
use Illuminate\Support\Collection;

/**
 * Командные события: правила и защита от повторов.
 *
 * Чистые правила над задачами комнаты: сервис только решает, какие события
 * сработали, и не рассылает ничего сам. Ключ сработавшего события записывается
 * в раунд задачи (Tasks::markEvent), поэтому повтор после перезагрузки шлюза
 * или страницы не показывается. Событий без персональных наград и очков.
 */
class TeamEvents {

	/** @var int — не более одного события на подтверждение/раскрытие */
	const MAX_PER_TASK = 1;

	/** @var int — «на одной волне»: столько единогласных подряд */
	const SAME_WAVE_STEP = 5;

	/** @var int — «экспресс-планирование»: столько задач */
	const EXPRESS_TASKS = 10;

	/** @var int — «экспресс-планирование»: за столько секунд суммарно */
	const EXPRESS_LIMIT_SECONDS = 600;

	/** @var int — «горячая дискуссия»: столько раундов по задаче */
	const HOT_DISCUSSION_ROUNDS = 5;

	/** @var int — «полный хаос»: столько разных оценок в раунде */
	const CHAOS_VIEWS = 5;

	/** @var int — «есть над чем подумать»: столько реакций 🤔 (код think) */
	const QUESTIONS = 5;

	/** @var int — «нашли общий язык»: такой разброс был в более раннем раунде */
	const SPREAD_FIRST = 3;

	/**
	 * Порядок важности: при ограничении «одно событие на задачу» побеждает
	 * первое найденное сверху.
	 *
	 * @var array<int, string>
	 */
	const PRIORITY = [
		'mutual_understanding',
		'found_common_language',
		'hot_discussion',
		'on_same_wave',
		'express_planning',
		'full_chaos',
		'many_questions',
	];

	/**
	 * События, сработавшие для задачи на данной стадии.
	 *
	 * @param  Rooms                     $room
	 * @param  Collection<int, Tasks>    $tasks  все задачи комнаты (с текущей включительно)
	 * @param  Tasks                     $task   задача, по которой закрывается раунд
	 * @param  string                    $stage  'reveal' | 'approve'
	 * @return array<string, array<string, mixed>>  полный ключ события => параметры для клиента
	 */
	public function candidates(Rooms $room, Collection $tasks, Tasks $task, $stage) {
		if ($room->setting('events', true) === false) {
			return [];
		}

		$found = [];
		$task_id = (int) $task->id;
		$rounds = $task->roundsList();
		$round = $task->lastRound();

		if ($stage === 'reveal') {
			$views = $this->roundViews($round);

			if ($views >= self::CHAOS_VIEWS) {
				$found['full_chaos:'.$task_id] = ['views' => $views];
			}
		} else {
			if (count($rounds) === 1 AND $this->unanimous($round)) {
				$found['mutual_understanding:'.$task_id] = ['count' => $this->voters($round)];
			}

			if (count($rounds) >= self::HOT_DISCUSSION_ROUNDS) {
				$found['hot_discussion:'.$task_id] = ['count' => count($rounds)];
			}

			$spread = 0;

			foreach ($rounds as $item) {
				if (empty($item['revealed'])) {
					continue;
				}

				$spread = max($spread, $this->roundViews($item));
			}

			if ($spread >= self::SPREAD_FIRST AND $this->unanimous($round)) {
				$found['found_common_language:'.$task_id] = ['spread' => $spread];
			}

			$reactions = $task->reactionCounts();

			if (isset($reactions['think']) AND (int) $reactions['think'] >= self::QUESTIONS) {
				$found['many_questions:'.$task_id] = ['count' => (int) $reactions['think']];
			}

			$sequence = $this->approvedSequence($tasks);
			$streak = $this->trailingUnanimous($sequence);

			if ($streak >= self::SAME_WAVE_STEP) {
				$bucket = $streak - $streak % self::SAME_WAVE_STEP;
				$found['on_same_wave:'.$bucket] = ['count' => $bucket];
			}

			$fast = $this->trailingExpress($sequence);

			if ($fast >= self::EXPRESS_TASKS) {
				$bucket = $fast - $fast % self::EXPRESS_TASKS;
				$found['express_planning:'.$bucket] = ['count' => $bucket];
			}
		}

		$result = [];

		foreach (self::PRIORITY as $name) {
			foreach ($found as $key => $params) {
				if (strpos($key, $name.':') !== 0) {
					continue;
				}

				if ($this->alreadyFired($tasks, $key)) {
					continue;
				}

				$result[$key] = $params;
				break 2; // MAX_PER_TASK
			}
		}

		return $result;
	}

	/**
	 * Событие с таким ключом уже показывали в этой комнате?
	 *
	 * @param  Collection<int, Tasks> $tasks
	 * @param  string                 $key
	 * @return bool
	 */
	public function alreadyFired(Collection $tasks, $key) {
		foreach ($tasks as $task) {
			foreach ($task->roundsList() as $round) {
				$events = isset($round['events']) && is_array($round['events']) ? $round['events'] : [];

				if (in_array($key, $events, true)) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param  array<string, mixed>|null $round
	 * @return bool
	 */
	protected function unanimous($round) {
		return !is_null($round) AND $this->voters($round) >= 2 AND $this->roundViews($round) === 1;
	}

	/**
	 * @param  array<string, mixed>|null $round
	 * @return int
	 */
	protected function voters($round) {
		return (is_array($round) && isset($round['voters'])) ? (int) $round['voters'] : 0;
	}

	/**
	 * @param  array<string, mixed>|null $round
	 * @return int
	 */
	protected function roundViews($round) {
		$counts = (is_array($round) && isset($round['counts']) && is_array($round['counts'])) ? $round['counts'] : [];

		return count($counts);
	}

	/**
	 * Подтверждённые задачи в порядке подтверждения.
	 *
	 * @param  Collection<int, Tasks> $tasks
	 * @return array<int, array{round: array<string, mixed>, ts: int}>
	 */
	protected function approvedSequence(Collection $tasks) {
		$sequence = [];

		foreach ($tasks as $task) {
			foreach ($task->roundsList() as $round) {
				if (empty($round['approved'])) {
					continue;
				}

				$ts = strtotime((string) $round['approved']);

				if ($ts !== false) {
					$sequence[] = ['round' => $round, 'ts' => $ts];
				}
			}
		}

		usort($sequence, function(array $a, array $b) {
			return $a['ts'] <=> $b['ts'];
		});

		return $sequence;
	}

	/**
	 * Сколько единогласных задач подряд в конце очереди подтверждений.
	 *
	 * @param  array<int, array{round: array<string, mixed>, ts: int}> $sequence
	 * @return int
	 */
	protected function trailingUnanimous(array $sequence) {
		$count = 0;

		foreach (array_reverse($sequence) as $item) {
			if (!$this->unanimous($item['round'])) {
				break;
			}

			$count++;
		}

		return $count;
	}

	/**
	 * Сколько последних задач подряд уложились в лимит суммарного времени.
	 *
	 * @param  array<int, array{round: array<string, mixed>, ts: int}> $sequence
	 * @return int
	 */
	protected function trailingExpress(array $sequence) {
		$sum = 0;
		$count = 0;

		foreach (array_reverse($sequence) as $item) {
			$started = isset($item['round']['started']) ? strtotime((string) $item['round']['started']) : false;

			if ($started === false) {
				break;
			}

			$seconds = max(0, $item['ts'] - $started);

			if ($sum + $seconds >= self::EXPRESS_LIMIT_SECONDS) {
				break;
			}

			$sum += $seconds;
			$count++;

			if ($count >= self::EXPRESS_TASKS) {
				break;
			}
		}

		return $count;
	}

}

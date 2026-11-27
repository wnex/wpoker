<?php
namespace App\Services;

use App\Models\Rooms;
use App\Models\Tasks;
use Illuminate\Support\Collection;

/**
 * Расчёт статистики комнаты, рекордов и автоматических инсайтов.
 *
 * Класс чистый: на вход — задачи комнаты (модели), на выход — массивы для клиента.
 * Никаких обращений к БД и никаких сохранённых «готовых» показателей: всё
 * выводится из tasks.story_point и tasks.rounds (см. docs/plans/room-insights-plan.md).
 */
class RoomStats {

	/** @var int — минимальная выборка для долей и трендов */
	const INSIGHT_MIN_TASKS = 5;

	/** @var int — сколько последних задач сравниваются с предыдущими */
	const RECENT_TASKS = 5;

	/** @var int — сколько инсайтов показывать */
	const INSIGHTS_LIMIT = 5;

	/**
	 * @param  Rooms                   $room
	 * @param  Collection<int, Tasks>  $tasks
	 * @return array{totals: array<string, mixed>, tasks: array<int, array<string, mixed>>, records: array<int, array<string, mixed>>, insights: array<int, array<string, mixed>>}
	 */
	public function build(Rooms $room, Collection $tasks) {
		$rows = [];

		foreach ($tasks as $task) {
			$rows[] = $this->row($task);
		}

		usort($rows, function(array $a, array $b) {
			return $a['order'] <=> $b['order'];
		});

		$totals = $this->totals($rows);

		return [
			'totals' => $totals,
			'tasks' => $rows,
			'records' => $this->records($rows),
			'insights' => $this->insights($rows, $totals),
		];
	}

	/**
	 * Одна задача: тайминги и снимок раунда, по которому получен результат.
	 *
	 * @param  Tasks $task
	 * @return array<string, mixed>
	 */
	protected function row(Tasks $task) {
		$rounds = $task->roundsList();
		$revealed = null;
		$approved = null;

		foreach ($rounds as $round) {
			if (!empty($round['revealed'])) {
				$revealed = $round;
			}

			if (!empty($round['approved'])) {
				$approved = $round;

			}
		}

		/** @var array<string, mixed>|null $main */
		$main = is_null($approved) ? $revealed : $approved;
		$counts = (!is_null($main) && isset($main['counts']) && is_array($main['counts'])) ? $main['counts'] : [];
		$points = (!is_null($main) && isset($main['points']) && is_array($main['points'])) ? $main['points'] : [];
		$voters = !is_null($main) && isset($main['voters']) ? (int) $main['voters'] : 0;
		$distinct = count($counts);

		$approvedTs = RoundTiming::timestamp($approved['approved'] ?? null);
		$timing = RoundTiming::measure($task);
		unset($timing['running']);

		$series = [];
		$index = 0;

		foreach ($rounds as $round) {
			if (empty($round['revealed'])) {
				continue;
			}

			$index++;
			$series[] = [
				'round' => $index,
				'counts' => isset($round['counts']) && is_array($round['counts']) ? $round['counts'] : [],
				'voters' => isset($round['voters']) ? (int) $round['voters'] : 0,
			];
		}

		return [
			'id' => (int) $task->id,
			'order' => (int) $task->order,
			'text' => mb_substr((string) $task->text, 0, 80),
			'point' => $task->story_point,
			'view' => $task->story_point_view,
			'rounds' => count($rounds),
			'voters' => $voters,
			'distinct' => $distinct,
			'unanimous' => $voters >= 2 AND $distinct === 1,
			'counts' => $counts,
			'points' => $points,
			'round_series' => $series,
			'revealed_rounds' => count($series),
			...$timing,
			'idle' => false, // compatibility: duration alone never implies idle
			'reactions' => $task->reactionCounts(),
			'average' => (!is_null($main) && isset($main['average'])) ? $main['average'] : null,
			'approved_ts' => $approvedTs,
		];
	}

	/**
	 * @param  array<int, array<string, mixed>> $rows
	 * @return array<string, mixed>
	 */
	protected function totals(array $rows) {
		$distribution = [];
		$rated = 0;
		$pointsSum = 0;
		$numericPoints = false;
		$votingSum = $discussionSum = $totalSum = null;
		$completeSum = $timed = $incomplete = 0;
		$roundsSum = 0;
		$roundsTasks = 0;
		$unanimous = 0;
		$withReveal = 0;
		$revoted = $revoteSample = 0;
		$distinctSum = 0;

		foreach ($rows as $row) {
			if (!is_null($row['point'])) {
				$rated++;
				$view = (string) $row['view'];
				$distribution[$view] = isset($distribution[$view]) ? $distribution[$view] + 1 : 1;

				if (is_numeric($row['point']) AND (float) $row['point'] != 0.0) {
					$pointsSum += (float) $row['point'];
					$numericPoints = true;
				}
			}

			$roundsSum += $row['rounds'];

			if ($row['rounds'] > 0) {
				// среднее число раундов считается по задачам, по которым голосовали
				$roundsTasks++;
			}

			if ($row['point'] !== null && $row['round_series'] !== []) {
				$revoteSample++;
				$revoted += count($row['round_series']) > 1 ? 1 : 0;
			}

			if ($row['voters'] > 0) {
				$withReveal++;
				$distinctSum += $row['distinct'];

				if ($row['unanimous']) {
					$unanimous++;
				}
			}

			if ($row['voting_seconds'] !== null) $votingSum = ($votingSum ?? 0) + $row['voting_seconds'];
			if ($row['discussion_seconds'] !== null) $discussionSum = ($discussionSum ?? 0) + $row['discussion_seconds'];
			if ($row['total_seconds'] !== null) $totalSum = ($totalSum ?? 0) + $row['total_seconds'];
			if ($row['timing_partial']) $incomplete++;
			if ($this->hasCompleteTiming($row)) {
				$timed++;
				$completeSum += $row['total_seconds'];
			}
		}

		arsort($distribution);

		return [
			'tasks' => count($rows),
			'rated' => $rated,
			'unrated' => count($rows) - $rated,
			'points_sum' => $numericPoints ? round($pointsSum, 2) : null,
			'numeric_points' => $numericPoints,
			'voting_seconds' => $votingSum,
			'discussion_seconds' => $discussionSum,
			'total_seconds' => $totalSum,
			'avg_task_seconds' => $timed > 0 ? (int) round($completeSum / $timed) : null,
			'timed' => $timed,
			'idle' => 0,
			'incomplete_timing' => $incomplete,
			'avg_rounds' => $roundsTasks > 0 ? round($roundsSum / $roundsTasks, 1) : null,
			'unanimous' => $unanimous,
			'unanimous_percent' => $withReveal >= 2 ? (int) round($unanimous / $withReveal * 100) : null,
			'revoted' => $revoted,
			'revote_sample' => $revoteSample,
			'avg_distinct_views' => $withReveal > 0 ? round($distinctSum / $withReveal, 1) : null,
			'distribution' => $distribution,
			'top_view' => count($distribution) > 0 ? (string) array_key_first($distribution) : null,
		];
	}

	/**
	 * @param  array<int, array<string, mixed>> $rows
	 * @return array<int, array<string, mixed>>
	 */
	protected function records(array $rows) {
		$records = [];

		$timed = array_values(array_filter($rows, function(array $row) {
			return $this->hasCompleteTiming($row) && $row['voters'] >= 2;
		}));

		if (count($timed) > 0) {
			$records[] = $this->record('fastest', $timed, 'total_seconds', 'min', 'seconds');
			$records[] = $this->record('slowest', $timed, 'total_seconds', 'max', 'seconds');
		}

		$revealed = array_values(array_filter($rows, function(array $row) {
			return $row['voters'] >= 2;
		}));

		if (count($revealed) > 0) {
			$disputed = $this->record('most_disputed', $revealed, 'distinct', 'max', 'count');

			if ($disputed['value'] >= 2) {
				$records[] = $disputed;
			}

			$rounds = $this->record('most_rounds', $revealed, 'revealed_rounds', 'max', 'count');

			if ($rounds['value'] > 1) {
				$records[] = $rounds;
			}
		}

		$discussed = array_values(array_filter($rows, function(array $row) {
			return $this->hasCompleteTiming($row) && $row['discussion_seconds'] !== null && $row['voters'] >= 2;
		}));

		if (count($discussed) > 0) {
			$records[] = $this->record('longest_discussion', $discussed, 'discussion_seconds', 'max', 'seconds');
		}

		$spread = array_values(array_filter($rows, function(array $row) {
			return $row['voters'] >= 2 AND count($this->numericPoints($row)) >= 2;
		}));

		if (count($spread) > 0) {
			$best = null;

			foreach ($spread as $row) {
				$points = $this->numericPoints($row);
				$value = max($points) - min($points);
				$best = $this->better($best, $value, $row['id']);
			}

			$ids = $this->bestIds($spread, $best['value'], function(array $row) {
				$points = $this->numericPoints($row);

				return max($points) - min($points);
			});

			$records[] = ['key' => 'biggest_spread', 'task_ids' => $ids, 'value' => $best['value'], 'unit' => 'points', 'params' => []];
		}

		$unexpected = array_values(array_filter($rows, function(array $row) {
			return !is_null($row['approved_ts']) AND $row['distinct'] > 1 AND count($this->numericPoints($row)) >= 2;
		}));

		if (count($unexpected) > 0) {
			$best = null;
			$params = [];

			foreach ($unexpected as $row) {
				$popular = $this->popularPoint($row);
				$confirmed = is_numeric($row['point']) ? (float) $row['point'] : null;

				if (is_null($popular) OR is_null($confirmed)) {
					continue;
				}

				$value = abs($confirmed - $popular);
				$candidate = $this->better($best, $value, $row['id']);

				if ($candidate !== $best) {
					$best = $candidate;
					$params = ['confirmed' => (string) $row['view'], 'popular' => (string) $this->popularView($row)];
				}
			}

			if (!is_null($best) AND $best['value'] > 0) {
				$records[] = ['key' => 'most_unexpected', 'task_ids' => [$best['id']], 'value' => $best['value'], 'unit' => 'points', 'params' => $params];
			}
		}

		$streak = $this->unanimousStreak($rows);

		if ($streak['count'] >= 2 AND count($streak['ids']) > 0) {
			$records[] = ['key' => 'longest_unanimous_streak', 'task_ids' => $streak['ids'], 'value' => $streak['count'], 'unit' => 'tasks', 'params' => []];
		}

		$reacted = array_values(array_filter($rows, function(array $row) {
			return array_sum($row['reactions']) > 0;
		}));

		if (count($reacted) > 0) {
			$best = null;

			foreach ($reacted as $row) {
				$best = $this->better($best, array_sum($row['reactions']), $row['id']);
			}

			$ids = $this->bestIds($reacted, $best['value'], function(array $row) {
				return array_sum($row['reactions']);
			});

			$records[] = ['key' => 'most_reacted', 'task_ids' => $ids, 'value' => $best['value'], 'unit' => 'count', 'params' => []];
		}

		$questions = array_values(array_filter($rows, function(array $row) {
			return !empty($row['reactions']['think']);
		}));

		if (count($questions) > 0) {
			$best = null;

			foreach ($questions as $row) {
				$best = $this->better($best, (int) $row['reactions']['think'], $row['id']);
			}

			$ids = $this->bestIds($questions, $best['value'], function(array $row) {
				return (int) ($row['reactions']['think'] ?? 0);
			});

			$records[] = ['key' => 'most_questions', 'task_ids' => $ids, 'value' => $best['value'], 'unit' => 'count', 'params' => []];
		}

		return $records;
	}

	/**
	 * @param  array<int, array<string, mixed>> $rows
	 * @param  array<string, mixed>             $totals
	 * @return array<int, array<string, mixed>>
	 */
	protected function insights(array $rows, array $totals) {
		$insights = [];
		// Сравниваем только оценённые задачи с командным раскрытием.
		$team = array_filter($rows, fn ($row) => $row['point'] !== null && $row['voters'] >= 2);
		$agreed = count(array_filter($team, fn ($row) => $row['revealed_rounds'] === 1 && $row['unanimous']));
		if (count($team) >= self::INSIGHT_MIN_TASKS && $agreed >= 2) {
			$insights[] = ['key' => 'unanimous_first_round', 'params' => ['agreed' => $agreed, 'total' => count($team)]];
		}

		// динамика времени последних задач
		$timed = array_values(array_filter($rows, function(array $row) {
			return $this->hasCompleteTiming($row) && $row['approved_ts'] !== null && $row['voters'] >= 2;
		}));

		usort($timed, function(array $a, array $b) {
			return [$a['approved_ts'], $a['id']] <=> [$b['approved_ts'], $b['id']];
		});

		if (count($timed) >= self::RECENT_TASKS * 2) {
			$recent = array_slice($timed, -self::RECENT_TASKS);
			$previous = array_slice($timed, -self::RECENT_TASKS * 2, self::RECENT_TASKS);
			$recentAvg = $this->avgSeconds($recent);
			$previousAvg = $this->avgSeconds($previous);

			if ($previousAvg > 0 AND $recentAvg > 0) {
				$change = (int) round(($recentAvg - $previousAvg) / $previousAvg * 100);

				if (abs($change) >= 20 && abs($recentAvg - $previousAvg) >= 15) {
					$insights[] = [
						'key' => $change < 0 ? 'recent_faster' : 'recent_slower',
						'params' => ['percent' => abs($change)],
					];
				}
			}
		}

		$sample = $totals['revote_sample'];
		$revoted = $totals['revoted'];
		if ($sample >= self::INSIGHT_MIN_TASKS && $revoted >= 2) {
			$insights[] = ['key' => 'revote_share', 'params' => [
				'revoted' => $revoted,
				'total' => $sample,
				'percent' => round($revoted / $sample * 100, 1),
			]];
		}

		// задачи с отметками риска
		$risky = 0;

		foreach ($rows as $row) {
			$marks = (int) ($row['reactions']['think'] ?? 0) + (int) ($row['reactions']['risk'] ?? 0);

			if ($marks >= 2) {
				$risky++;
			}
		}

		if ($risky >= 2) {
			$insights[] = ['key' => 'risk_marks', 'params' => ['count' => $risky]];
		}

		return array_slice($insights, 0, self::INSIGHTS_LIMIT);
	}

	/**
	 * Рекорд по массиву строк: минимальное или максимальное значение поля.
	 *
	 * @param  string $key
	 * @param  array<int, array<string, mixed>> $rows
	 * @param  string $field
	 * @param  string $mode  'min'|'max'
	 * @param  string $unit
	 * @return array<string, mixed>
	 */
	protected function record($key, array $rows, $field, $mode, $unit) {
		$value = null;

		foreach ($rows as $row) {
			if (is_null($row[$field])) {
				continue;
			}

			if (is_null($value) OR ($mode === 'min' ? $row[$field] < $value : $row[$field] > $value)) {
				$value = $row[$field];
			}
		}

		$ids = [];

		foreach ($rows as $row) {
			if (!is_null($row[$field]) AND $row[$field] == $value) {
				$ids[] = $row['id'];
			}
		}

		return ['key' => $key, 'task_ids' => $ids, 'value' => $value, 'unit' => $unit, 'params' => []];
	}

	/**
	 * Лучшая (или первая равная) строка по значению.
	 *
	 * @param  array<string, mixed>|null $current
	 * @param  int|float                 $value
	 * @param  int                       $id
	 * @param  array<string, mixed>|null $row
	 * @return array<string, mixed>|null
	 */
	protected function better($current, $value, $id, $row = null) {
		if (is_null($current) OR $value > $current['value']) {
			return ['value' => $value, 'id' => $id, 'row' => $row];
		}

		return $current;
	}

	/**
	 * @param  array<int, array<string, mixed>> $rows
	 * @param  int|float                        $value
	 * @param  callable                         $getter
	 * @return array<int, int>
	 */
	protected function bestIds(array $rows, $value, $getter) {
		$ids = [];

		foreach ($rows as $row) {
			if ($getter($row) == $value) {
				$ids[] = $row['id'];
			}
		}

		return $ids;
	}

	/**
	 * @param  array<string, mixed> $row
	 * @return array<int, float>
	 */
	protected function numericPoints(array $row) {
		$points = [];

		foreach ($row['points'] as $point) {
			if (is_numeric($point)) {
				$points[] = (float) $point;
			}
		}

		return $points;
	}

	/**
	 * @param  array<string, mixed> $row
	 * @return float|null
	 */
	protected function popularPoint(array $row) {
		$view = $this->popularView($row);

		if (is_null($view) OR !isset($row['points'][$view]) OR !is_numeric($row['points'][$view])) {
			return null;
		}

		return (float) $row['points'][$view];
	}

	/**
	 * @param  array<string, mixed> $row
	 * @return string|null
	 */
	protected function popularView(array $row) {
		$counts = $row['counts'];

		if (count($counts) === 0) {
			return null;
		}

		arsort($counts);

		return (string) array_key_first($counts);
	}

	/**
	 * Самая длинная серия единогласных задач подряд (по времени подтверждения).
	 *
	 * @param  array<int, array<string, mixed>> $rows
	 * @return array{count: int, ids: array<int, int>}
	 */
	protected function unanimousStreak(array $rows) {
		$approved = array_values(array_filter($rows, function(array $row) {
			return !is_null($row['approved_ts']);
		}));

		usort($approved, function(array $a, array $b) {
			return [$a['approved_ts'], $a['id']] <=> [$b['approved_ts'], $b['id']];
		});

		$best = $current = [];
		foreach ($approved as $row) {
			if (!$row['unanimous']) {
				$current = [];
				continue;
			}
			$current[] = $row['id'];
			if (count($current) > count($best)) $best = $current;
		}
		return ['count' => count($best), 'ids' => $best];
	}

	/**
	 * @param  array<int, array<string, mixed>> $rows
	 * @return int
	 */
	protected function avgSeconds(array $rows) {
		if (count($rows) === 0) {
			return 0;
		}

		$sum = 0;

		foreach ($rows as $row) {
			$sum += (int) $row['total_seconds'];
		}

		return (int) round($sum / count($rows));
	}

	private function hasCompleteTiming(array $row): bool {
		return $row['point'] !== null && !$row['timing_partial'] && $row['total_seconds'] !== null;
	}
}

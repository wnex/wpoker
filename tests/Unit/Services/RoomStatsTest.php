<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Models\Rooms;
use App\Models\Tasks;
use App\Services\RoomStats;

class RoomStatsTest extends TestCase
{
	/** @var RoomStats */
	private $stats;

	protected function setUp(): void
	{
		parent::setUp();

		$this->stats = new RoomStats;
	}

	/**
	 * @test
	 * @return void
	 */
	public function EmptyRoomTest()
	{
		$result = $this->stats->build(new Rooms, collect([]));

		$this->assertTrue($result['totals']['tasks'] === 0);
		$this->assertTrue($result['totals']['rated'] === 0);
		$this->assertTrue($result['totals']['total_seconds'] === null);
		$this->assertTrue($result['totals']['avg_rounds'] === null);
		$this->assertTrue($result['totals']['unanimous_percent'] === null);
		$this->assertTrue(count($result['records']) === 0);
		$this->assertTrue(count($result['insights']) === 0);
	}

	/**
	 * @test
	 * @return void
	 */
	public function TotalsTest()
	{
		$tasks = collect([
			$this->task(1, '5', '5', [$this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['5' => 3], 3, 5, '2026-11-15T10:07:00+00:00', '5', '5')]),
			$this->task(2, '8', '8', [$this->round('2026-11-15T10:10:00+00:00', '2026-11-15T10:11:00+00:00', ['5' => 1, '8' => 2], 3, 7, '2026-11-15T10:12:00+00:00', '8', '8')]),
			$this->task(3, null, null, []),
		]);

		$result = $this->stats->build(new Rooms, $tasks);

		$this->assertTrue($result['totals']['tasks'] === 3);
		$this->assertTrue($result['totals']['rated'] === 2);
		$this->assertTrue($result['totals']['unrated'] === 1);
		$this->assertTrue($result['totals']['distribution'] === ['5' => 1, '8' => 1]);
		$this->assertTrue($result['totals']['points_sum'] === 13.0);
		$this->assertTrue($result['totals']['numeric_points'] === true);
		$this->assertTrue($result['totals']['unanimous'] === 1);
		$this->assertTrue($result['totals']['unanimous_percent'] === 50);
		$this->assertTrue($result['totals']['avg_rounds'] === 1.0);
		$this->assertTrue($result['totals']['avg_distinct_views'] === 1.5);
	}

	/**
	 * @test
	 * @return void
	 */
	public function AvgRoundsIgnoresUntouchedTasksTest()
	{
		$round = $this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['5' => 2], 2, 5, '2026-11-15T10:06:00+00:00', '5', '5');

		$tasks = collect([
			$this->task(1, '5', '5', [$round]),
			// голосование уже начато, но задача ещё без оценки
			$this->task(2, null, null, [$this->round('2026-11-15T10:10:00+00:00', null, [], 0, null, null, null, null)]),
			// по этой задаче раундов вообще не было
			$this->task(3, null, null, []),
		]);

		$result = $this->stats->build(new Rooms, $tasks);

		$this->assertTrue($result['totals']['avg_rounds'] === 1.0);
		$this->assertTrue($result['totals']['revoted'] === 0);
	}

	/**
	 * @test
	 * @return void
	 */
	public function TimingsTest()
	{
		$tasks = collect([
			$this->task(1, '5', '5', [$this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['5' => 2], 2, 5, '2026-11-15T10:07:00+00:00', '5', '5')]),
		]);

		$result = $this->stats->build(new Rooms, $tasks);

		$this->assertTrue($result['totals']['voting_seconds'] === 300);
		$this->assertTrue($result['totals']['discussion_seconds'] === 120);
		$this->assertTrue($result['totals']['total_seconds'] === 420);
		$this->assertTrue($result['totals']['avg_task_seconds'] === 420);
		$this->assertTrue($result['tasks'][0]['voting_seconds'] === 300);
	}

	/**
	 * @test
	 * @return void
	 */
	public function HourLongTaskIsIncludedInAveragesAndRecordsTest()
	{
		$tasks = collect([
			$this->task(1, '5', '5', [$this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['5' => 2], 2, 5, '2026-11-15T10:06:00+00:00', '5', '5')]),
			$this->task(2, '8', '8', [$this->round('2026-11-15T11:00:00+00:00', '2026-11-15T11:05:00+00:00', ['8' => 2], 2, 8, '2026-11-15T12:00:00+00:00', '8', '8')]),
		]);

		$result = $this->stats->build(new Rooms, $tasks);

		$this->assertSame(2, $result['totals']['timed']);
		$this->assertSame(3960, $result['totals']['total_seconds']);
		$this->assertSame(1980, $result['totals']['avg_task_seconds']);
		$this->assertSame(3600, $result['tasks'][1]['total_seconds']);
		$this->assertSame(3600, array_column($result['records'], 'value', 'key')['slowest']);
	}

	/**
	 * @test
	 * @return void
	 */
	public function NonNumericCardSetHasNoNumbersTest()
	{
		$tasks = collect([
			$this->task(1, '0', 'Yes', [$this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['Yes' => 2], 2, null, '2026-11-15T10:06:00+00:00', '0', 'Yes')]),
			$this->task(2, '0', 'No', [$this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['No' => 2], 2, null, '2026-11-15T10:06:00+00:00', '0', 'No')]),
		]);

		$result = $this->stats->build(new Rooms, $tasks);

		$this->assertTrue($result['totals']['numeric_points'] === false);
		$this->assertTrue($result['totals']['points_sum'] === null);
		$this->assertTrue(count($result['totals']['distribution']) === 2);
	}

	/**
	 * @test
	 * @return void
	 */
	public function UnanimousRequiresTwoVotersTest()
	{
		$tasks = collect([
			$this->task(1, '5', '5', [$this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['5' => 1], 1, 5, '2026-11-15T10:06:00+00:00', '5', '5')]),
		]);

		$result = $this->stats->build(new Rooms, $tasks);

		$this->assertTrue($result['totals']['unanimous'] === 0);
		$this->assertTrue($result['totals']['unanimous_percent'] === null);
		$this->assertTrue($result['tasks'][0]['unanimous'] === false);
	}

	/**
	 * @test
	 * @return void
	 */
	public function RecordsTiesAndShortageTest()
	{
		$round = $this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['5' => 1, '8' => 1], 2, 6.5, '2026-11-15T10:06:00+00:00', '5', '5');

		$tasks = collect([
			$this->task(1, '5', '5', [$round]),
			$this->task(2, '5', '5', [$round]),
		]);

		$result = $this->stats->build(new Rooms, $tasks);
		$records = [];

		foreach ($result['records'] as $record) {
			$records[$record['key']] = $record;
		}

		// одинаковое время у двух задач — рекорд ссылается на обе
		$this->assertTrue(isset($records['fastest']));
		$this->assertTrue(count($records['fastest']['task_ids']) === 2);
		$this->assertTrue($records['fastest']['value'] === 360);
		$this->assertTrue($records['most_disputed']['value'] === 2);

		// единогласных серий и реакций нет — этих рекордов быть не должно
		$this->assertTrue(!isset($records['longest_unanimous_streak']));
		$this->assertTrue(!isset($records['most_reacted']));
		$this->assertTrue(!isset($records['most_unexpected']));
	}

	/**
	 * @test
	 * @return void
	 */
	public function MostUnexpectedRecordTest()
	{
		$tasks = collect([
			$this->task(1, '8', '8', [$this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['3' => 3, '8' => 1], 4, 4.25, '2026-11-15T10:06:00+00:00', '8', '8')]),
		]);

		$result = $this->stats->build(new Rooms, $tasks);
		$records = [];

		foreach ($result['records'] as $record) {
			$records[$record['key']] = $record;
		}

		$this->assertTrue(isset($records['most_unexpected']));
		$this->assertTrue($records['most_unexpected']['value'] === 5.0);
		$this->assertTrue($records['most_unexpected']['params']['confirmed'] === '8');
		$this->assertTrue($records['most_unexpected']['params']['popular'] === '3');
	}

	/**
	 * @test
	 * @return void
	 */
	public function ReactionRecordsTest()
	{
		$tasks = collect([
			$this->task(1, '5', '5', [], ['think' => ['a', 'b', 'c', 'd', 'e'], 'risk' => ['a']]),
			$this->task(2, '5', '5', [], ['think' => ['a']]),
		]);

		$result = $this->stats->build(new Rooms, $tasks);
		$records = [];

		foreach ($result['records'] as $record) {
			$records[$record['key']] = $record;
		}

		$this->assertTrue($records['most_reacted']['value'] === 6);
		$this->assertTrue($records['most_reacted']['task_ids'] === [1]);
		$this->assertTrue($records['most_questions']['value'] === 5);
	}

	/**
	 * @test
	 * @return void
	 */
	public function InsightsNeedEnoughDataTest()
	{
		$unanimous = $this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['5' => 2], 2, 5, '2026-11-15T10:06:00+00:00', '5', '5');

		$few = collect([$this->task(1, '5', '5', [$unanimous])]);
		$result = $this->stats->build(new Rooms, $few);

		// три задачи — меньше минимальной выборки: наблюдений о долях нет
		$this->assertTrue(count($result['insights']) === 0);

		$many = collect([]);

		for ($i = 1; $i <= 6; $i++) {
			$many->push($this->task($i, '5', '5', [$unanimous]));
		}

		$result = $this->stats->build(new Rooms, $many);
		$keys = [];

		foreach ($result['insights'] as $insight) {
			$keys[] = $insight['key'];
		}

		$this->assertTrue(in_array('unanimous_first_round', $keys, true));
		$this->assertNotContains('unanimous_streak', $keys); // already shown as a record
		$this->assertTrue(count($result['insights']) <= RoomStats::INSIGHTS_LIMIT);
	}

	/**
	 * @test
	 * @return void
	 */
	public function RevoteInsightTest()
	{
		$first = $this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['5' => 1, '8' => 1], 2, 6.5, null, null, null);
		$second = $this->round('2026-11-15T10:06:00+00:00', '2026-11-15T10:08:00+00:00', ['8' => 2], 2, 8, '2026-11-15T10:09:00+00:00', '8', '8');

		$tasks = collect([]);

		for ($i = 1; $i <= 5; $i++) {
			$tasks->push($this->task($i, '8', '8', $i === 1 ? [$first, $second] : [$second]));
		}

		$result = $this->stats->build(new Rooms, $tasks);
		$keys = [];

		foreach ($result['insights'] as $insight) {
			$keys[] = $insight['key'];
		}

		$this->assertTrue($result['totals']['revoted'] === 1);
		$this->assertNotContains('revote_share', $keys);

		// задача с двумя раундами: в сравнении участвует средняя раскрытого раунда
		$this->assertTrue($result['tasks'][0]['average'] === 8);
		$this->assertTrue($result['tasks'][0]['rounds'] === 2);
	}

	/**
	 * @test
	 * @return void
	 */
	public function ResultsAreOrderedByTaskOrderTest()
	{
		$round = $this->round('2026-11-15T10:00:00+00:00', '2026-11-15T10:05:00+00:00', ['5' => 2], 2, 5, '2026-11-15T10:06:00+00:00', '5', '5');

		$tasks = collect([
			$this->task(2, '5', '5', [$round]),
			$this->task(1, '5', '5', [$round]),
		]);

		$result = $this->stats->build(new Rooms, $tasks);

		$this->assertTrue($result['tasks'][0]['id'] === 1);
		$this->assertTrue($result['tasks'][1]['id'] === 2);
	}

	/**
	 * @param  int         $id
	 * @param  string|null $point
	 * @param  string|null $view
	 * @param  array       $rounds
	 * @param  array       $reactions
	 * @return Tasks
	 */
	private function task($id, $point, $view, array $rounds, array $reactions = [])
	{
		$task = new Tasks;
		$task->id = $id;
		$task->order = $id;
		$task->text = 'Task '.$id;
		$task->story_point = $point;
		$task->story_point_view = $view;
		$task->rounds = $rounds;
		$task->reactions = $reactions;

		return $task;
	}

	/**
	 * @param  string      $started
	 * @param  string|null $revealed
	 * @param  array       $counts
	 * @param  int         $voters
	 * @param  float|null  $average
	 * @param  string|null $approved
	 * @param  string|null $point
	 * @param  string|null $view
	 * @return array<string, mixed>
	 */
	private function round($started, $revealed, array $counts, $voters, $average, $approved, $point, $view)
	{
		$points = [];

		foreach ($counts as $count_view => $count) {
			$points[$count_view] = is_numeric($count_view) ? (float) $count_view : null;
		}

		return [
			'started' => $started,
			'revealed' => $revealed,
			'voters' => $voters,
			'counts' => $counts,
			'points' => $points,
			'average' => $average,
			'cancelled' => false,
			'approved' => $approved,
			'approved_point' => $point,
			'approved_view' => $view,
			'events' => [],
		];
	}
	public function testMultipleRoundsExcludeGapsAndIncludeCancelledVoting(): void
	{
		$cancelled = ['started' => '2026-11-15T09:00:00Z', 'cancelled' => true, 'ended' => '2026-11-15T09:02:00Z'];
		$first = $this->round('2026-11-15T10:00:00Z', '2026-11-15T10:05:00Z', ['5' => 1, '8' => 1], 2, 6.5, null, null, null);
		$first['cancelled'] = true;
		$first['ended'] = '2026-11-15T10:06:00Z';
		$last = $this->round('2026-11-15T11:00:00Z', '2026-11-15T11:02:00Z', ['8' => 2], 2, 8, '2026-11-15T11:03:00Z', '8', '8');
		$result = $this->stats->build(new Rooms, collect([$this->task(1, '8', '8', [$cancelled, $first, $last])]));
		$row = $result['tasks'][0];
		$this->assertSame(540, $row['voting_seconds']);
		$this->assertSame(120, $row['discussion_seconds']);
		$this->assertSame(660, $row['total_seconds']);
		$this->assertFalse($row['timing_partial']);
		$this->assertSame(1, $result['totals']['revoted']);
	}

	public function testPartialHistoryShowsMeasuredDiscussionWithoutInventingVotingTime(): void
	{
		$round = $this->round(null, '2026-11-15T10:05:00Z', ['5' => 2], 2, 5, '2026-11-15T10:06:00Z', '5', '5');
		$legacy = ['started' => '2026-11-15T09:00:00Z', 'cancelled' => true];
		$result = $this->stats->build(new Rooms, collect([$this->task(1, '5', '5', [$legacy, $round])]));
		$this->assertNull($result['totals']['voting_seconds']);
		$this->assertSame(60, $result['totals']['total_seconds']);
		$this->assertNull($result['totals']['avg_task_seconds']);
		$this->assertSame(1, $result['totals']['incomplete_timing']);
		$this->assertTrue($result['tasks'][0]['timing_partial']);
		$this->assertNotContains('fastest', array_column($result['records'], 'key'));
		$this->assertNotContains('longest_discussion', array_column($result['records'], 'key'));
		$this->assertSame(0, $result['totals']['revoted']);
	}

	public function testRevoteShareUsesOnlyRatedTasksWithRevealedRounds(): void
	{
		$first = $this->round('2026-11-15T10:00:00Z', '2026-11-15T10:05:00Z', ['5' => 1, '8' => 1], 2, 6.5, null, null, null);
		$last = $this->round('2026-11-15T11:00:00Z', '2026-11-15T11:02:00Z', ['8' => 2], 2, 8, '2026-11-15T11:03:00Z', '8', '8');
		$tasks = collect([
			$this->task(1, '8', '8', [$first, $last]), $this->task(2, '8', '8', [$first, $last]),
			$this->task(3, '8', '8', [$last]), $this->task(4, '8', '8', [$last]), $this->task(5, '8', '8', [$last]),
			$this->task(6, null, null, [$first, $last]), $this->task(7, '8', '8', []),
		]);
		$result = $this->stats->build(new Rooms, $tasks);
		$this->assertSame(2, $result['totals']['revoted']);
		$this->assertSame(['revoted' => 2, 'total' => 5, 'percent' => 40.0], array_column($result['insights'], 'params', 'key')['revote_share'] ?? null);
	}
	public function testHistoricallyOverlappingRoundsAreNotCountedTwice(): void
	{
		$first = ['started' => '2026-11-15T09:00:00Z', 'cancelled' => true, 'ended' => '2026-11-15T09:15:00Z'];
		$last = $this->round('2026-11-15T09:05:00Z', '2026-11-15T09:08:00Z', ['5' => 2], 2, 5, '2026-11-15T09:10:00Z', '5', '5');
		$result = $this->stats->build(new Rooms, collect([$this->task(1, '5', '5', [$first, $last])]));
		$this->assertSame(300, $result['tasks'][0]['total_seconds']);
		$this->assertTrue($result['tasks'][0]['timing_partial']);
		$this->assertNull($result['totals']['avg_task_seconds']);
	}
	public function testApprovalWithoutRevealIsTimedOnlyForAnExplicitSkip(): void
	{
		$legacy = $this->round('2026-11-15T10:00:00Z', null, [], 0, null, '2026-11-15T10:05:00Z', '5', '5');
		$skipped = $this->round('2026-11-15T11:00:00Z', null, [], 0, null, '2026-11-15T11:05:00Z', '0', 'skipped');
		$result = $this->stats->build(new Rooms, collect([$this->task(1, '5', '5', [$legacy]), $this->task(2, '0', 'skipped', [$skipped])]));
		$this->assertNull($result['tasks'][0]['total_seconds']);
		$this->assertTrue($result['tasks'][0]['timing_partial']);
		$this->assertSame(300, $result['tasks'][1]['voting_seconds']);
		$this->assertNull($result['tasks'][1]['discussion_seconds']);
	}
}

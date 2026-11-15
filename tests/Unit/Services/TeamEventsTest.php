<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Models\Rooms;
use App\Models\Tasks;
use App\Services\TeamEvents;

class TeamEventsTest extends TestCase
{
	/** @var TeamEvents */
	private $events;

	protected function setUp(): void
	{
		parent::setUp();

		$this->events = new TeamEvents;
	}

	/**
	 * @test
	 * @return void
	 */
	public function MutualUnderstandingTest()
	{
		$task = $this->task(1, [$this->round(['5' => 2], 2, '2026-11-15T10:06:00+00:00')]);

		$this->assertTrue($this->has($this->keys($this->events->candidates($this->room(), collect([$task]), $task, 'approve')), 'mutual_understanding'));

		// один голос — не единогласие
		$lonely = $this->task(2, [$this->round(['5' => 1], 1, '2026-11-15T10:06:00+00:00')]);

		$this->assertTrue(count($this->events->candidates($this->room(), collect([$lonely]), $lonely, 'approve')) === 0);
	}

	/**
	 * @test
	 * @return void
	 */
	public function HotDiscussionTest()
	{
		$rounds = [];

		for ($i = 0; $i < 4; $i++) {
			$rounds[] = $this->round(['5' => 1, '8' => 1], 2, null);
		}

		$four = $this->task(1, $rounds);

		$this->assertTrue(count($this->events->candidates($this->room(), collect([$four]), $four, 'approve')) === 0);

		$rounds[] = $this->round(['5' => 1, '8' => 1], 2, '2026-11-15T10:30:00+00:00');
		$five = $this->task(2, $rounds);

		$this->assertTrue($this->has($this->keys($this->events->candidates($this->room(), collect([$five]), $five, 'approve')), 'hot_discussion'));
	}

	/**
	 * @test
	 * @return void
	 */
	public function FullChaosTest()
	{
		$counts = ['1' => 1, '2' => 1, '3' => 1, '5' => 1, '8' => 1];
		$task = $this->task(1, [$this->round($counts, 5, null)]);

		$this->assertTrue($this->has($this->keys($this->events->candidates($this->room(), collect([$task]), $task, 'reveal')), 'full_chaos'));

		// на стадии подтверждения событие раскрытия не повторяется
		$this->assertTrue(!$this->has($this->keys($this->events->candidates($this->room(), collect([$task]), $task, 'approve')), 'full_chaos'));

		$calm = $this->task(2, [$this->round(['5' => 4], 4, null)]);

		$this->assertTrue(count($this->events->candidates($this->room(), collect([$calm]), $calm, 'reveal')) === 0);
	}

	/**
	 * @test
	 * @return void
	 */
	public function QuestionsTest()
	{
		$task = $this->task(1, [], ['think' => ['a', 'b', 'c', 'd', 'e']]);

		$this->assertTrue($this->has($this->keys($this->events->candidates($this->room(), collect([$task]), $task, 'approve')), 'many_questions'));

		$few = $this->task(2, [], ['think' => ['a', 'b']]);

		$this->assertTrue(count($this->events->candidates($this->room(), collect([$few]), $few, 'approve')) === 0);
	}

	/**
	 * @test
	 * @return void
	 */
	public function FoundCommonLanguageTest()
	{
		$spread = $this->round(['1' => 1, '5' => 1, '8' => 1], 3, null);
		$final = $this->round(['5' => 3], 3, '2026-11-15T10:20:00+00:00');

		$task = $this->task(1, [$spread, $final]);

		$this->assertTrue($this->has($this->keys($this->events->candidates($this->room(), collect([$task]), $task, 'approve')), 'found_common_language'));
	}

	/**
	 * @test
	 * @return void
	 */
	public function SameWaveFiresOnceTest()
	{
		$tasks = collect([]);

		// у каждой задачи два раунда: событий уровня задачи не будет, остаётся серия
		for ($i = 1; $i <= 5; $i++) {
			$tasks->push($this->task($i, [
				$this->round(['5' => 1, '8' => 1], 2, null),
				$this->round(['5' => 2], 2, '2026-11-15T10:0'.$i.':00+00:00'),
			]));
		}

		$task = $tasks->last();
		$events = $this->events->candidates($this->room(), $tasks, $task, 'approve');

		$this->assertTrue($this->has($this->keys($events), 'on_same_wave'));
		$this->assertTrue($events['on_same_wave:5']['count'] === 5);

		// ключ записан в раунд — повторно то же событие не показываем
		$task->markEvent('on_same_wave:5');
		$this->assertTrue(!$this->has($this->keys($this->events->candidates($this->room(), $tasks, $task, 'approve')), 'on_same_wave'));
	}

	/**
	 * @test
	 * @return void
	 */
	public function ExpressPlanningTest()
	{
		$tasks = collect([]);

		for ($i = 1; $i <= 10; $i++) {
			$started = sprintf('2026-11-15T10:%02d:00+00:00', $i * 5);
			$approved = sprintf('2026-11-15T10:%02d:30+00:00', $i * 5);

			// оценки расходятся: события уровня задачи не срабатывают, проверяем серию
			$tasks->push($this->task($i, [$this->round(['5' => 1, '8' => 1], 2, $approved, $started)]));
		}

		$task = $tasks->last();

		$this->assertTrue($this->has($this->keys($this->events->candidates($this->room(), $tasks, $task, 'approve')), 'express_planning'));
	}

	/**
	 * @test
	 * @return void
	 */
	public function DisabledBySettingsTest()
	{
		$task = $this->task(1, [$this->round(['5' => 2], 2, '2026-11-15T10:06:00+00:00')]);
		$room = new Rooms;
		$room->settings = ['events' => false];

		$this->assertTrue(count($this->events->candidates($room, collect([$task]), $task, 'approve')) === 0);

		$room->settings = ['events' => true];

		$this->assertTrue(count($this->events->candidates($room, collect([$task]), $task, 'approve')) === 1);
	}

	/**
	 * @test
	 * @return void
	 */
	public function OnlyOneEventPerTaskTest()
	{
		// задача одновременно единогласная с первого раунда и с 5 реакциями «есть вопросы»
		$task = $this->task(1, [$this->round(['5' => 2], 2, '2026-11-15T10:06:00+00:00')], ['think' => ['a', 'b', 'c', 'd', 'e']]);

		$events = $this->events->candidates($this->room(), collect([$task]), $task, 'approve');

		$this->assertTrue(count($events) === 1);
		$this->assertTrue($this->has($this->keys($events), 'mutual_understanding'));
	}

	/**
	 * @param  array<string, mixed> $events
	 * @param  string               $name
	 * @return bool
	 */
	private function has(array $keys, $name)
	{
		foreach ($keys as $key) {
			if (strpos($key, $name.':') === 0) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param  array<string, mixed> $events
	 * @return array<int, string>
	 */
	private function keys(array $events)
	{
		return array_keys($events);
	}

	/**
	 * @return Rooms
	 */
	private function room()
	{
		return new Rooms;
	}

	/**
	 * @param  int                 $id
	 * @param  array<int, array>   $rounds
	 * @param  array<string, array> $reactions
	 * @return Tasks
	 */
	private function task($id, array $rounds, array $reactions = [])
	{
		$task = new Tasks;
		$task->id = $id;
		$task->order = $id;
		$task->text = 'Task '.$id;
		$task->rounds = $rounds;
		$task->reactions = $reactions;

		return $task;
	}

	/**
	 * @param  array<string, int> $counts
	 * @param  int                $voters
	 * @param  string|null        $approved
	 * @param  string             $started
	 * @return array<string, mixed>
	 */
	private function round(array $counts, $voters, $approved, $started = '2026-11-15T10:00:00+00:00')
	{
		return [
			'started' => $started,
			'revealed' => '2026-11-15T10:05:00+00:00',
			'voters' => $voters,
			'counts' => $counts,
			'points' => [],
			'average' => null,
			'cancelled' => false,
			'approved' => $approved,
			'approved_point' => null,
			'approved_view' => null,
			'events' => [],
		];
	}
}

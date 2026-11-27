<?php

namespace Tests\Unit\Models;

use Tests\TestCase;
use App\Models\Tasks;

class VoteRoundsTest extends TestCase
{
	/**
	 * @test
	 * @return void
	 */
	public function OpenRoundTest()
	{
		$task = new Tasks;
		$task->openRound();

		$round = $task->lastRound();

		$this->assertTrue(count($task->roundsList()) === 1);
		$this->assertTrue(!empty($round['started']));
		$this->assertTrue($round['revealed'] === null);
		$this->assertTrue($round['voters'] === 0);
		$this->assertTrue($round['counts'] === []);
		$this->assertTrue($round['cancelled'] === false);
		$this->assertTrue($task->roundSummary() === null);
	}

	/**
	 * @test
	 * @return void
	 */
	public function RevealSnapshotIsNotOverwrittenTest()
	{
		$task = new Tasks;
		$task->openRound();

		$this->assertTrue($task->revealRound(['5' => 2, '8' => 1], 3, 6.0, ['5' => 5.0, '8' => 8.0]));
		$summary = $task->roundSummary();

		// повторный вызов (голос, присланный после раскрытия) не меняет снимок
		$this->assertTrue($task->revealRound(['13' => 3], 3, 13.0, ['13' => 13.0]) === false);

		$this->assertTrue($task->roundSummary() === $summary);
		$this->assertTrue($summary['counts'] === ['5' => 2, '8' => 1]);
		$this->assertTrue($summary['voters'] === 3);
		// среднее после JSON-раундтрипа может вернуться целым числом
		$this->assertTrue((float) $summary['average'] === 6.0);
		$this->assertTrue($summary['distinct'] === 2);
	}

	/**
	 * @test
	 * @return void
	 */
	public function SummaryHasNoAttributionTest()
	{
		$task = new Tasks;
		$task->openRound();
		$task->revealRound(['5' => 2], 2, 5.0);

		$summary = $task->roundSummary();

		// наружу уходят только агрегаты: ни uid, ни имён, ни связи «голос → участник»
		$this->assertTrue(!isset($summary['users']));
		$this->assertTrue(array_keys($summary) === ['counts', 'voters', 'average', 'distinct']);
	}

	/**
	 * @test
	 * @return void
	 */
	public function ApproveAndCancelTest()
	{
		$task = new Tasks;
		$task->openRound();
		$task->revealRound(['5' => 2], 2, 5.0);

		$task->closeRound(['point' => '5', 'view' => '5']);
		$round = $task->lastRound();

		$this->assertTrue(!empty($round['approved']));
		$this->assertTrue($round['approved_view'] === '5');
		$this->assertTrue($round['cancelled'] === false);

		// сброс после подтверждения (цепочка TaskApprove → VoteReset) статус не портит
		$task->closeRound();
		$this->assertTrue($task->lastRound()['cancelled'] === false);

		// а раунд без подтверждения помечается отменённым
		$task->openRound();
		$task->closeRound();

		$this->assertTrue($task->lastRound()['cancelled'] === true);
		$this->assertTrue(count($task->roundsList()) === 2);
	}

	/**
	 * @test
	 * @return void
	 */
	public function RoundsLimitTest()
	{
		$task = new Tasks;

		for ($i = 0; $i < Tasks::ROUNDS_LIMIT + 5; $i++) {
			$task->openRound();
		}

		$this->assertTrue(count($task->roundsList()) === Tasks::ROUNDS_LIMIT);
	}

	/**
	 * @test
	 * @return void
	 */
	public function MarkEventTest()
	{
		$task = new Tasks;
		$task->openRound();
		$task->markEvent('full_chaos:1');
		$task->markEvent('full_chaos:1');

		$this->assertTrue($task->lastRound()['events'] === ['full_chaos:1']);

		// без открытого раунда событие писать некуда
		$empty = new Tasks;
		$empty->markEvent('full_chaos:1');

		$this->assertTrue($empty->roundsList() === []);
	}

	/**
	 * @test
	 * @return void
	 */
	public function CloseRoundOnEmptyHistoryTest()
	{
		$task = new Tasks;
		$task->closeRound(['point' => '5', 'view' => '5']);

		$this->assertTrue($task->roundsList() === []);
		$this->assertTrue($task->roundSummary() === null);
	}
	public function testTerminalRoundsCannotBeClosedOrRevealedAgain(): void
	{
		$task = new Tasks;
		$task->openRound()->closeRound();
		$cancelled = $task->lastRound();
		$this->assertNotEmpty($cancelled['ended'] ?? null);
		$this->assertFalse($task->revealRound(['5' => 1], 1));
		$task->closeRound(['point' => '5', 'view' => '5']);
		$this->assertSame($cancelled, $task->lastRound());

		$task->openRound();
		$task->revealRound(['5' => 2], 2);
		$task->closeRound(['point' => '5', 'view' => '5']);
		$approved = $task->lastRound();
		$task->closeRound(['point' => '8', 'view' => '8']);
		$this->assertSame($approved, $task->lastRound());
	}
}

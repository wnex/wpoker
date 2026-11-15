<?php

namespace Tests\Unit\Models;

use Tests\TestCase;
use App\Models\Tasks;

class TaskReactionsTest extends TestCase
{
	/**
	 * @test
	 * @return void
	 */
	public function ToggleTest()
	{
		$task = new Tasks;

		$task->toggleReaction('uid-1', 'think');
		$this->assertTrue($task->reactionCounts() === ['think' => 1]);

		// тот же uid второй раз счётчик не увеличивает
		$task->toggleReaction('uid-1', 'think');
		$this->assertTrue($task->reactionCounts() === []);

		$task->toggleReaction('uid-1', 'think');
		$task->toggleReaction('uid-2', 'think');
		$task->toggleReaction('uid-1', 'risk');
		$task->toggleReaction('uid-1', 'research');

		$this->assertTrue($task->reactionCounts() === ['think' => 2, 'risk' => 1, 'research' => 1]);
		$this->assertTrue($task->ownReactions('uid-1') === ['think', 'risk', 'research']);
		$this->assertTrue($task->ownReactions('uid-2') === ['think']);
		$this->assertTrue($task->ownReactions('uid-3') === []);
	}

	/**
	 * @test
	 * @return void
	 */
	public function UnknownCodeAndEmptyUidTest()
	{
		$task = new Tasks;

		$task->toggleReaction('uid-1', 'not-a-reaction');
		$task->toggleReaction('', 'think');

		$this->assertTrue($task->reactionCounts() === []);
		$this->assertTrue($task->ownReactions('') === []);
	}

	/**
	 * @test
	 * @return void
	 */
	public function SerializationHidesAuthorsTest()
	{
		$task = new Tasks;
		$task->id = 7;
		$task->order = 1;
		$task->text = 'Task';
		$task->toggleReaction('uid-secret', 'think');
		$task->openRound();
		$task->revealRound(['5' => 1], 1, 5.0);

		$array = $task->toArray();

		// наружу уходят только счётчики
		$this->assertTrue($array['reaction_counts'] === ['think' => 1]);
		$this->assertTrue(!array_key_exists('reactions', $array));
		$this->assertTrue(!array_key_exists('rounds', $array));
		$this->assertTrue(strpos(json_encode($array), 'uid-secret') === false);

		// собственные реакции отдаются точечно, отдельным полем
		$task->my_reactions = $task->ownReactions('uid-secret');

		$this->assertTrue($task->toArray()['my_reactions'] === ['think']);
	}
}

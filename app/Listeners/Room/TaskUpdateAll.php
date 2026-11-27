<?php
namespace App\Listeners\Room;

use App\Enums\StagesOfRoom;
use App\Listeners\SocketListeners;
use App\Models\Rooms;

class TaskUpdateAll extends SocketListeners
{
	/**
	 * @param array{room: string, tasks: array} $data
	 * @param string $client_id
	 */
	public function handle($data, $client_id): void
	{
		$result = Rooms::withLockedRoom($data['room'], function (Rooms $room) use ($data, $client_id) {
			if (!$room->clientIsOwner($client_id)) return null;

			foreach ($data['tasks'] as $task) {
				$room->tasks()->whereKey($task['id'])->update(['order' => $task['order']]);
			}

			$next = $room->getNextTask();
			$reset = $room->voteStage($room->activeTask()->first()) === StagesOfRoom::vote && $room->active_task_id !== $next->id;
			$start = null;
			if ($reset) {
				$room->resetVoteRound();
				if ($next->exists) $start = $room->voteStartedPayload($room->startVoteRound($next->refresh()));
			}
			return [$room->tasks()->get(), $reset, $start];
		});
		if ($result === null) return;

		[$tasks, $reset, $start] = $result;
		$hash = $data['room'];
		$this->rooms->sendToRoom($hash, ['action' => 'room.task.update.all', 'tasks' => $tasks]);
		if ($reset) $this->rooms->sendToRoom($hash, ['action' => 'room.vote.reset']);
		if ($start !== null) $this->rooms->sendToRoom($hash, ['action' => 'room.vote.start', ...$start]);
	}
}

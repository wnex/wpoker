<?php
namespace App\Listeners\Room;

use App\Enums\StagesOfRoom;
use App\Listeners\SocketListeners;
use App\Models\Rooms;

class TaskApprove extends SocketListeners
{
	/**
	 * @param array{id: string|int, point: string|int|float, view: string} $data
	 * @param string $client_id
	 */
	public function handle($data, $client_id): void
	{
		$id = (int) $data['id'];
		$hash = $this->tasks->first(['id' => $id])?->room?->hash;
		if ($hash === null) return;

		$result = Rooms::withLockedRoom($hash, function (Rooms $room) use ($id, $data, $client_id) {
			if (!$room->haveActiveStage() || !$room->clientIsOwner($client_id)) return null;

			$task = $room->activeTask()->first();
			if ($task === null || $task->id !== $id || $task->roundIsClosed() || $task->story_point !== null) return null;
			$skip = (string) $data['point'] === '0' && $data['view'] === 'skipped';
			if (!$skip && $room->voteStage($task) !== StagesOfRoom::result) return null;

			if ($task->lastRound() === null) $task->openRound(false);
			$task->story_point = $data['point'];
			$task->story_point_view = $data['view'];
			$task->closeRound(['point' => $data['point'], 'view' => $data['view']])->save();

			$events = $this->recordTeamEvents($room, $task, 'approve');
			$room->resetVoteRound();
			$next = $room->getNextTask();
			$start = $next->exists ? $room->voteStartedPayload($room->startVoteRound($next)) : null;
			return [$events, $start];
		});
		if ($result === null) return;

		[$events, $start] = $result;
		$this->rooms->sendToRoom($hash, ['action' => 'room.task.approve', 'id' => $id, 'point' => $data['point'], 'view' => $data['view']]);
		$this->notifyRoom($hash, "Approved {$data['view']} story points");
		$this->sendTeamEvents($hash, $events);
		$this->rooms->sendToRoom($hash, ['action' => 'room.vote.reset']);
		if ($start !== null) $this->rooms->sendToRoom($hash, ['action' => 'room.vote.start', ...$start]);
	}
}

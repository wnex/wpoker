<?php
namespace App\Listeners\Room;

use App\Enums\StagesOfRoom;
use App\Listeners\SocketListeners;
use App\Models\Rooms;

class Revote extends SocketListeners
{
	/**
	 * @param array{room: string} $data
	 * @param string $client_id
	 */
	public function handle($data, $client_id): void
	{
		$payload = Rooms::withLockedRoom($data['room'], function (Rooms $room) use ($client_id) {
			if (!$room->clientIsOwner($client_id)) return null;

			$task = $room->activeTask()->first();
			if ($room->voteStage($task) !== StagesOfRoom::result) return null;

			$room->resetVoteRound();
			$task = $room->startVoteRound($task?->refresh());
			return $room->voteStartedPayload($task);
		});
		if ($payload !== null) {
			$this->rooms->sendToRoom($data['room'], ['action' => 'room.vote.revote', ...$payload]);
		}
	}
}

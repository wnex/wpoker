<?php
namespace App\Listeners\Room;

use App\Listeners\SocketListeners;
use App\Models\Rooms;

class VoteReset extends SocketListeners
{
	/**
	 * @param array{room: string} $data
	 * @param string $client_id
	 */
	public function handle($data, $client_id): void
	{
		$reset = Rooms::withLockedRoom($data['room'], function (Rooms $room) use ($client_id) {
			if (!$room->haveActiveStage() || !$room->clientIsOwner($client_id)) return false;
			$room->resetVoteRound();
			return true;
		});
		if ($reset) $this->rooms->sendToRoom($data['room'], ['action' => 'room.vote.reset']);
	}
}

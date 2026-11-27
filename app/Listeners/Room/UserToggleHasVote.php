<?php
namespace App\Listeners\Room;

use App\Models\Connections;
use App\Models\Rooms;
use App\Listeners\SocketListeners;

class UserToggleHasVote extends SocketListeners
{
	/**
	 * Переключение возможности голосовать для пользователя
	 * 
	 * @param  array{room: string, id: string, value: bool}  $data
	 * @param  string $client_id
	 * @return void
	 */
	public function handle($data, $client_id)
	{
		$changed = Rooms::withLockedRoom($data['room'], function (Rooms $room) use ($data, $client_id) {
			if ($data['id'] !== $client_id && !$room->clientIsOwner($client_id)) return false;
			return Connections::where('room_id', $room->hash)->where('id', $data['id'])->update([
				'vote->has_vote' => $data['value'],
			]);
		});
		if (!$changed) return;

		$this->rooms->sendToRoom($data['room'], [
			'action' => 'room.user.changeHasVote',
			'id' => $data['id'],
			'hasVote' => $data['value'],
		]);
		$this->event->dispatch('server.room.vote.finish', [$data['room']]);
	}
}

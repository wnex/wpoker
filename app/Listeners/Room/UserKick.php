<?php
namespace App\Listeners\Room;

use App\Models\Connections;
use App\Models\Rooms;
use App\Listeners\SocketListeners;

class UserKick extends SocketListeners
{
	/**
	 * Кик из комнаты
	 * 
	 * @param  array{room: string, id: string}  $data
	 * @param  string $client_id
	 * @return void
	 */
	public function handle($data, $client_id)
	{
		$kicked = Rooms::withLockedRoom($data['room'], function (Rooms $room) use ($data, $client_id) {
			if (!$room->clientIsOwner($client_id)) return false;
			return Connections::where('room_id', $room->hash)->where('id', $data['id'])->update(['room_id' => '']);
		});
		if (!$kicked) return;

		$this->rooms->sendToRoom($data['room'], ['action' => 'room.left.user', 'id' => $data['id']]);
		$this->sendToAll(['action' => 'room.kicked.you'], [$data['id']]);
		$this->event->dispatch('server.room.vote.finish', [$data['room']]);
	}
}

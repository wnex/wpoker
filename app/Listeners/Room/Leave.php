<?php
namespace App\Listeners\Room;

use App\Models\Connections;
use App\Models\Rooms;
use App\Listeners\SocketListeners;

class Leave extends SocketListeners
{
	/**
	 * Выход из комнаты
	 * 
	 * @param  array{room: string}  $data
	 * @param  string $client_id
	 * @return void
	 */
	public function handle($data, $client_id)
	{
		$left = Rooms::withLockedRoom($data['room'], function (Rooms $room) use ($client_id) {
			return Connections::where('room_id', $room->hash)->where('id', $client_id)->update([
				'room_id' => '',
				'vote->is_voted' => false,
				'vote->value' => null,
				'vote->view' => null,
			]);
		});
		if (!$left) return;
		$this->rooms->sendToRoom($data['room'], [
			'action' => 'room.left.user',
			'id' => $client_id,
		]);

		$this->leaveGroup($client_id, 'room:'.$data['room']);

		$this->event->dispatch('server.room.vote.finish', [$data['room']]);
	}
}

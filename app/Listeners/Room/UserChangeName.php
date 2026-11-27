<?php
namespace App\Listeners\Room;

use App\Models\Connections;
use App\Listeners\SocketListeners;

class UserChangeName extends SocketListeners
{
	/**
	 * Смена имени
	 * 
	 * @param  array{room: string, name: string}  $data
	 * @param  string $client_id
	 * @return void
	 */
	public function handle($data, $client_id)
	{
		$name = Connections::normalizeName($data['name'] ?? null);
		if ($name === '') return;

		$connect = Connections::where('id', $client_id)->first();
		if ($connect === null) return;

		$connect->name = $name;
		$connect->save();
		if ($connect->room_id !== '') {
			$this->rooms->sendToRoom($connect->room_id, [
				'action' => 'room.user.changeName',
				'id' => $client_id,
				'name' => $name,
			]);
		}
	}

}

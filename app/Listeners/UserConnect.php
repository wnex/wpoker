<?php
namespace App\Listeners;

use App\Models\Connections;

class UserConnect extends SocketListeners
{
	/**
	 * Получение данных о подключившемся пользователе
	 * 
	 * @param  array{name: string, uid: string} $data
	 * @param  string $client_id
	 * @return void
	 */
	public function handle($data, $client_id) {
		$connect = Connections::where('id', $client_id)->firstOrNew();
		if ($connect->exists) return;

		$connect->id = $client_id;
		$connect->name = Connections::normalizeName($data['name'] ?? null);
		$connect->uid = $data['uid'];
		$connect->save();

		$this->bindUid($client_id, $data['uid']);

		$this->event->dispatch('server.online.update');
	}

}

<?php
namespace App\Listeners\Room;

use App\Models\Connections;
use App\Models\Rooms;
use App\Enums\StagesOfRoom;
use App\Listeners\SocketListeners;

class Vote extends SocketListeners
{
	/**
	 * Оценка
	 * 
	 * @param  array{room: string, point: string, view: string}  $data
	 * @param  string $client_id
	 * @return void
	 */
	public function handle($data, $client_id)
	{
		$saved = Rooms::withLockedRoom($data['room'], function (Rooms $room) use ($data, $client_id) {
			if ($room->voteStage($room->activeTask()->first()) !== StagesOfRoom::vote) return false;
			$connect = Connections::where('room_id', $room->hash)->where('id', $client_id)->first();
			if ($connect === null || !$connect->vote['has_vote']) return false;

			$connect->vote = array_merge($connect->vote, [
				'is_voted' => true,
				'value' => $data['point'],
				'view' => $data['view'],
			]);
			return $connect->save();
		});
		if (!$saved) return;

		$this->rooms->sendToRoom($data['room'], [
			'action' => 'room.vote',
			'id' => $client_id,
		]);

		$this->sendToCurrentClient([
			'action' => 'room.vote.you',
			'id' => $client_id,
			'vote' => $data['point'],
			'voteView' => $data['view'],
		]);

		$this->event->dispatch('server.room.vote.finish', [$data['room']]);
	}

}

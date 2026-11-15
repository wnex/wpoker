<?php
namespace App\Listeners\Room;

use App\Models\Connections;
use App\Models\Tasks;
use App\Listeners\SocketListeners;

class ReactionToggle extends SocketListeners
{
	/**
	 * Реакция участника на задачу
	 *
	 * Любой участник комнаты может поставить или снять реакцию. Наружу уходят
	 * только счётчики (всем) и собственные реакции автора (только ему) —
	 * связь «реакция → uid» другим участникам не отдаётся.
	 *
	 * @param  array{room: string, id: int, view: string}  $data
	 * @param  string $client_id
	 * @return void
	 */
	public function handle($data, $client_id)
	{
		$room = $this->rooms->first(['hash' => isset($data['room']) ? $data['room'] : '']);
		if (is_null($room)) return;

		$connect = Connections::where('id', $client_id)->first();
		if (is_null($connect)) return;

		// реагировать может только тот, кто находится в этой комнате
		if ($connect->room_id !== $room->hash) return;

		$view = isset($data['view']) ? (string) $data['view'] : '';
		if (!in_array($view, Tasks::REACTIONS, true)) return;

		$task = $this->tasks->first(['id' => (int) (isset($data['id']) ? $data['id'] : 0)]);
		if (is_null($task) OR is_null($task->room)) return;
		if ($task->room->hash !== $room->hash) return;

		$task->toggleReaction($connect->uid, $view);
		$task->save();

		$this->rooms->sendToRoom($room->hash, [
			'action' => 'room.task.reactions',
			'id' => $task->id,
			'reactions' => $task->reactionCounts(),
		]);

		$this->sendToCurrentClient([
			'action' => 'room.task.reactions.you',
			'id' => $task->id,
			'reactions' => $task->ownReactions($connect->uid),
		]);
	}

}

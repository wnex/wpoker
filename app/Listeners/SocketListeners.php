<?php
namespace App\Listeners;

use App\Repositories\ConnectionsRepository;
use App\Repositories\RoomsRepositoryInterface as RoomsRepInt;
use App\Repositories\TasksRepositoryInterface as TasksRepInt;
use App\Services\TeamEvents;
use Illuminate\Contracts\Events\Dispatcher;
use App\Traits\SocketSendlerMessageTrait;

class SocketListeners
{
	use SocketSendlerMessageTrait;

	/** @var RoomsRepInt */
	protected $rooms;

	/** @var TasksRepInt */
	protected $tasks;

	/** @var Dispatcher */
	protected $event;

	/** @var ConnectionsRepository */
	protected $connects;

	/** @var TeamEvents */
	protected $teamEvents;

	/**
	 * @param RoomsRepInt           $rooms
	 * @param TasksRepInt           $tasks
	 * @param Dispatcher            $event
	 * @param ConnectionsRepository $connects
	 * @param TeamEvents            $teamEvents
	 */
	public function __construct(RoomsRepInt $rooms, TasksRepInt $tasks, Dispatcher $event, ConnectionsRepository $connects, TeamEvents $teamEvents)
	{
		$this->rooms = $rooms;
		$this->tasks = $tasks;
		$this->event = $event;
		$this->connects = $connects;
		$this->teamEvents = $teamEvents;
	}

	/**
	 * Уведомление комнаты через существующую систему уведомлений
	 * (room.chat.message + notification, показывает тост в Chat.vue).
	 *
	 * @param  string      $hash
	 * @param  string      $text
	 * @param  string|null $event_key     ключ командного события (без номера)
	 * @param  array       $event_params  параметры для подстановки в перевод
	 * @return void
	 */
	protected function notifyRoom($hash, $text = '', $event_key = null, $event_params = [])
	{
		$data = [
			'action' => 'room.chat.message',
			'id' => uniqid(),
			'author_id' => 0,
			'author_name' => 'Server notification',
			'message' => $text,
			'date' => date('c'),
			'notification' => true,
		];

		if (!is_null($event_key)) {
			$data['event_key'] = $event_key;
			$data['event_params'] = $event_params;
		}

		$this->rooms->sendToRoom($hash, $data);
	}

	/**
	 * Командные события, сработавшие для задачи, с защитой от повторов:
	 * ключ пишется в раунд задачи, клиенту уходит ключ и параметры.
	 *
	 * @param  \App\Models\Rooms                  $room
	 * @param  \App\Models\Tasks                  $task
	 * @param  string                             $stage  'reveal' | 'approve'
	 * @return void
	 */
	protected function fireTeamEvents($room, $task, $stage)
	{
		$events = $this->teamEvents->candidates($room, $room->tasks()->get(), $task, $stage);

		foreach ($events as $key => $params) {
			$task->markEvent($key);
			$task->save();

			$parts = explode(':', $key);

			$this->notifyRoom($room->hash, '', $parts[0], $params);
		}
	}

}

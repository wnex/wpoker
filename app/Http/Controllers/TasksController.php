<?php

namespace App\Http\Controllers;

use App\Models\Rooms;
use App\Models\Tasks;
use App\Models\Connections;
use App\Traits\SocketSendlerMessageTrait;
use App\Repositories\TasksRepositoryInterface as TasksRepInt;
use App\Repositories\RoomsRepositoryInterface as RoomsRepInt;

class TasksController extends Controller {

	use SocketSendlerMessageTrait;

	/** @var TasksRepInt */
	private $tasks;

	/** @var RoomsRepInt */
	private $rooms;

	/**
	 * @param TasksRepInt $tasks
	 * @param RoomsRepInt $rooms
	 */
	public function __construct(TasksRepInt $tasks, RoomsRepInt $rooms)
	{
		$this->tasks = $tasks;
		$this->rooms = $rooms;
	}

	/**
	 * @param  array{user: string, room: string, text: string}  $params
	 * @return Tasks|null
	 */
	public function create($params)
	{
		return $this->tasks->create([
			'text' => $params['text'],
			'owner' => $params['user'],
			'room' => $params['room'],
		]);
	}

	/**
	 * @param  array{id: int, user: string, text: string} $params
	 * @return Tasks|null
	 */
	public function update($params)
	{
		return $this->tasks->update([
			'id' => $params['id'],
			'user' => $params['user'],
			'text' => $params['text'] ?? null,
			'story_point' => $params['story_point'] ?? null,
			'story_point_view' => $params['story_point_view'] ?? null,
		]);
	}

	/**
	 * @param  array{id: int, user: string}  $params
	 * @return bool
	 */
	public function delete($params)
	{
		return $this->tasks->delete([
			'id' => $params['id'],
			'owner' => $params['user'],
		]);
	}

	/**
	 * Задачи комнаты. Вместе с задачами уходят только счётчики реакций
	 * (публичное поле задачи) и собственные реакции запросившего.
	 *
	 * @param  array{room: string}  $params
	 * @param  string|null          $client_id
	 * @return array<Tasks>
	 */
	public function get($params, $client_id = null)
	{
		$uid = '';

		if (!empty($client_id)) {
			$uid = (string) Connections::where('id', $client_id)->value('uid');
		}

		$tasks = $this->tasks->getAllFromRoom($params['room']);

		foreach ($tasks as $task) {
			$task->my_reactions = $task->ownReactions($uid);
		}

		return $tasks->toArray();
	}

}

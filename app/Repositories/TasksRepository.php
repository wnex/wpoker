<?php
namespace App\Repositories;

use App\Models\Tasks;
use App\Models\Rooms;
use App\Repositories\RoomsRepositoryInterface as RoomsRepInt;

class TasksRepository implements TasksRepositoryInterface {
	/** @var Tasks */
	private $tasks;

	/** @var RoomsRepInt */
	private $rooms;

	/**
	 * @param WebSocketData $storage
	 */
	public function __construct(Tasks $tasks, RoomsRepInt $rooms)
	{
		$this->tasks = $tasks;
		$this->rooms = $rooms;
	}

	/**
	 * @param  array{text: string, owner: string, room: string} $params
	 * @return Tasks|null
	 */
	public function create($params)
	{
		$room = $this->rooms->first([
			'owner' => $params['owner'],
			'hash' => $params['room'],
		]);

		if (is_null($room)) {
			return null;
		}

		$last = $this->rooms->getLastTask($room);

		if (is_null($last)) {
			$order = 1;
		} else {
			$order = $last->order + 1;
		}

		$task = $this->tasks->query()->create([
			'text' => $params['text'],
			'room_id' => $room->id,
			'order' => (int)$order,
		]);

		$this->rooms->sendToRoom($room->hash, [
			'action' => 'room.task.add',
			'task' => $task,
		]);

		return $task;
	}

	/**
	 * @param  array{id: int, user: string, text: string, order?: int} $params
	 * @return Tasks|null
	 */
	public function update($params)
	{
		$task = $this->first(['id' => $params['id']]);
		$hash = $task?->room?->hash;
		if ($hash === null) return null;

		$result = Rooms::withLockedRoom($hash, function (Rooms $room) use ($params) {
			if (!$room->isOwner($params['user'])) return null;
			$task = $room->tasks()->find($params['id']);
			if ($task === null) return null;
			foreach (['text', 'story_point', 'story_point_view', 'order'] as $field) {
				if (isset($params[$field])) $task->{$field} = $params[$field];
			}
			$task->save();

			$reset = $room->haveActiveStage() && $room->active_task_id === $task->id && $task->story_point !== null;
			$start = null;
			if ($reset) {
				$room->resetVoteRound();
				$next = $room->getNextTask();
				if ($next->exists) $start = $room->voteStartedPayload($room->startVoteRound($next));
			}
			return [$task, $reset, $start];
		});
		if ($result === null) return null;

		[$task, $reset, $start] = $result;
		$this->rooms->sendToRoom($hash, ['action' => 'room.task.update', 'task' => $task]);
		if ($reset) $this->rooms->sendToRoom($hash, ['action' => 'room.vote.reset']);
		if ($start !== null) $this->rooms->sendToRoom($hash, ['action' => 'room.vote.start', ...$start]);
		return $task;
	}

	/**
	 * @param  int $id
	 * @param  int $newOrder
	 * @return Tasks|null
	 */
	public function updateOrder($id, $newOrder)
	{
		$task = $this->first(['id' => $id]);

		if (is_null($task) OR is_null($task->room)) {
			return null;
		}

		$task->order = $newOrder;
		$task->save();

		return $task;
	}

	/**
	 * @param  array{id: int, owner: string} $params
	 * @return mixed
	 */
	public function delete($params)
	{
		$task = $this->first(['id' => $params['id']]);
		$hash = $task?->room?->hash;
		if ($hash === null) return false;

		$result = Rooms::withLockedRoom($hash, function (Rooms $room) use ($params) {
			if (!$room->isOwner($params['owner'])) return null;
			$task = $room->tasks()->find($params['id']);
			if ($task === null || !$task->delete()) return null;

			$reset = $room->haveActiveStage() && $room->active_task_id === $task->id;
			$start = null;
			if ($reset) {
				$room->resetVoteRound();
				$next = $room->getNextTask();
				if ($next->exists) $start = $room->voteStartedPayload($room->startVoteRound($next));
			}
			return [$task->id, $reset, $start];
		});
		if ($result === null) return false;

		[$id, $reset, $start] = $result;
		$this->rooms->sendToRoom($hash, ['action' => 'room.task.remove', 'id' => $id]);
		if ($reset) $this->rooms->sendToRoom($hash, ['action' => 'room.vote.reset']);
		if ($start !== null) $this->rooms->sendToRoom($hash, ['action' => 'room.vote.start', ...$start]);
		return true;
	}

	/**
	 * @param  array{id?: int, owner?: string} $conditions
	 * @return \Illuminate\Database\Eloquent\Collection
	 */
	public function get($conditions)
	{
		$query = $this->tasks->query();

		foreach ($conditions as $field => $value) {
			$query->where($field, $value);
		}

		return $query->get();
	}

	/**
	 * @param  string $hash
	 * @return \Illuminate\Database\Eloquent\Collection
	 */
	public function getAllFromRoom($hash)
	{
		$room = $this->rooms->first(['hash' => $hash]);
		return is_null($room) ? new \Illuminate\Database\Eloquent\Collection : $room->tasks()->get();
	}

	/**
	 * @param  array{id?: int, owner?: string} $conditions
	 * @return Tasks|null
	 */
	public function first($conditions)
	{
		$query = $this->tasks->query();

		foreach ($conditions as $field => $value) {
			$query->where($field, $value);
		}

		return $query->first();
	}

}

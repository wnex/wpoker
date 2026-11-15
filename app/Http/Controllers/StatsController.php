<?php

namespace App\Http\Controllers;

use App\Services\RoomStats;
use App\Repositories\TasksRepositoryInterface as TasksRepInt;
use App\Repositories\RoomsRepositoryInterface as RoomsRepInt;

class StatsController extends Controller {

	/** @var RoomsRepInt */
	private $rooms;

	/** @var TasksRepInt */
	private $tasks;

	/** @var RoomStats */
	private $stats;

	/**
	 * @param RoomsRepInt $rooms
	 * @param TasksRepInt $tasks
	 * @param RoomStats   $stats
	 */
	public function __construct(RoomsRepInt $rooms, TasksRepInt $tasks, RoomStats $stats)
	{
		$this->rooms = $rooms;
		$this->tasks = $tasks;
		$this->stats = $stats;
	}

	/**
	 * Статистика комнаты: агрегаты, рекорды, инсайты.
	 * Доступна любому участнику — персональных данных в ответе нет.
	 *
	 * @param  array{room: string}  $params
	 * @return array<string, mixed>|null
	 */
	public function get($params)
	{
		if (!isset($params['room'])) {
			return null;
		}

		$room = $this->rooms->first(['hash' => $params['room']]);

		if (is_null($room)) {
			return null;
		}

		return $this->stats->build($room, $this->tasks->getAllFromRoom($room->hash));
	}

}

<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Models\Rooms;
use App\Services\RoomStats;
use App\Repositories\TasksRepositoryInterface;
use App\Repositories\RoomsRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class StatsControllerTest extends TestCase
{
	/**
	 * @test
	 * @return void
	 */
	public function GetMethodTest()
	{
		$room = new Rooms;
		$room->hash = 'room-hash';

		$stats = [
			'totals' => ['tasks' => 2],
			'tasks' => [],
			'records' => [],
			'insights' => [],
		];

		$rooms = $this->createMock(RoomsRepositoryInterface::class);
		$rooms->expects($this->once())->method('first')->with(['hash' => 'room-hash'])->willReturn($room);

		$tasks = $this->createMock(TasksRepositoryInterface::class);
		$tasks->expects($this->once())->method('getAllFromRoom')->with('room-hash')->willReturn(new Collection);

		$service = $this->createMock(RoomStats::class);
		$service->expects($this->once())->method('build')->with($room, $this->isInstanceOf(Collection::class))->willReturn($stats);

		$this->app->instance(RoomsRepositoryInterface::class, $rooms);
		$this->app->instance(TasksRepositoryInterface::class, $tasks);
		$this->app->instance(RoomStats::class, $service);

		$response = $this->app->call('\App\Http\Controllers\StatsController@get', ['params' => ['room' => 'room-hash']]);

		$this->assertTrue(is_array($response), 'Response is array');
		$this->assertTrue($response['totals']['tasks'] === 2);
	}

	/**
	 * @test
	 * @return void
	 */
	public function UnknownRoomTest()
	{
		$rooms = $this->createMock(RoomsRepositoryInterface::class);
		$rooms->expects($this->once())->method('first')->willReturn(null);

		$tasks = $this->createMock(TasksRepositoryInterface::class);
		$tasks->expects($this->exactly(0))->method('getAllFromRoom');

		$service = $this->createMock(RoomStats::class);
		$service->expects($this->exactly(0))->method('build');

		$this->app->instance(RoomsRepositoryInterface::class, $rooms);
		$this->app->instance(TasksRepositoryInterface::class, $tasks);
		$this->app->instance(RoomStats::class, $service);

		$response = $this->app->call('\App\Http\Controllers\StatsController@get', ['params' => ['room' => 'gone']]);

		$this->assertTrue($response === null);
	}

	/**
	 * @test
	 * @return void
	 */
	public function WithoutRoomParamTest()
	{
		$rooms = $this->createMock(RoomsRepositoryInterface::class);
		$rooms->expects($this->exactly(0))->method('first');

		$this->app->instance(RoomsRepositoryInterface::class, $rooms);

		$response = $this->app->call('\App\Http\Controllers\StatsController@get', ['params' => []]);

		$this->assertTrue($response === null);
	}
}

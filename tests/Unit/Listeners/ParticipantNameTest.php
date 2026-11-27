<?php

namespace Tests\Unit\Listeners;

use App\Listeners\Room\Enter;
use App\Listeners\Room\Leave;
use App\Listeners\Room\UserChangeName;
use App\Listeners\UserConnect;
use App\Models\Connections;
use App\Models\Rooms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ParticipantNameTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		config(['database.connections.participant_test' => ['driver' => 'sqlite', 'database' => ':memory:']]);
		DB::setDefaultConnection('participant_test');
		$this->artisan('migrate', ['--path' => array_map(fn ($file) => 'database/migrations/'.$file, [
			'2020_07_30_1596127291_create_rooms_table.php',
			'2020_07_30_1596127328_create_tasks_table.php',
			'2021_02_19_162953_add_password_to_rooms_table.php',
			'2022_03_27_201648_create_connections_table.php',
			'2026_11_15_000000_add_room_insights_columns.php',
		])])->assertSuccessful();
		Event::fake(['server.online.update', 'server.socket.sendToAll', 'server.room.vote.finish']);
	}

	#[Test]
	public function roomEntryPersistsTheNameInsteadOfJustBroadcastingIt(): void
	{
		$room = Rooms::create(['name' => 'Test', 'owner' => 'owner']);
		$this->connect('socket-one', 'Stale registration name');
		$parameters = $this->enter($room, 'socket-one', '  Alice　');

		$this->assertSame('Alice', Connections::where('id', 'socket-one')->value('name'));
		$this->assertSame(['Alice'], array_column($parameters['users'], 'name'));
		$this->assertSame(['Alice'], array_column($room->getRoomUsers(true), 'name'));
	}

	#[Test]
	public function reconnectKeepsTheEditedNameAndVoteWithoutDuplicatingTheParticipant(): void
	{
		$room = Rooms::create(['name' => 'Test', 'owner' => 'owner']);
		$this->connect('socket-one', 'Alice');
		$this->enter($room, 'socket-one', 'Alice');
		$this->app->make(UserChangeName::class)->handle(['room' => $room->hash, 'name' => '  New name  '], 'socket-one');
		$this->app->make(UserChangeName::class)->handle(['room' => $room->hash, 'name' => "	　"], 'socket-one');
		$old = Connections::where('id', 'socket-one')->firstOrFail();
		$old->vote = ['has_vote' => true, 'is_voted' => true, 'value' => '5', 'view' => '5'];
		$old->active = false;
		$old->save();

		$this->connect('socket-two', '');
		$this->enter($room, 'socket-two', '');
		$this->connect('socket-two', 'Stale registration name');
		$this->enter($room, 'socket-two', 'Stale entry name');
		$this->assertSame(1, Connections::where('room_id', $room->hash)->count());
		$this->assertSame('New name', Connections::where('id', 'socket-two')->value('name'));
		$this->assertSame('5', Connections::where('id', 'socket-two')->firstOrFail()->vote['value']);
	}

	#[Test]
	public function nameLengthIsLimitedInUnicodeCharacters(): void
	{
		$this->connect('socket-one', str_repeat('🧭', 151));
		$this->assertSame(str_repeat('🧭', 150), Connections::where('id', 'socket-one')->value('name'));
	}

	#[Test]
	public function leavingARoomKeepsTheNameButDoesNotCarryItsVoteToAnotherRoom(): void
	{
		$first = Rooms::create(['name' => 'First', 'owner' => 'owner']);
		$second = Rooms::create(['name' => 'Second', 'owner' => 'owner']);
		$this->connect('socket-one', 'Alice');
		$this->enter($first, 'socket-one', 'Alice');
		$connection = Connections::where('id', 'socket-one')->firstOrFail();
		$connection->vote = ['has_vote' => true, 'is_voted' => true, 'value' => '5', 'view' => '5'];
		$connection->save();

		$this->app->make(LeaveWithoutGateway::class)->handle(['room' => $first->hash], 'socket-one');
		$this->assertEmpty($first->getRoomUsers());
		$this->assertNull($connection->refresh()->vote['value'] ?? null);
		$parameters = $this->enter($second, 'socket-one', '');
		$this->assertSame(['Alice'], array_column($parameters['users'], 'name'));
		$this->assertFalse($parameters['users'][0]['isVoted']);
	}

	private function connect(string $id, string $name): void
	{
		$listener = $this->app->make(RegistrationWithoutGateway::class);
		$listener->handle(['uid' => 'owner', 'name' => $name], $id);
	}

	private function enter(Rooms $room, string $id, string $name): array
	{
		$listener = $this->app->make(EntryWithoutGateway::class);
		$listener->handle(['room' => $room->hash, 'uid' => 'owner', 'name' => $name, 'password' => ''], $id);
		return $listener->parameters;
	}
}

class RegistrationWithoutGateway extends UserConnect
{
	public function bindUid($client_id, $uid) {}
}

class EntryWithoutGateway extends Enter
{
	public array $parameters = [];
	public function joinGroup($client_id, $group) {}
	public function sendToAll($data, $client_id_array = null, $exclude_client_id = null) {}
	public function sendToCurrentClient($data)
	{
		if ($data['action'] === 'room.parameters') $this->parameters = $data;
		return true;
	}
}

class LeaveWithoutGateway extends Leave
{
	public function leaveGroup($client_id, $group) {}
}

<?php
namespace App\Listeners\Room;

use App\Enums\StagesOfRoom;
use App\Models\Connections;
use App\Services\RoundTiming;
use App\Models\Rooms;
use App\Listeners\SocketListeners;

class Enter extends SocketListeners
{
	/**
	 * Вход в комнату
	 * 
	 * @param  array{room: string, name: string, uid: string, password: string}  $data
	 * @param  string $client_id
	 * @return void
	 */
	public function handle($data, $client_id)
	{
		$result = Rooms::withLockedRoom($data['room'], function (Rooms $room) use ($data, $client_id) {
			$isOwner = $room->isOwner($data['uid']);
			if (!$isOwner && !empty($room->password) && $data['password'] !== $room->password) {
				return ['action' => 'room.wait.password', 'name' => $room->name, 'wrong' => !empty($data['password'])];
			}

			$connect = Connections::where('id', $client_id)->lockForUpdate()->first();
			if ($connect === null) return null;

			$entered = $connect->room_id !== $room->hash;
			$others = Connections::where('room_id', $room->hash)->where('uid', $data['uid'])
				->where('id', '!=', $client_id)->orderByDesc('active')->orderByDesc('updated_at')->lockForUpdate()->get();
			$previous = $others->first();
			if ($entered) {
				$name = Connections::normalizeName($data['name'] ?? null);
				$saved = Connections::normalizeName($previous?->name);
				$connect->name = $name !== '' ? $name : ($saved !== '' ? $saved : $connect->name);
				$connect->vote = $previous?->vote ?? array_merge($connect->vote, [
					'is_voted' => false, 'value' => null, 'view' => null,
				]);
			}

			foreach ($others as $other) {
				if ($other->active) {
					$other->room_id = '';
					$other->save();
				} else {
					$other->delete();
				}
			}
			$connect->room_id = $room->hash;
			$connect->save();

			$task = $room->activeTask()->first();
			$stage = $room->voteStage($task);
			if ($stage !== $room->stage) {
				$room->stage = $stage;
				$room->save();
			}
			$revealed = $stage === StagesOfRoom::result;
			$parameters = [
				'action' => 'room.parameters',
				'client_id' => $client_id,
				'id' => $room->id,
				'name' => $room->name,
				'users' => $room->getRoomUsers($revealed && !$room->roundIsAnonymous()),
				'isOwner' => $isOwner,
				'stage' => $stage,
				'hasPassword' => $room->hasPassword,
				'hasVote' => $connect->vote['has_vote'],
				'task' => $task,
				'cardset' => $room->cardset,
				'time' => RoundTiming::timestamp($task?->lastRound()['started'] ?? null),
				'clock' => $room->voteClock($task),
				'revealed' => $revealed,
				'summary' => $revealed ? $task?->roundSummary() : null,
				'anonymous' => $room->roundIsAnonymous(),
				'settings' => is_array($room->settings) ? $room->settings : [],
			];
			return [$room, $connect, $entered, $others, $parameters];
		});
		if ($result === null) return;
		if (isset($result['action'])) {
			$this->sendToCurrentClient($result);
			return;
		}

		[$room, $connect, $entered, $others, $parameters] = $result;
		foreach ($others as $other) {
			$this->rooms->sendToRoom($room->hash, ['action' => 'room.left.user', 'id' => $other->id], [$client_id]);
			if ($other->active) {
				$this->leaveGroup($other->id, 'room:'.$room->hash);
				$this->sendToAll(['action' => 'room.kicked.you'], [$other->id]);
			}
		}

		if ($entered) {
			$this->joinGroup($client_id, 'room:'.$room->hash);
			$this->rooms->sendToRoom($room->hash, [
				'action' => 'room.entered.user',
				'id' => $client_id,
				'name' => $connect->name,
				'isOwner' => $parameters['isOwner'],
				'hasVote' => $connect->vote['has_vote'],
			], [$client_id]);
		}

		$this->sendToCurrentClient($parameters);
		$this->sendVote($room->hash, $connect, $parameters['stage']);
		if ($entered && $parameters['revealed'] && !$parameters['anonymous'] && $connect->vote['is_voted']) {
			// Restore a returning participant's already visible vote for peers too.
			$this->rooms->sendToRoom($room->hash, [
				'action' => 'room.vote.final',
				'users' => $parameters['users'],
				'summary' => $parameters['summary'],
				'anonymous' => false,
				'clock' => $parameters['clock'],
			], [$client_id]);
		}
	}

	protected function sendVote($room, $connect, int $stage)
	{
		if ($connect->vote['is_voted']) {
			$this->rooms->sendToRoom($room, [
				'action' => 'room.vote',
				'id' => $connect->id,
			]);

			$this->sendToCurrentClient([
				'action' => 'room.vote.you',
				'id' => $connect->id,
				'vote' => $connect->vote['value'],
				'voteView' => $connect->vote['view'],
			]);

			if ($stage === StagesOfRoom::vote) $this->event->dispatch('server.room.vote.finish', [$room]);
		}
	}
}

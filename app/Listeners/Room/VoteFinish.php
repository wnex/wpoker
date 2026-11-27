<?php
namespace App\Listeners\Room;

use App\Enums\StagesOfRoom;
use App\Models\Rooms;
use App\Models\Connections;
use App\Listeners\SocketListeners;

class VoteFinish extends SocketListeners
{
	/**
	 * Окончание голосования
	 * 
	 * @param  string  $room_id
	 * @return void
	 */
	public function handle($room_id)
	{
		$result = Rooms::withLockedRoom($room_id, function (Rooms $room) {
			if ($room->stage !== StagesOfRoom::vote) return null;
			$task = $room->activeTask()->first();
			if ($room->voteStage($task) === StagesOfRoom::result) {
				// Older workers persisted the snapshot but not the result stage.
				$room->stage = StagesOfRoom::result;
				$room->save();
				return null;
			}

			$votes = $this->votes($room);
			if ($votes === null) return null;

			if ($task !== null) {
				if ($task->lastRound() === null) $task->openRound(false);
				if (!$task->revealRound($votes['counts'], $votes['voters'], $votes['average'], $votes['points'])) return null;
				$task->save();
			}
			$room->stage = StagesOfRoom::result;
			$room->save();
			unset($votes['points']);
			return [[
				'action' => 'room.vote.final',
				'users' => $room->getRoomUsers(!$room->roundIsAnonymous()),
				'summary' => $votes,
				'anonymous' => $room->roundIsAnonymous(),
				'clock' => $room->voteClock($task),
			], $task === null ? [] : $this->recordTeamEvents($room, $task, 'reveal')];
		});
		if ($result === null) return;

		[$payload, $events] = $result;
		$this->rooms->sendToRoom($room_id, $payload);
		$this->sendTeamEvents($room_id, $events);
	}

	/** @return array{counts: array, points: array, voters: int, average: ?float, distinct: int}|null */
	private function votes(Rooms $room): ?array
	{
		$connects = Connections::where('room_id', $room->hash)->where('vote->has_vote', true)->get();

		$counts = [];
		$points = [];
		$voters = 0;
		$sum = 0.0;
		$numeric = 0;
		$all_voted = true;

		foreach ($connects as $connect) {
			$value = isset($connect->vote['value']) ? $connect->vote['value'] : null;

			if (is_null($value) OR $value === '') {
				$all_voted = false;
				continue;
			}

			$voters++;
			$view = isset($connect->vote['view']) ? (string) $connect->vote['view'] : '';
			$counts[$view] = isset($counts[$view]) ? $counts[$view] + 1 : 1;
			$points[$view] = $value;

			if (is_numeric($value) AND (float) $value != 0.0) {
				$sum += (float) $value;
				$numeric++;
			}
		}

		// Проголосовали не все (или голосующих нет) — раскрывать нечего
		if ($voters === 0 OR !$all_voted) {
			return null;
		}

		return [
			'counts' => $counts,
			'points' => $points,
			'voters' => $voters,
			'average' => $numeric > 0 ? round($sum / $numeric, 2) : null,
			'distinct' => count($counts),
		];
	}
}

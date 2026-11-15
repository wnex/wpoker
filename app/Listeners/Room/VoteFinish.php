<?php
namespace App\Listeners\Room;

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
		$connects = Connections::where('room_id', $room_id)->where('vote->has_vote', true)->get();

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
			return;
		}

		$room = Rooms::where('hash', $room_id)->first();

		if (is_null($room)) {
			return;
		}

		$task = $room->activeTask()->first();
		$fresh = false;

		if (!is_null($task) AND !is_null($task->id)) {
			// раунд мог не открыться (комната, начатая до появления раундов, или
			// активная задача, поставленная старым путём) — тогда раскрывать некуда
			// записывать, и клиент остаётся без агрегата: распределения, среднего
			// и подсветки карт для подтверждения. Восстанавливаем раунд на месте.
			if (count($task->roundsList()) === 0) {
				$task->openRound(false);
			}

			$average = $numeric > 0 ? round($sum / $numeric, 2) : null;
			$fresh = $task->revealRound($counts, $voters, $average, $points);

			if ($fresh) {
				$task->save();
			}
		}

		$anonymous = $room->roundIsAnonymous();

		$this->rooms->sendToRoom($room_id, [
			'action' => 'room.vote.final',
			'users' => $room->getRoomUsers(!$anonymous),
			'summary' => (is_null($task) OR is_null($task->id)) ? null : $task->roundSummary(),
			'anonymous' => $anonymous,
		]);

		// События уровня раскрытия показываются один раз — в момент фиксации снимка
		if ($fresh) {
			$this->fireTeamEvents($room, $task, 'reveal');
		}
	}

}

<?php

namespace App\Services;

use App\Enums\StagesOfRoom;
use App\Models\Tasks;
use DateTimeImmutable;

/** Derives elapsed time from recorded round boundaries, never from updated_at. */
class RoundTiming
{
	/**
	 * A missing boundary makes the result partial, not zero. A live clock can
	 * count the ongoing phase; statistics use only intervals with a recorded end.
	 *
	 * @return array{voting_seconds: ?int, discussion_seconds: ?int, total_seconds: ?int, timing_partial: bool, running: bool}
	 */
	public static function measure(Tasks $task, ?int $stage = null, ?int $now = null): array
	{
		$rounds = $task->roundsList();
		$last = count($rounds) - 1;
		// Older data can have been truncated at the existing history limit.
		$partial = count($rounds) >= Tasks::ROUNDS_LIMIT || ($last < 0 && ($stage !== null || $task->story_point !== null));
		$voting = $discussion = $through = null;
		$running = false;
		$now ??= time();

		foreach ($rounds as $index => $round) {
			$start = self::timestamp($round['started'] ?? null);
			$reveal = self::timestamp($round['revealed'] ?? null);
			$end = self::timestamp($round['approved'] ?? $round['ended'] ?? null);
			$open = empty($round['cancelled']) && empty($round['approved']) && empty($round['ended']);
			$live = $open && $index === $last && ($stage === StagesOfRoom::vote || $stage === StagesOfRoom::result);
			$revealed = !empty($round['revealed']);
			$liveVote = $live && $stage === StagesOfRoom::vote && !$revealed;
			$liveDiscussion = $live && $stage === StagesOfRoom::result && $revealed;

			// The next round's start is a validation bound, not an inferred end.
			$limit = self::timestamp($rounds[$index + 1]['started'] ?? null);
			// An approval alone does not prove where voting ended, except for an explicit skip.
			$skipped = ($round['approved_view'] ?? null) === 'skipped' && (string) ($round['approved_point'] ?? '') === '0';
			$voteEnd = $revealed ? $reveal : ($liveVote ? $now : ((!empty($round['cancelled']) || $skipped) ? $end : null));
			$elapsed = self::interval($start, $voteEnd, $through, $limit);
			$partial = $partial || $elapsed === null;
			if ($elapsed !== null) {
				$voting = ($voting ?? 0) + $elapsed;
				$running = $running || $liveVote;
			}

			if ($revealed) {
				$elapsed = self::interval($reveal, $liveDiscussion ? $now : $end, $through, $limit);
				$partial = $partial || $elapsed === null;
				if ($elapsed !== null) {
					$discussion = ($discussion ?? 0) + $elapsed;
					$running = $running || $liveDiscussion;
				}
			}
		}

		return [
			'voting_seconds' => $voting,
			'discussion_seconds' => $discussion,
			'total_seconds' => $voting === null && $discussion === null ? null : ($voting ?? 0) + ($discussion ?? 0),
			'timing_partial' => $partial,
			'running' => $running,
		];
	}

	public static function timestamp($value): ?int
	{
		if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $value)) return null;

		$date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);
		return $date !== false && DateTimeImmutable::getLastErrors() === false ? $date->getTimestamp() : null;
	}

	private static function interval(?int $from, ?int $to, ?int &$through, ?int $limit): ?int
	{
		if ($from === null || $to === null || $to < $from || ($through !== null && $from < $through) || ($limit !== null && $to > $limit)) {
			return null;
		}
		$through = $to;
		return $to - $from;
	}
}

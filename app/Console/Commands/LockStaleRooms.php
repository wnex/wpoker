<?php

namespace App\Console\Commands;

use App\Models\Connections;
use App\Models\Rooms;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LockStaleRooms extends Command
{
    /**
     * @var string
     */
    protected $signature = 'rooms:lock-stale
                            {--days=7 : Дней без изменений, после которых комната запирается}
                            {--dry-run : Только показать, ничего не менять}';

    /**
     * @var string
     */
    protected $description = 'Ставит случайный пароль на комнаты, в которых давно ничего не происходило';

    /**
     * Владелец входит в комнату по своему uid и без пароля
     * (см. App\Listeners\Room\Enter), так что пароль закрывает её только от чужих.
     *
     * @return int
     */
    public function handle()
    {
        $days = (int) $this->option('days');
        $dry = (bool) $this->option('dry-run');
        $threshold = now()->subDays($days);

        // подписка на комнаты, где прямо сейчас кто-то сидит — их не запираем
        $busy = Connections::query()
            ->where('active', true)
            ->where('room_id', '!=', '')
            ->pluck('room_id')
            ->all();

        $this->info(sprintf(
            'Порог: изменения позже %s (последние %d дн.). Активных комнат: %d',
            $threshold->format('d.m.Y H:i'),
            $days,
            count($busy)
        ));

        $candidates = 0;
        $locked = 0;

        Rooms::query()
            ->where('updated_at', '<', $threshold)
            ->where(function ($query) {
                $query->whereNull('password')->orWhere('password', '');
            })
            ->orderBy('id')
            ->chunkById(200, function ($rooms) use (&$candidates, &$locked, $busy, $dry) {
                foreach ($rooms as $room) {
                    if (in_array($room->hash, $busy, true)) {
                        $this->line(sprintf('  пропуск #%d «%s» — в комнате есть подключения', $room->id, $room->name));

                        continue;
                    }

                    $candidates++;

                    if ($dry) {
                        $this->line(sprintf('  #%d «%s» — без изменений с %s', $room->id, $room->name, $room->updated_at));

                        continue;
                    }

                    // через DB::table: Eloquent сам дописал бы updated_at,
                    // и комната стала бы выглядеть «свежей»
                    DB::table('rooms')->where('id', $room->id)->update(['password' => Str::random(16)]);
                    $locked++;
                }
            });

        if ($dry) {
            $this->info(sprintf('dry-run: кандидатов %d, заперто бы 0', $candidates));

            return 0;
        }

        $this->info(sprintf('Готово: кандидатов %d, заперто %d', $candidates, $locked));

        return 0;
    }
}

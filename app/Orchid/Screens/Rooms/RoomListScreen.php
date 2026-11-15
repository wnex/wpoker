<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Rooms;

use App\Models\Rooms;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Screen;
use Orchid\Screen\TD;
use Orchid\Support\Facades\Layout;

class RoomListScreen extends Screen
{
    public function query(): iterable
    {
        return [
            'rooms' => Rooms::withCount('tasks')
                ->filters()
                ->defaultSort('id', 'desc')
                ->paginate(25),
        ];
    }

    public function name(): ?string
    {
        return 'Комнаты';
    }

    public function description(): ?string
    {
        return 'Все комнаты планирования';
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::table('rooms', [
                TD::make('id', 'ID')->sort()->width('80px'),

                TD::make('name', 'Название')
                    ->filter(TD::FILTER_TEXT)
                    ->render(fn (Rooms $room) => Link::make($room->name)
                        ->route('platform.rooms.edit', $room)),

                TD::make('hash', 'Ссылка')->render(fn (Rooms $room) => $room->hash),

                TD::make('stage', 'Этап')->sort()->width('80px'),

                TD::make('owner', 'Владелец')->filter(TD::FILTER_TEXT),

                TD::make('tasks_count', 'Задач')->sort()->width('90px'),

                TD::make('created_at', 'Создана')
                    ->sort()
                    ->render(fn (Rooms $room) => $room->created_at?->format('d.m.Y H:i')),
            ]),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Orchid\Screens;

use App\Models\Connections;
use App\Models\News;
use App\Models\Rooms;
use App\Models\Tasks;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Screen;
use Orchid\Screen\TD;
use Orchid\Support\Facades\Layout;

class PlatformScreen extends Screen
{
    /**
     * Данные для экрана обзора.
     */
    public function query(): iterable
    {
        return [
            'rooms' => (string) Rooms::count(),
            'tasks' => (string) Tasks::count(),
            'news' => (string) News::count(),
            'connections' => (string) Connections::where('active', 1)->count(),
            'latest' => Rooms::withCount('tasks')
                ->orderByDesc('updated_at')
                ->limit(8)
                ->get(),
        ];
    }

    public function name(): ?string
    {
        return 'Обзор';
    }

    public function description(): ?string
    {
        return 'Сводка по проекту Planning Poker';
    }

    public function permission(): ?iterable
    {
        return ['platform.index'];
    }

    public function commandBar(): iterable
    {
        return [
            Link::make('Открыть сайт')
                ->icon('bs.box-arrow-up-right')
                ->href('/')
                ->target('_blank'),

            Link::make('Новая новость')
                ->icon('bs.plus-circle')
                ->route('platform.news.create'),
        ];
    }

    public function layout(): iterable
    {
        return [
            Layout::metrics([
                'Комнаты' => 'rooms',
                'Задачи' => 'tasks',
                'Новости' => 'news',
                'Сейчас в сети' => 'connections',
            ]),

            Layout::table('latest', [
                TD::make('name', 'Комната')
                    ->render(fn (Rooms $room) => Link::make($room->name ?: 'без названия')
                        ->route('platform.rooms.edit', $room->id)),

                TD::make('tasks_count', 'Задач')
                    ->alignCenter()
                    ->width('90px'),

                TD::make('stage', 'Этап')
                    ->alignCenter()
                    ->width('90px'),

                TD::make('updated_at', 'Обновлена')
                    ->render(fn (Rooms $room) => $room->updated_at?->diffForHumans() ?? '—'),
            ])->title('Последние активные комнаты'),
        ];
    }
}

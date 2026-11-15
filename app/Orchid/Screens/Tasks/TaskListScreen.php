<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Tasks;

use App\Models\Tasks;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Screen;
use Orchid\Screen\TD;
use Orchid\Support\Facades\Layout;

class TaskListScreen extends Screen
{
    public function query(): iterable
    {
        return [
            'tasks' => Tasks::with('room')
                ->filters()
                ->defaultSort('id', 'desc')
                ->paginate(30),
        ];
    }

    public function name(): ?string
    {
        return 'Задачи';
    }

    public function description(): ?string
    {
        return 'Все задачи из всех комнат';
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::table('tasks', [
                TD::make('id', 'ID')->sort()->width('70px'),

                TD::make('text', 'Задача')
                    ->filter(TD::FILTER_TEXT)
                    ->render(fn (Tasks $task) => Link::make((string) str($task->text)->limit(60))
                        ->route('platform.tasks.edit', $task)),

                TD::make('room.name', 'Комната')
                    ->render(fn (Tasks $task) => $task->room?->name),

                TD::make('order', 'Порядок')->sort()->width('100px'),

                TD::make('story_point', 'Оценка')->width('100px'),

                TD::make('created_at', 'Создана')
                    ->sort()
                    ->render(fn (Tasks $task) => $task->created_at?->format('d.m.Y H:i')),
            ]),
        ];
    }
}

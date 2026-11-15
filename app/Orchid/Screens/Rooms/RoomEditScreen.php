<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Rooms;

use App\Models\Rooms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Screen;
use Orchid\Screen\TD;
use Orchid\Support\Facades\Alert;
use Orchid\Support\Facades\Layout;

class RoomEditScreen extends Screen
{
    /**
     * @var Rooms
     */
    public $room;

    public function query(Rooms $room): iterable
    {
        $room->loadCount('tasks');

        $this->room = $room;

        return [
            'room'      => $room,
            'tasks'     => $room->tasks()->orderBy('order')->get(),
            'is_exists' => $room->exists,
        ];
    }

    public function name(): ?string
    {
        return $this->room?->exists ? 'Комната: '.$this->room->name : 'Комната';
    }

    public function description(): ?string
    {
        return $this->room?->exists
            ? 'Ссылка: /room/'.$this->room->hash.' · задач: '.$this->room->tasks_count
            : null;
    }

    public function commandBar(): iterable
    {
        return [
            Link::make('Назад')->icon('bs.arrow-left')->route('platform.rooms'),

            Button::make('Удалить')
                ->icon('bs.trash3')
                ->method('remove')
                ->confirm('Удалить комнату вместе с задачами?'),
        ];
    }

    public function layout(): iterable
    {
        return [
            Layout::rows([
                Input::make('room.name')
                    ->title('Название')
                    ->maxlength(50)
                    ->required(),

                Input::make('room.owner')
                    ->title('Владелец (UUID)')
                    ->help('Идентификатор пользователя из куки uid'),

                Input::make('room.active_task_id')
                    ->type('number')
                    ->title('Активная задача (ID)'),
            ]),

            Layout::table('tasks', [
                TD::make('id', 'ID')->width('70px'),
                TD::make('text', 'Задача')->render(fn ($task) => (string) str($task->text)->limit(70)),
                TD::make('order', 'Порядок')->width('100px'),
                TD::make('story_point', 'Оценка')->width('100px'),
            ]),
        ];
    }

    /**
     * @return RedirectResponse
     */
    public function save(Rooms $room, Request $request)
    {
        $room->fill($request->input('room', []))->save();

        Alert::success('Комната сохранена');

        return redirect()->route('platform.rooms.edit', $room);
    }

    /**
     * @return RedirectResponse
     */
    public function remove(Rooms $room)
    {
        $room->tasks()->delete();
        $room->delete();

        Alert::success('Комната удалена');

        return redirect()->route('platform.rooms');
    }
}

<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Tasks;

use App\Models\Rooms;
use App\Models\Tasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Fields\Select;
use Orchid\Screen\Fields\TextArea;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Alert;
use Orchid\Support\Facades\Layout;

class TaskEditScreen extends Screen
{
    /**
     * @var Tasks
     */
    public $task;

    public function query(Tasks $task): iterable
    {
        $this->task = $task;

        return [
            'task'  => $task,
            'rooms' => Rooms::orderBy('name')->get()
                ->mapWithKeys(fn (Rooms $room) => [$room->id => $room->name]),
        ];
    }

    public function name(): ?string
    {
        return $this->task?->exists ? 'Задача #'.$this->task->id : 'Задача';
    }

    public function commandBar(): iterable
    {
        return [
            Link::make('Назад')->icon('bs.arrow-left')->route('platform.tasks'),

            Button::make('Удалить')
                ->icon('bs.trash3')
                ->method('remove')
                ->confirm('Удалить задачу?')
                ->canSee((bool) $this->task?->exists),
        ];
    }

    public function layout(): iterable
    {
        return [
            Layout::rows([
                Select::make('task.room_id')
                    ->title('Комната')
                    ->options($this->query()[0]['rooms'] ?? [])
                    ->required(),

                TextArea::make('task.text')
                    ->title('Текст задачи')
                    ->rows(4)
                    ->required(),

                Input::make('task.order')
                    ->type('number')
                    ->title('Порядок'),

                Input::make('task.story_point')
                    ->title('Оценка (story point)'),
            ]),
        ];
    }

    /**
     * @return RedirectResponse
     */
    public function save(Tasks $task, Request $request)
    {
        $task->fill($request->input('task', []))->save();

        Alert::success('Задача сохранена');

        return redirect()->route('platform.tasks.edit', $task);
    }

    /**
     * @return RedirectResponse
     */
    public function remove(Tasks $task)
    {
        $task->delete();

        Alert::success('Задача удалена');

        return redirect()->route('platform.tasks');
    }
}

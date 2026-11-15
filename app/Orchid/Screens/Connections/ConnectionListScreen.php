<?php

declare(strict_types=1);

namespace App\Orchid\Screens\Connections;

use App\Models\Connections;
use Orchid\Screen\Screen;
use Orchid\Screen\TD;
use Orchid\Support\Facades\Layout;

/**
 * Подключения к комнатам — только просмотр.
 * Это рантайм-данные шлюза, редактировать их руками нельзя.
 */
class ConnectionListScreen extends Screen
{
    public function query(): iterable
    {
        return [
            'connections' => Connections::query()
                ->filters()
                ->defaultSort('id', 'desc')
                ->paginate(30),
        ];
    }

    public function name(): ?string
    {
        return 'Подключения';
    }

    public function description(): ?string
    {
        return 'Активные и недавние сессии WebSocket (только чтение)';
    }

    public function commandBar(): iterable
    {
        return [];
    }

    public function layout(): iterable
    {
        return [
            Layout::table('connections', [
                TD::make('id', 'ID')->width('120px'),
                TD::make('name', 'Имя')->filter(TD::FILTER_TEXT),
                TD::make('room_id', 'Комната'),
                TD::make('uid', 'UID')->width('120px'),
                TD::make('active', 'Активно')
                    ->sort()
                    ->render(fn (Connections $c) => $c->active ? 'да' : 'нет'),
            ]),
        ];
    }
}

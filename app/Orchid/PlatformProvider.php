<?php

declare(strict_types=1);

namespace App\Orchid;

use Orchid\Platform\Dashboard;
use Orchid\Platform\ItemPermission;
use Orchid\Platform\OrchidServiceProvider;
use Orchid\Screen\Actions\Menu;

class PlatformProvider extends OrchidServiceProvider
{
    public function boot(Dashboard $dashboard): void
    {
        parent::boot($dashboard);

        // ...
    }

    /**
     * Меню админки.
     *
     * @return Menu[]
     */
    public function menu(): array
    {
        return [
            Menu::make('Обзор')
                ->icon('bs.clipboard-data')
                ->route('platform.main'),

            Menu::make('Комнаты')
                ->icon('bs.people')
                ->route('platform.rooms')
                ->title('Данные'),

            Menu::make('Задачи')
                ->icon('bs.check2-square')
                ->route('platform.tasks'),

            Menu::make('Новости')
                ->icon('bs.newspaper')
                ->route('platform.news')
                ->divider(),

            Menu::make('Подключения')
                ->icon('bs.plug')
                ->route('platform.connections')
                ->title('Диагностика')
                ->divider(),

            Menu::make(__('Users'))
                ->icon('bs.people')
                ->route('platform.systems.users')
                ->permission('platform.systems.users')
                ->title(__('Access Controls')),

            Menu::make(__('Roles'))
                ->icon('bs.shield')
                ->route('platform.systems.roles')
                ->permission('platform.systems.roles'),
        ];
    }

    /**
     * Права доступа.
     *
     * @return ItemPermission[]
     */
    public function permissions(): array
    {
        return [
            ItemPermission::group(__('System'))
                ->addPermission('platform.systems.roles', __('Roles'))
                ->addPermission('platform.systems.users', __('Users')),
        ];
    }
}

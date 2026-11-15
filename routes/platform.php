<?php

declare(strict_types=1);

use App\Orchid\Screens\Connections\ConnectionListScreen;
use App\Orchid\Screens\News\NewsEditScreen;
use App\Orchid\Screens\News\NewsListScreen;
use App\Orchid\Screens\PlatformScreen;
use App\Orchid\Screens\Role\RoleEditScreen;
use App\Orchid\Screens\Role\RoleListScreen;
use App\Orchid\Screens\Rooms\RoomEditScreen;
use App\Orchid\Screens\Rooms\RoomListScreen;
use App\Orchid\Screens\Tasks\TaskEditScreen;
use App\Orchid\Screens\Tasks\TaskListScreen;
use App\Orchid\Screens\User\UserEditScreen;
use App\Orchid\Screens\User\UserListScreen;
use App\Orchid\Screens\User\UserProfileScreen;
use Illuminate\Support\Facades\Route;
use Tabuna\Breadcrumbs\Trail;

/*
|--------------------------------------------------------------------------
| Маршруты админки Orchid
|--------------------------------------------------------------------------
*/

// Главная
Route::screen('/main', PlatformScreen::class)
    ->name('platform.main');

// Профиль
Route::screen('profile', UserProfileScreen::class)
    ->name('platform.profile')
    ->breadcrumbs(fn (Trail $trail) => $trail
        ->parent('platform.index')
        ->push(__('Profile'), route('platform.profile')));

// ---- Комнаты ----
Route::screen('rooms', RoomListScreen::class)
    ->name('platform.rooms')
    ->breadcrumbs(fn (Trail $trail) => $trail
        ->parent('platform.index')
        ->push('Комнаты', route('platform.rooms')));

Route::screen('rooms/{room}/edit', RoomEditScreen::class)
    ->name('platform.rooms.edit')
    ->breadcrumbs(fn (Trail $trail, $room) => $trail
        ->parent('platform.rooms')
        ->push($room->name, route('platform.rooms.edit', $room)));

// ---- Задачи ----
Route::screen('tasks', TaskListScreen::class)
    ->name('platform.tasks')
    ->breadcrumbs(fn (Trail $trail) => $trail
        ->parent('platform.index')
        ->push('Задачи', route('platform.tasks')));

Route::screen('tasks/{task}/edit', TaskEditScreen::class)
    ->name('platform.tasks.edit')
    ->breadcrumbs(fn (Trail $trail, $task) => $trail
        ->parent('platform.tasks')
        ->push('Задача #'.$task->id, route('platform.tasks.edit', $task)));

// ---- Новости ----
Route::screen('news', NewsListScreen::class)
    ->name('platform.news')
    ->breadcrumbs(fn (Trail $trail) => $trail
        ->parent('platform.index')
        ->push('Новости', route('platform.news')));

Route::screen('news/create', NewsEditScreen::class)
    ->name('platform.news.create')
    ->breadcrumbs(fn (Trail $trail) => $trail
        ->parent('platform.news')
        ->push('Новая новость', route('platform.news.create')));

Route::screen('news/{news}/edit', NewsEditScreen::class)
    ->name('platform.news.edit')
    ->breadcrumbs(fn (Trail $trail, $news) => $trail
        ->parent('platform.news')
        ->push($news->title, route('platform.news.edit', $news)));

// ---- Подключения (только чтение) ----
Route::screen('connections', ConnectionListScreen::class)
    ->name('platform.connections')
    ->breadcrumbs(fn (Trail $trail) => $trail
        ->parent('platform.index')
        ->push('Подключения', route('platform.connections')));

// ---- Система: пользователи и роли ----
Route::screen('users/{user}/edit', UserEditScreen::class)
    ->name('platform.systems.users.edit')
    ->breadcrumbs(fn (Trail $trail, $user) => $trail
        ->parent('platform.systems.users')
        ->push($user->name, route('platform.systems.users.edit', $user)));

Route::screen('users/create', UserEditScreen::class)
    ->name('platform.systems.users.create')
    ->breadcrumbs(fn (Trail $trail) => $trail
        ->parent('platform.systems.users')
        ->push(__('Create'), route('platform.systems.users.create')));

Route::screen('users', UserListScreen::class)
    ->name('platform.systems.users')
    ->breadcrumbs(fn (Trail $trail) => $trail
        ->parent('platform.index')
        ->push(__('Users'), route('platform.systems.users')));

Route::screen('roles/{role}/edit', RoleEditScreen::class)
    ->name('platform.systems.roles.edit')
    ->breadcrumbs(fn (Trail $trail, $role) => $trail
        ->parent('platform.systems.roles')
        ->push($role->name, route('platform.systems.roles.edit', $role)));

Route::screen('roles/create', RoleEditScreen::class)
    ->name('platform.systems.roles.create')
    ->breadcrumbs(fn (Trail $trail) => $trail
        ->parent('platform.systems.roles')
        ->push(__('Create'), route('platform.systems.roles.create')));

Route::screen('roles', RoleListScreen::class)
    ->name('platform.systems.roles')
    ->breadcrumbs(fn (Trail $trail) => $trail
        ->parent('platform.index')
        ->push(__('Roles'), route('platform.systems.roles')));

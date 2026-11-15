<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->bind(
            \App\Repositories\RoomsRepositoryInterface::class,
            \App\Repositories\RoomsRepository::class
        );

        $this->app->bind(
            \App\Repositories\TasksRepositoryInterface::class,
            \App\Repositories\TasksRepository::class
        );
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // В проде приложение стоит за reverse proxy (Nginx Proxy Manager),
        // который терминирует TLS. Сам Laravel получает обычный http-запрос,
        // поэтому все ссылки и ассеты генерировались бы с http:// — браузер
        // блокирует их как mixed content. Принудительно ставим https.
        if ($this->app->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }
    }
}

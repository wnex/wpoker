<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Определяет язык интерфейса.
 *
 * Приоритет: выбор пользователя (в сессии) -> язык браузера -> fallback.
 * Поддерживаются только en и ru.
 */
class SetLocale
{
    public const SUPPORTED = ['en', 'ru'];

    /**
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $locale = $request->session()->get('locale');

        if (!in_array($locale, self::SUPPORTED, true)) {
            $locale = $this->fromBrowser($request->header('Accept-Language'));
        }

        app()->setLocale($locale);

        return $next($request);
    }

    /**
     * Первый поддерживаемый язык из заголовка Accept-Language.
     * Пример: "ru-RU,ru;q=0.9,en-US;q=0.8" -> "ru".
     *
     * @param  string|null  $header
     * @return string
     */
    private function fromBrowser(?string $header)
    {
        if (empty($header)) {
            return config('app.fallback_locale', 'en');
        }

        foreach (explode(',', $header) as $part) {
            $tag = substr(strtolower(trim(explode(';', $part)[0])), 0, 2);

            if (in_array($tag, self::SUPPORTED, true)) {
                return $tag;
            }
        }

        return config('app.fallback_locale', 'en');
    }
}

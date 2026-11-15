<?php

declare(strict_types=1);

namespace App\Orchid\Screens\News;

use App\Models\News;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Screen;
use Orchid\Screen\TD;
use Orchid\Support\Facades\Alert;
use Orchid\Support\Facades\Layout;

class NewsListScreen extends Screen
{
    public function query(): iterable
    {
        return [
            'news' => News::filters()->defaultSort('id', 'desc')->paginate(25),
        ];
    }

    public function name(): ?string
    {
        return 'Новости';
    }

    public function description(): ?string
    {
        return 'Записи, которые видит блок News на сайте';
    }

    public function commandBar(): iterable
    {
        return [
            Link::make('Добавить')->icon('bs.plus-circle')->route('platform.news.create'),
        ];
    }

    public function layout(): iterable
    {
        return [
            Layout::table('news', [
                TD::make('id', 'ID')->sort()->width('70px'),

                TD::make('title', 'Заголовок')
                    ->filter(TD::FILTER_TEXT)
                    ->render(fn (News $item) => Link::make($item->title)
                        ->route('platform.news.edit', $item)),

                TD::make('active', 'Активна')
                    ->sort()
                    ->render(fn (News $item) => $item->active ? 'да' : 'нет'),

                TD::make('created_at', 'Создана')
                    ->sort()
                    ->render(fn (News $item) => $item->created_at?->format('d.m.Y H:i')),

                TD::make('actions', '')
                    ->alignRight()
                    ->render(fn (News $item) => Button::make('')
                        ->icon('bs.trash3')
                        ->method('remove', ['id' => $item->id])
                        ->confirm('Удалить новость?')),
            ]),
        ];
    }

    public function remove(News $news)
    {
        $news->delete();

        Alert::success('Новость удалена');

        return redirect()->route('platform.news');
    }
}

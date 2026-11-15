<?php

declare(strict_types=1);

namespace App\Orchid\Screens\News;

use App\Models\News;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Actions\Link;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Fields\Switcher;
use Orchid\Screen\Fields\TextArea;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Alert;
use Orchid\Support\Facades\Layout;

class NewsEditScreen extends Screen
{
    /**
     * @var News
     */
    public $news;

    public function query(News $news): iterable
    {
        $this->news = $news;

        return [
            'news' => $news,
        ];
    }

    public function name(): ?string
    {
        return $this->news?->exists ? 'Новость: '.$this->news->title : 'Новая новость';
    }

    public function commandBar(): iterable
    {
        return [
            Link::make('Назад')->icon('bs.arrow-left')->route('platform.news'),

            Button::make('Сохранить')->icon('bs.check2')->method('save'),

            Button::make('Удалить')
                ->icon('bs.trash3')
                ->method('remove')
                ->confirm('Удалить новость?')
                ->canSee((bool) $this->news?->exists),
        ];
    }

    public function layout(): iterable
    {
        return [
            Layout::rows([
                Input::make('news.title')
                    ->title('Заголовок')
                    ->maxlength(500)
                    ->required(),

                TextArea::make('news.text')
                    ->title('Текст')
                    ->rows(10)
                    ->required(),

                Switcher::make('news.active')
                    ->title('Показывать на сайте')
                    ->sendTrueOrFalse(),
            ]),
        ];
    }

    /**
     * @return RedirectResponse
     */
    public function save(News $news, Request $request)
    {
        $news->fill($request->input('news', []))->save();

        Alert::success('Новость сохранена');

        return redirect()->route('platform.news.edit', $news);
    }

    /**
     * @return RedirectResponse
     */
    public function remove(News $news)
    {
        $news->delete();

        Alert::success('Новость удалена');

        return redirect()->route('platform.news');
    }
}

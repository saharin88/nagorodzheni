<?php

use App\Exceptions\WikipediaArticleFetchException;
use App\Services\WikipediaArticleFetcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('loads the article text and the lead image by the title', function () {
    fakeWikipediaArticle(
        'Стус Василь Семенович',
        "Стус Василь Семенович — український поет, прозаїк, мислитель, перекладач і правозахисник.\n\nНародився 1938 року.",
        'https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg',
    );

    $article = app(WikipediaArticleFetcher::class)->fetch('Стус Василь Семенович');

    expect($article->title)->toBe('Стус Василь Семенович')
        ->and($article->text)->toContain('український поет')
        ->and($article->photoUrl)->toBe('https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg')
        ->and($article->url)->toBe('https://uk.wikipedia.org/wiki/'.rawurlencode('Стус_Василь_Семенович'));

    Http::assertSent(fn (Request $request): bool => $request['titles'] === 'Стус Василь Семенович'
        && $request['explaintext'] === '1'
        && $request['prop'] === 'extracts|pageimages|pageprops|info'
        && $request['inprop'] === 'url'
        && $request['redirects'] === '1');
});

it('uses the resolved title of a redirected article', function () {
    fakeWikipediaPage([
        'pageid' => 10,
        'title' => 'Стус Василь Семенович',
        'extract' => 'Стус Василь Семенович — український поет.',
    ]);

    $article = app(WikipediaArticleFetcher::class)->fetch('Василь Стус');

    expect($article->title)->toBe('Стус Василь Семенович')
        ->and($article->photoUrl)->toBeNull();
});

it('rejects a missing article', function () {
    fakeWikipediaPage([
        'pageid' => 0,
        'title' => 'Невідома особа',
        'missing' => true,
    ]);

    expect(fn () => app(WikipediaArticleFetcher::class)->fetch('Невідома особа'))
        ->toThrow(WikipediaArticleFetchException::class, __('Unable to find a Wikipedia article by this title.'));
});

it('rejects a disambiguation page', function () {
    fakeWikipediaPage([
        'pageid' => 20,
        'title' => 'Іваненко Іван Іванович',
        'extract' => 'Іваненко Іван Іванович — кілька осіб.',
        'pageprops' => ['disambiguation' => ''],
    ]);

    expect(fn () => app(WikipediaArticleFetcher::class)->fetch('Іваненко Іван Іванович'))
        ->toThrow(
            WikipediaArticleFetchException::class,
            __('The Wikipedia page is a disambiguation page. Choose the exact article title.'),
        );
});

it('rejects an article without text', function () {
    fakeWikipediaPage([
        'pageid' => 30,
        'title' => 'Порожня стаття',
        'extract' => '   ',
    ]);

    expect(fn () => app(WikipediaArticleFetcher::class)->fetch('Порожня стаття'))
        ->toThrow(
            WikipediaArticleFetchException::class,
            __('The Wikipedia article has no text to generate a biography from.'),
        );
});

it('rejects a blank title before sending a request', function () {
    Http::fake();

    expect(fn () => app(WikipediaArticleFetcher::class)->fetch('   '))
        ->toThrow(WikipediaArticleFetchException::class, __('The Wikipedia article title is required.'));

    Http::assertNothingSent();
});

it('reports a failed API request', function () {
    Http::fake([
        '*' => Http::response('', 400),
    ]);

    expect(fn () => app(WikipediaArticleFetcher::class)->fetch('Стус Василь Семенович'))
        ->toThrow(WikipediaArticleFetchException::class, __('Unable to reach Wikipedia. Please try again later.'));
});

it('ignores a thumbnail that is not hosted on Wikimedia', function () {
    fakeWikipediaArticle('Стус Василь Семенович', 'Стус Василь Семенович — український поет.', 'https://example.com/photo.jpg');

    $article = app(WikipediaArticleFetcher::class)->fetch('Стус Василь Семенович');

    expect($article->photoUrl)->toBeNull();
});

it('ignores an article url that is not hosted on Wikipedia', function () {
    fakeWikipediaArticle(
        'Стус Василь Семенович',
        'Стус Василь Семенович — український поет.',
        url: 'https://example.com/wiki/Stus',
    );

    $article = app(WikipediaArticleFetcher::class)->fetch('Стус Василь Семенович');

    expect($article->url)->toBeNull();
});

it('truncates an overly long article at a sentence boundary', function () {
    $sentence = 'Стус Василь Семенович був українським поетом і правозахисником. ';
    $text = str_repeat($sentence, 1000); // 63000 characters

    fakeWikipediaArticle('Стус Василь Семенович', $text);

    $article = app(WikipediaArticleFetcher::class)->fetch('Стус Василь Семенович');

    expect(mb_strlen($article->text, 'UTF-8'))->toBeLessThanOrEqual(60000)
        ->and($article->text)->toEndWith('.');
});

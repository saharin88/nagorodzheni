<?php

use App\Contracts\DecreeHtmlFetcher;
use App\Contracts\RadaAwardDecreeListParser;
use App\Exceptions\DecreeParseException;
use Tests\TestCase;

uses(TestCase::class);

function fakeRadaListHtml(string $html): void
{
    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchFreshHtml')->andReturn($html);

    app()->instance(DecreeHtmlFetcher::class, $fetcher);
}

it('parses the decrees of the classification pages with their metadata', function () {
    $listUrl = 'https://zakon.rada.gov.ua/laws/main/j530y1998';
    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchFreshHtml')->once()->with($listUrl)->andReturn(decreeFixture('rada_list_1998.html'));
    $fetcher->shouldReceive('fetchFreshHtml')->once()->with($listUrl.'/page2')->andReturn(decreeFixture('rada_list_1998_page2.html'));
    app()->instance(DecreeHtmlFetcher::class, $fetcher);

    expect(app(RadaAwardDecreeListParser::class)->getDecrees($listUrl))->toBe([
        [
            'number' => '1421/98',
            'url' => 'https://zakon.rada.gov.ua/laws/show/1421/98',
            'date' => '1998-12-31',
            'title' => 'Про відзначення нагородами України',
            'type' => 'Указ Президента України',
            'has_text' => true,
        ],
        [
            'number' => '1317/98',
            'url' => 'https://zakon.rada.gov.ua/laws/show/1317/98',
            'date' => '1998-11-26',
            'title' => 'Про нагородження відзнакою Президента України "Герой України"',
            'type' => 'Указ Президента України',
            'has_text' => true,
        ],
        [
            'number' => '634/92',
            'url' => 'https://zakon.rada.gov.ua/laws/show/634/92',
            'date' => '1992-12-25',
            'title' => 'Про присвоєння почесного звання "Заслужений діяч науки і техніки України"',
            'type' => 'Указ Президента України',
            'has_text' => false,
        ],
        [
            'number' => '1926в-XII',
            'url' => 'https://zakon.rada.gov.ua/laws/show/1926%D0%B2-12',
            'date' => '1991-12-04',
            'title' => 'Про відзначення працівників Черкаської фабрики імені Лесі Українки державними нагородами України',
            'type' => 'Указ Президії Верховної Ради України',
            'has_text' => true,
        ],
        [
            'number' => '18/91',
            'url' => 'https://zakon.rada.gov.ua/laws/show/18/91',
            'date' => '1991-12-27',
            'title' => 'Про присвоєння Кобзону Й.Д. почесного звання "Народний артист України"',
            'type' => 'Указ Президента України',
            'has_text' => true,
        ],
    ]);
});

it('rejects the page that carries no document list', function () {
    $listUrl = 'https://zakon.rada.gov.ua/laws/main/j530y1998';

    fakeRadaListHtml('<html lang="uk"><body><p>Access is denied</p></body></html>');

    expect(fn () => app(RadaAwardDecreeListParser::class)->getDecrees($listUrl))
        ->toThrow(DecreeParseException::class, __('Unable to parse the decree list [:url].', ['url' => $listUrl]));
});

it('reads the list pages from the site instead of the disk cache', function () {
    $listUrl = 'https://zakon.rada.gov.ua/laws/main/j530y1998';
    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchFreshHtml')->once()->with($listUrl)->andReturn(decreeFixture('rada_list_1998.html'));
    $fetcher->shouldReceive('fetchFreshHtml')->once()->with($listUrl.'/page2')->andReturn(decreeFixture('rada_list_1998_page2.html'));
    $fetcher->shouldNotReceive('fetchHtml');
    app()->instance(DecreeHtmlFetcher::class, $fetcher);

    expect(app(RadaAwardDecreeListParser::class)->getDecrees($listUrl))->toHaveCount(5);
});

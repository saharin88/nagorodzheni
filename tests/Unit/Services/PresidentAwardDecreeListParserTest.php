<?php

use App\Contracts\AwardDecreeListParser;
use App\Contracts\DecreeHtmlFetcher;
use App\Exceptions\DecreeParseException;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Read the list fixture with its pagination block cut off, so that the page passes for
 * the only page of its search.
 */
function decreeFixtureWithoutPagination(): string
{
    $html = (string) preg_replace('#<div class="pagination">.*?</div>#su', '', decreeFixture('award_decrees_list.html'));

    expect($html)->not->toContain('class="pagination"');

    return $html;
}

/**
 * Serve the given list page through the fetcher contract, so that the parser tests
 * never touch the network or the disk cache of CachedPresidentDecreeFetcher.
 */
function fakeDecreeListHtml(string $html): void
{
    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchFreshHtml')->andReturn($html);

    app()->instance(DecreeHtmlFetcher::class, $fetcher);
}

it('parses the decrees of the search page, newest first', function () {
    $listUrl = 'https://www.president.gov.ua/documents/decrees';

    fakeDecreeListHtml(decreeFixture('award_decrees_list.html'));

    expect(app(AwardDecreeListParser::class)->getDecrees($listUrl))->toBe([
        [
            'number' => '904/2026',
            'url' => 'https://www.president.gov.ua/documents/9042026-61557',
            'date' => '2026-09-14',
        ],
        [
            'number' => '902/2026',
            'url' => 'https://www.president.gov.ua/documents/9022026-61581',
            'date' => '2026-09-14',
        ],
        [
            'number' => '897/2026',
            'url' => 'https://www.president.gov.ua/documents/8972026-61565',
            'date' => '2026-09-12',
        ],
        [
            'number' => '875/2026',
            'url' => 'https://www.president.gov.ua/documents/8752026-61465',
            'date' => '2026-09-04',
        ],
    ]);
});

it('reads the list pages from the site instead of the disk cache', function () {
    $listUrl = 'https://www.president.gov.ua/documents/decrees';

    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchFreshHtml')->once()->with($listUrl)->andReturn(decreeFixture('award_decrees_list.html'));
    $fetcher->shouldReceive('fetchFreshHtml')->once()->with($listUrl.'?page=2')->andReturn(decreeFixture('award_decrees_list.html'));
    $fetcher->shouldNotReceive('fetchHtml');

    app()->instance(DecreeHtmlFetcher::class, $fetcher);

    app(AwardDecreeListParser::class)->getDecrees($listUrl);
});

it('skips the list entries that carry no decree number', function () {
    fakeDecreeListHtml(<<<'HTML'
        <!DOCTYPE html>
        <html lang="ua">
            <body>
                <div class="search_result_body">
                    <div class="doc_item">
                        <h3><a href="https://www.president.gov.ua/documents/9042026-61557">УКАЗ ПРЕЗИДЕНТА УКРАЇНИ №904/2026</a></h3>
                    </div>
                    <div class="doc_item">
                        <h3><a href="https://www.president.gov.ua/documents/9322026-61673">УКАЗ ПРЕЗИДЕНТА УКРАЇНИ</a></h3>
                    </div>
                    <div class="doc_item">
                        <h3>Розпорядження Президента України</h3>
                    </div>
                </div>
            </body>
        </html>
        HTML);

    expect(app(AwardDecreeListParser::class)->getDecrees('https://www.president.gov.ua/documents/decrees'))->toBe([
        [
            'number' => '904/2026',
            'url' => 'https://www.president.gov.ua/documents/9042026-61557',
        ],
    ]);
});

it('rejects the page that carries no list of the results', function () {
    $listUrl = 'https://www.president.gov.ua/documents/decrees';

    fakeDecreeListHtml('<html lang="ua"><body><p>Access is denied</p></body></html>');

    expect(fn () => app(AwardDecreeListParser::class)->getDecrees($listUrl))
        ->toThrow(DecreeParseException::class, __('Unable to parse the decree list [:url].', ['url' => $listUrl]));
});

it('returns nothing when the results container lists no document', function () {
    $listUrl = 'https://www.president.gov.ua/documents/decrees';

    fakeDecreeListHtml(<<<'HTML'
        <!DOCTYPE html>
        <html lang="ua">
            <body>
                <div class="search_result_body">
                    <div class="tabs_container">
                        <div id="res" class="tab_pane act">Наразі документи відсутні</div>
                    </div>
                    <div class="pagination"></div>
                </div>
            </body>
        </html>
        HTML);

    expect(app(AwardDecreeListParser::class)->getDecrees($listUrl))->toBe([]);
});

it('reads every page of the search that spreads its decrees over several pages', function () {
    $listUrl = 'https://www.president.gov.ua/documents/decrees?s-text=%D0%BF%D1%80%D0%B8%D1%81%D1%83%D0%B4%D0%B6%D0%B5%D0%BD%D0%BD%D1%8F';

    $firstPage = <<<'HTML'
        <!DOCTYPE html>
        <html lang="ua">
            <body>
                <div class="search_result_body">
                    <div class="doc_item">
                        <h3><a href="https://www.president.gov.ua/documents/11382026-62541">УКАЗ ПРЕЗИДЕНТА УКРАЇНИ №1138/2026</a></h3>
                    </div>
                </div>
                <div class="pagination">
                    <ul>
                        <li><a class="pag" href="LIST_URL&amp;page=2">2</a></li>
                    </ul>
                </div>
            </body>
        </html>
        HTML;

    $secondPage = <<<'HTML'
        <!DOCTYPE html>
        <html lang="ua">
            <body>
                <div class="search_result_body">
                    <div class="doc_item">
                        <h3><a href="https://www.president.gov.ua/documents/4202026-41621">УКАЗ ПРЕЗИДЕНТА УКРАЇНИ №42/2026</a></h3>
                    </div>
                </div>
                <div class="pagination">
                    <ul>
                        <li><a class="pag act" href="javascript:void(0);">2</a></li>
                    </ul>
                </div>
            </body>
        </html>
        HTML;

    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchFreshHtml')
        ->once()
        ->with($listUrl)
        ->andReturn(str_replace('LIST_URL', $listUrl, $firstPage));
    $fetcher->shouldReceive('fetchFreshHtml')
        ->once()
        ->with($listUrl.'&page=2')
        ->andReturn($secondPage);

    app()->instance(DecreeHtmlFetcher::class, $fetcher);

    expect(app(AwardDecreeListParser::class)->getDecrees($listUrl))->toBe([
        [
            'number' => '1138/2026',
            'url' => 'https://www.president.gov.ua/documents/11382026-62541',
        ],
        [
            'number' => '42/2026',
            'url' => 'https://www.president.gov.ua/documents/4202026-41621',
        ],
    ]);
});

it('asks for the next page only while the search page links one', function () {
    $listUrl = 'https://www.president.gov.ua/documents/decrees?s-text=%D0%BF%D1%80%D0%B8%D1%81%D1%83%D0%B4%D0%B6%D0%B5%D0%BD%D0%BD%D1%8F';

    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchFreshHtml')
        ->once()
        ->with($listUrl)
        ->andReturn(decreeFixtureWithoutPagination());

    app()->instance(DecreeHtmlFetcher::class, $fetcher);

    expect(app(AwardDecreeListParser::class)->getDecrees($listUrl))->toHaveCount(4);
});

it('keeps a decree that moves to the next page between the requests once', function () {
    $listUrl = 'https://www.president.gov.ua/documents/decrees?s-text=%D0%BF%D1%80%D0%B8%D1%81%D1%83%D0%B4%D0%B6%D0%B5%D0%BD%D0%BD%D1%8F';

    $page = <<<'HTML'
        <!DOCTYPE html>
        <html lang="ua">
            <body>
                <div class="search_result_body">
                    <div class="doc_item">
                        <h3><a href="https://www.president.gov.ua/documents/11382026-62541">УКАЗ ПРЕЗИДЕНТА УКРАЇНИ №1138/2026</a></h3>
                    </div>
                </div>
                <div class="pagination">
                    <ul>
                        <li><a class="pag" href="LIST_URL&amp;page=2">2</a></li>
                    </ul>
                </div>
            </body>
        </html>
        HTML;

    $lastPage = str_replace('LIST_URL&amp;page=2', 'javascript:void(0);', $page);

    $fetcher = Mockery::mock(DecreeHtmlFetcher::class);
    $fetcher->shouldReceive('fetchFreshHtml')->twice()->andReturnUsing(
        fn (string $url): string => $url === $listUrl ? str_replace('LIST_URL', $listUrl, $page) : $lastPage,
    );

    app()->instance(DecreeHtmlFetcher::class, $fetcher);

    expect(app(AwardDecreeListParser::class)->getDecrees($listUrl))->toBe([
        [
            'number' => '1138/2026',
            'url' => 'https://www.president.gov.ua/documents/11382026-62541',
        ],
    ]);
});

<?php

use App\Contracts\AwardDecreeListParser;
use App\Contracts\AwardDecreeSynchronizer;
use App\Contracts\DecreeAwardeeParser;
use App\Exceptions\DecreeParseException;
use App\Jobs\InflectAwardeeNamesJob;
use App\Models\Decree;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('stores the new decrees of the list together with their awardees', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();

    Http::fake([decreeUrl('8752026-61465') => Http::response(decreeFixture('875_2026.html'), 200)]);

    $requestedSearches = [];

    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->with(Mockery::on(function (string $url) use (&$requestedSearches): bool {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            $requestedSearches[] = $query['s-text'] ?? '';

            return str_starts_with($url, 'https://www.president.gov.ua/documents/decrees?')
                && ($query['contain-rule'] ?? '') === 'contains';
        }))
        ->andReturn([
            [
                'number' => '875/2026',
                'url' => decreeUrl('8752026-61465'),
            ],
        ]);

    expect(app(AwardDecreeSynchronizer::class)->sync())
        ->toBe(['added' => 1, 'awardees' => 174, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 0]);

    // A decree that several searches list is stored once.
    expect($requestedSearches)->toBe([
        __('the search text of the decree list about state awards', locale: 'uk'),
        __('the search text of the decree list about awarding', locale: 'uk'),
        __('the search text of the decree list about the Hero of Ukraine title', locale: 'uk'),
        __('the search text of the decree list about honorary titles', locale: 'uk'),
        __('the search text of the decree list about an honorary title', locale: 'uk'),
        __('the search text of the decree list about awarding a prize', locale: 'uk'),
    ]);

    $decree = Decree::query()->sole();

    expect($decree->number)->toBe('875/2026')
        ->and($decree->date->toDateString())->toBe('2026-09-04')
        ->and($decree->url)->toBe(decreeUrl('8752026-61465'))
        ->and($decree->is_hero)->toBeFalse();

    $this->assertDatabaseCount('awardees', 174);
    Queue::assertPushed(InflectAwardeeNamesJob::class, function (InflectAwardeeNamesJob $job) use ($decree): bool {
        $decreeAwardeeIds = $decree->awardees()->pluck('id')->all();

        sort($job->awardeeIds);
        sort($decreeAwardeeIds);

        return $job->awardeeIds === $decreeAwardeeIds;
    });

    Http::assertSentCount(1);
});

it('stores the decrees of every search', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();

    Http::fake([
        decreeUrl('2642022-42217') => Http::response(decreeFixture('264_2022.html'), 200),
        decreeUrl('8752026-61465') => Http::response(decreeFixture('875_2026.html'), 200),
    ]);

    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andReturnUsing(function (string $url): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            return ($query['s-text'] ?? '') === __('the search text of the decree list about the Hero of Ukraine title', locale: 'uk')
                ? [['number' => '264/2022', 'url' => decreeUrl('2642022-42217')]]
                : [['number' => '875/2026', 'url' => decreeUrl('8752026-61465')]];
        });

    expect(app(AwardDecreeSynchronizer::class)->sync())
        ->toBe(['added' => 2, 'awardees' => 179, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 0]);

    expect(Decree::query()->pluck('number')->sort()->values()->all())->toBe(['264/2022', '875/2026']);

    expect(Decree::query()->where('number', '264/2022')->sole()->is_hero)->toBeTrue()
        ->and(Decree::query()->where('number', '875/2026')->sole()->is_hero)->toBeFalse();

    $this->assertDatabaseCount('awardees', 179);
});

it('stores the decree that names the award it confers', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();

    Http::fake([decreeUrl('10792026-62297') => Http::response(decreeFixture('1079_2026.html'), 200)]);

    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andReturn([
            [
                'number' => '1079/2026',
                'url' => decreeUrl('10792026-62297'),
            ],
        ]);

    expect(app(AwardDecreeSynchronizer::class)->sync())
        ->toBe(['added' => 1, 'awardees' => 1, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 0]);

    $decree = Decree::query()->sole();

    expect($decree->number)->toBe('1079/2026')
        ->and($decree->date->toDateString())->toBe('2026-11-02')
        ->and($decree->is_hero)->toBeFalse();

    $this->assertDatabaseCount('awardees', 1);
    Queue::assertPushed(InflectAwardeeNamesJob::class);
});

it('stores nothing when every decree of the list is stored already', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();

    Decree::factory()->create([
        'number' => '875/2026',
        'url' => decreeUrl('8752026-61465'),
    ]);

    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andReturn([
            [
                'number' => '875/2026',
                'url' => decreeUrl('8752026-61465'),
            ],
        ]);

    expect(app(AwardDecreeSynchronizer::class)->sync())
        ->toBe(['added' => 0, 'awardees' => 0, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 0]);

    Http::assertNothingSent();
    Queue::assertNotPushed(InflectAwardeeNamesJob::class);

    $this->assertDatabaseCount('decrees', 1);
    $this->assertDatabaseCount('awardees', 0);
});

it('keeps importing the remaining decrees when one of them cannot be parsed', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();

    Http::fake([
        decreeUrl('8972026-61565') => Http::response('', 200),
        decreeUrl('8752026-61465') => Http::response(decreeFixture('875_2026.html'), 200),
    ]);

    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andReturn([
            [
                'number' => '897/2026',
                'url' => decreeUrl('8972026-61565'),
            ],
            [
                'number' => '875/2026',
                'url' => decreeUrl('8752026-61465'),
            ],
        ]);

    expect(app(AwardDecreeSynchronizer::class)->sync())
        ->toBe(['added' => 1, 'awardees' => 174, 'amendments' => 0, 'skipped' => 1, 'failedSearches' => 0]);

    expect(Decree::query()->pluck('number')->all())->toBe(['875/2026']);
});

it('removes the decree it has just stored when its awardees cannot be imported', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();
    Log::spy();

    Http::fake([decreeUrl('8752026-61465') => Http::response(decreeFixture('875_2026.html'), 200)]);

    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andReturn([
            [
                'number' => '875/2026',
                'url' => decreeUrl('8752026-61465'),
            ],
        ]);

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->andThrow(new DecreeParseException('Unable to parse decree awardees'));

    expect(app(AwardDecreeSynchronizer::class)->sync())
        ->toBe(['added' => 0, 'awardees' => 0, 'amendments' => 0, 'skipped' => 1, 'failedSearches' => 0]);

    $this->assertDatabaseEmpty('decrees');
    $this->assertDatabaseEmpty('awardees');
    $this->assertDatabaseEmpty('awards');
    Queue::assertNotPushed(InflectAwardeeNamesJob::class);

    $this->assertDatabaseCount('decrees', 0);
    $this->assertDatabaseCount('awardees', 0);

    Log::shouldHaveReceived('error')
        ->once()
        ->with(Mockery::type('string'), Mockery::type('array'));
});

it('stores the decree that amends other decrees with the links to its targets', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();

    $target = Decree::factory()->create([
        'number' => '37/2016',
        'date' => '2016-02-04',
        'url' => 'https://www.president.gov.ua/documents/372016-00000',
    ]);

    Http::fake([decreeUrl('2882026-59033') => Http::response(decreeFixture('288_2026.html'), 200)]);

    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andReturn([
            [
                'number' => '288/2026',
                'url' => decreeUrl('2882026-59033'),
            ],
        ]);

    expect(app(AwardDecreeSynchronizer::class)->sync())
        ->toBe(['added' => 1, 'awardees' => 0, 'amendments' => 101, 'skipped' => 0, 'failedSearches' => 0]);

    $decree = Decree::query()->where('number', '288/2026')->sole();

    expect($decree->is_amendment)->toBeTrue()
        ->and($decree->awardees()->count())->toBe(0)
        ->and($decree->amendmentLinks()->count())->toBe(101)
        ->and($decree->amendmentLinks()->whereNotNull('amended_decree_id')->count())->toBe(1)
        ->and($decree->amendmentLinks()->where('amended_number', '37/2016')->sole()->amended_decree_id)
        ->toBe($target->getKey());

    $this->assertDatabaseCount('awardees', 0);
    Queue::assertNotPushed(InflectAwardeeNamesJob::class);
});

it('imports the decrees of the searches that find any when a search finds nothing', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();

    Http::fake([decreeUrl('8752026-61465') => Http::response(decreeFixture('875_2026.html'), 200)]);

    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andReturnUsing(function (string $url): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            return ($query['s-text'] ?? '') === __('the search text of the decree list about honorary titles', locale: 'uk')
                ? []
                : [['number' => '875/2026', 'url' => decreeUrl('8752026-61465')]];
        });

    expect(app(AwardDecreeSynchronizer::class)->sync())
        ->toBe(['added' => 1, 'awardees' => 174, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 0]);

    expect(Decree::query()->pluck('number')->all())->toBe(['875/2026']);
});

it('imports the decrees of the searches that can be read when one search fails', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();
    Log::spy();

    Http::fake([decreeUrl('8752026-61465') => Http::response(decreeFixture('875_2026.html'), 200)]);

    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andReturnUsing(function (string $url): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            if (($query['s-text'] ?? '') === __('the search text of the decree list about honorary titles', locale: 'uk')) {
                throw new DecreeParseException('The site protection answered instead of the decree list');
            }

            return [['number' => '875/2026', 'url' => decreeUrl('8752026-61465')]];
        });

    expect(app(AwardDecreeSynchronizer::class)->sync())
        ->toBe(['added' => 1, 'awardees' => 174, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 1]);

    expect(Decree::query()->pluck('number')->all())->toBe(['875/2026']);

    Log::shouldHaveReceived('error')
        ->once()
        ->with(Mockery::type('string'), Mockery::type('array'));
});

it('fails when no search can be read', function () {
    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andThrow(new DecreeParseException('The site protection answered instead of the decree list'));

    expect(fn () => app(AwardDecreeSynchronizer::class)->sync())
        ->toThrow(DecreeParseException::class, __('None of the decree searches could be read.'));

    $this->assertDatabaseCount('decrees', 0);
});
it('searches the decrees of the given period', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();
    $periods = [];
    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andReturnUsing(function (string $url) use (&$periods): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $periods[] = [$query['date-from'] ?? null, $query['date-to'] ?? null];

            return [];
        });
    expect(app(AwardDecreeSynchronizer::class)->sync('2010-01-01', '2013-12-31'))
        ->toBe(['added' => 0, 'awardees' => 0, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 0]);
    expect($periods)->each->toBe(['01-01-2010', '31-12-2013']);
});
it('uses today as the end of the period when only the start date is given', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Http::preventStrayRequests();
    $periods = [];
    $this->mock(AwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->times(6)
        ->andReturnUsing(function (string $url) use (&$periods): array {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $periods[] = [$query['date-from'] ?? null, $query['date-to'] ?? null];

            return [];
        });
    expect(app(AwardDecreeSynchronizer::class)->sync('2010-01-01'))
        ->toBe(['added' => 0, 'awardees' => 0, 'amendments' => 0, 'skipped' => 0, 'failedSearches' => 0]);
    expect($periods)->each->toBe(['01-01-2010', now()->format('d-m-Y')]);
});

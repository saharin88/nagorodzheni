<?php

use App\Contracts\DecreeAwardeeParser;
use App\Contracts\RadaAwardDecreeListParser;
use App\Contracts\RadaAwardDecreeSynchronizer;
use App\Exceptions\DecreeParseException;
use App\Jobs\InflectAwardeeNamesJob;
use App\Models\Decree;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

it('imports the Rada award decrees and stores the page as the decree source', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Sleep::fake();
    Http::preventStrayRequests();

    $url = 'https://zakon.rada.gov.ua/laws/show/1317/98';
    Http::fake([$url => Http::response(decreeFixture('rada_1317_98.html'), 200)]);

    $this->mock(RadaAwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->once()
        ->with('https://zakon.rada.gov.ua/laws/main/j530y1998')
        ->andReturn([
            [
                'number' => '1317/98',
                'url' => $url,
                'date' => '1998-11-26',
                'title' => 'Про нагородження відзнакою Президента України "Герой України"',
                'type' => 'Указ Президента України',
                'has_text' => true,
            ],
            [
                'number' => '1400/98',
                'url' => 'https://zakon.rada.gov.ua/laws/show/1400/98',
                'date' => '1998-12-30',
                'title' => 'Про утворення комісії',
                'type' => 'Указ Президента України',
                'has_text' => true,
            ],
            [
                'number' => '1402/98',
                'url' => 'https://zakon.rada.gov.ua/laws/show/1402/98',
                'date' => '1998-12-30',
                'title' => 'Про відзначення державними нагородами України',
                'type' => 'Постанова Кабінету Міністрів України',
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
        ]);

    expect(app(RadaAwardDecreeSynchronizer::class)->sync(1998, 1998))->toBe([
        'added' => 1,
        'awardees' => 1,
        'skipped' => 2,
        'noText' => 1,
        'failedLists' => 0,
        'failedDownloads' => 0,
        'zeroAwardees' => 0,
    ]);

    $decree = Decree::query()->sole();

    expect($decree->number)->toBe('1317/98')
        ->and($decree->date->toDateString())->toBe('1998-11-26')
        ->and($decree->url)->toBe($url)
        ->and($decree->is_hero)->toBeTrue()
        ->and($decree->is_amendment)->toBeFalse();

    $this->assertDatabaseHas('awardees', [
        'decree_id' => $decree->getKey(),
        'full_name' => 'Патона Бориса Євгеновича',
        'rank' => 'президента Національної академії наук України, академіка НАН України',
        'is_posthumous' => false,
    ]);

    Storage::disk('local')->assertExists('decrees/1998/1317_98.html');
    Http::assertSentCount(1);
    Queue::assertPushed(InflectAwardeeNamesJob::class);
});

it('stores the Rada decree with no awardees when the parser returns none', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Sleep::fake();
    Http::preventStrayRequests();

    $url = 'https://zakon.rada.gov.ua/laws/show/499/2025';
    Http::fake([$url => Http::response(decreeFixture('rada_499_2025.html'), 200)]);

    $this->mock(RadaAwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->once()
        ->andReturn([[
            'number' => '499/2025',
            'url' => $url,
            'date' => '2025-07-19',
            'title' => 'Про присвоєння О. Яровому звання Герой України',
            'type' => 'Указ Президента України',
            'has_text' => true,
        ]]);

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->with($url)
        ->andReturn([]);

    expect(app(RadaAwardDecreeSynchronizer::class)->sync(2025, 2025))->toBe([
        'added' => 1,
        'awardees' => 0,
        'skipped' => 0,
        'noText' => 0,
        'failedLists' => 0,
        'failedDownloads' => 0,
        'zeroAwardees' => 1,
    ]);

    expect(Decree::query()->sole()->number)->toBe('499/2025');
    Storage::disk('local')->assertExists('decrees/2025/499_2025.html');
    Queue::assertNotPushed(InflectAwardeeNamesJob::class);
});

it('keeps the Rada decree when its awardees cannot be parsed', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Sleep::fake();
    Http::preventStrayRequests();

    $url = 'https://zakon.rada.gov.ua/laws/show/499/2025';
    Http::fake([$url => Http::response(decreeFixture('rada_499_2025.html'), 200)]);

    $this->mock(RadaAwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->once()
        ->andReturn([[
            'number' => '499/2025',
            'url' => $url,
            'date' => '2025-07-19',
            'title' => 'Про присвоєння О. Яровому звання Герой України',
            'type' => 'Указ Президента України',
            'has_text' => true,
        ]]);

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->andThrow(new DecreeParseException('Unable to parse decree awardees'));

    expect(app(RadaAwardDecreeSynchronizer::class)->sync(2025, 2025)['zeroAwardees'])->toBe(1);

    expect(Decree::query()->sole()->number)->toBe('499/2025');
    Storage::disk('local')->assertExists('decrees/2025/499_2025.html');
});

it('fails when no classification list can be read', function () {
    $this->mock(RadaAwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->once()
        ->andThrow(new DecreeParseException('The site protection answered instead of the decree list'));

    expect(fn () => app(RadaAwardDecreeSynchronizer::class)->sync(1998, 1998))
        ->toThrow(DecreeParseException::class, __('None of the decree searches could be read.'));

    expect(Decree::query()->count())->toBe(0);
});

it('records the failed download without storing the decree', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Sleep::fake();
    Http::preventStrayRequests();

    $url = 'https://zakon.rada.gov.ua/laws/show/499/2025';
    Http::fake([$url => Http::response('Service Unavailable', 503)]);

    $this->mock(RadaAwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->once()
        ->andReturn([[
            'number' => '499/2025',
            'url' => $url,
            'date' => '2025-07-19',
            'title' => 'Про присвоєння О. Яровому звання Герой України',
            'type' => 'Указ Президента України',
            'has_text' => true,
        ]]);

    expect(app(RadaAwardDecreeSynchronizer::class)->sync(2025, 2025))->toBe([
        'added' => 0,
        'awardees' => 0,
        'skipped' => 0,
        'noText' => 0,
        'failedLists' => 0,
        'failedDownloads' => 1,
        'zeroAwardees' => 0,
    ]);

    expect(Decree::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing('decrees/2025/499_2025.html');
});

it('imports ordinary Rada award decrees without a Hero only filter', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);
    Storage::fake('local');
    Sleep::fake();
    Http::preventStrayRequests();

    $heroUrl = 'https://zakon.rada.gov.ua/laws/show/1317/98';
    $ordinaryUrl = 'https://zakon.rada.gov.ua/laws/show/1421/98';
    Http::fake([
        $heroUrl => Http::response(decreeFixture('rada_1317_98.html'), 200),
        $ordinaryUrl => Http::response(decreeFixture('rada_1421_98.html'), 200),
    ]);

    $this->mock(RadaAwardDecreeListParser::class)
        ->shouldReceive('getDecrees')
        ->once()
        ->andReturn([
            [
                'number' => '1317/98',
                'url' => $heroUrl,
                'date' => '1998-11-26',
                'title' => 'Про нагородження відзнакою Президента України "Герой України"',
                'type' => 'Указ Президента України',
                'has_text' => true,
            ],
            [
                'number' => '1421/98',
                'url' => $ordinaryUrl,
                'date' => '1998-12-31',
                'title' => 'Про відзначення нагородами України',
                'type' => 'Указ Президента України',
                'has_text' => true,
            ],
        ]);

    expect(app(RadaAwardDecreeSynchronizer::class)->sync(1998, 1998))->toBe([
        'added' => 2,
        'awardees' => 18,
        'skipped' => 0,
        'noText' => 0,
        'failedLists' => 0,
        'failedDownloads' => 0,
        'zeroAwardees' => 0,
    ]);

    expect(Decree::query()->whereIn('number', ['1317/98', '1421/98'])->count())->toBe(2);
    expect(Decree::query()->where('number', '1317/98')->value('is_hero'))->toBeTrue()
        ->and(Decree::query()->where('number', '1421/98')->value('is_hero'))->toBeFalse();
    Http::assertSentCount(2);
});

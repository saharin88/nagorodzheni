<?php

use App\Contracts\DecreeAwardeeParser;
use App\Enums\AwardType;
use App\Exceptions\DecreeParseException;
use App\Jobs\InflectAwardeeNamesJob;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use App\Services\DecreeAwardeeImporter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/**
 * The parser hands the award names over in the canonical form the registry stores.
 *
 * @return list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>
 */
function parsedAwardees(): array
{
    return [
        [
            'full_name' => 'СИДОРА Юрія Васильовича',
            'rank' => 'капітана',
            'award' => 'орден Богдана Хмельницького ІІ ступеня',
            'is_posthumous' => true,
        ],
        [
            'full_name' => 'ВОВЧЕНКА Олександра Євгеновича',
            'rank' => 'молодшого лейтенанта',
            'award' => 'відзнака Президента України «Хрест бойових заслуг»',
            'is_posthumous' => false,
        ],
    ];
}

it('imports the awardees of the decree with their awards', function () {
    $decree = Decree::factory()->create(['url' => 'https://www.president.gov.ua/documents/8752026-61465']);
    Queue::fake([InflectAwardeeNamesJob::class]);

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->with($decree->url)
        ->andReturn(parsedAwardees());

    expect(app(DecreeAwardeeImporter::class)->import($decree))->toBe(2);

    $posthumousAward = Award::query()->where('name', 'орден Богдана Хмельницького ІІ ступеня')->firstOrFail();
    $award = Award::query()->where('name', 'відзнака Президента України «Хрест бойових заслуг»')->firstOrFail();

    $this->assertDatabaseHas('awardees', [
        'decree_id' => $decree->getKey(),
        'award_id' => $posthumousAward->getKey(),
        'full_name' => 'СИДОРА Юрія Васильовича',
        'rank' => 'капітана',
        'is_posthumous' => true,
    ]);
    $this->assertDatabaseHas('awardees', [
        'decree_id' => $decree->getKey(),
        'award_id' => $award->getKey(),
        'full_name' => 'ВОВЧЕНКА Олександра Євгеновича',
        'rank' => 'молодшого лейтенанта',
        'is_posthumous' => false,
    ]);
    $this->assertDatabaseCount('awardees', 2);
    $this->assertDatabaseCount('awards', 2);

    // The awards are created by the import without a slug; the model has to fill it in.
    expect($award->slug)->not->toBeEmpty()
        ->and($posthumousAward->slug)->not->toBeEmpty()
        ->and($award->slug)->not->toBe($posthumousAward->slug)
        ->and($posthumousAward->type)->toBe(AwardType::Order)
        ->and($award->type)->toBe(AwardType::PresidentialDistinction);
});

it('keeps the decree awardees when the import runs twice', function () {
    $decree = Decree::factory()->create();
    Queue::fake([InflectAwardeeNamesJob::class]);

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->twice()
        ->andReturn(parsedAwardees());

    $importer = app(DecreeAwardeeImporter::class);

    expect($importer->import($decree))->toBe(2)
        ->and($importer->import($decree))->toBe(2);

    $this->assertDatabaseCount('awardees', 2);
    $this->assertDatabaseCount('awards', 2);
    Queue::assertPushed(InflectAwardeeNamesJob::class, 2);
});

it('imports nothing when the decree mentions no awardees', function () {
    $decree = Decree::factory()->create();
    Queue::fake([InflectAwardeeNamesJob::class]);

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->with($decree->url)
        ->andReturn([]);

    expect(app(DecreeAwardeeImporter::class)->import($decree))->toBe(0);

    $this->assertDatabaseCount('awardees', 0);
    $this->assertDatabaseCount('awards', 0);
    Queue::assertNotPushed(InflectAwardeeNamesJob::class);
});

it('reuses the award that another decree already introduced', function () {
    $firstDecree = Decree::factory()->create();
    $secondDecree = Decree::factory()->create();
    Queue::fake([InflectAwardeeNamesJob::class]);

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->twice()
        ->andReturn(parsedAwardees());

    $importer = app(DecreeAwardeeImporter::class);

    $importer->import($firstDecree);
    $importer->import($secondDecree);

    $sharedAward = Award::query()->where('name', 'орден Богдана Хмельницького ІІ ступеня')->firstOrFail();

    expect(Award::query()->count())->toBe(2)
        ->and($sharedAward->awardees()->count())->toBe(2);

    $this->assertDatabaseCount('awardees', 4);
    Queue::assertPushed(InflectAwardeeNamesJob::class, 2);
});

it('stores nothing when one of the awardees cannot be imported', function () {
    $decree = Decree::factory()->create();

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->andReturn(parsedAwardees());

    $storedAwardees = 0;

    Event::listen('eloquent.creating: '.Awardee::class, function () use (&$storedAwardees): void {
        if (++$storedAwardees === 2) {
            throw new RuntimeException('The awardee could not be stored.');
        }
    });

    expect(fn () => app(DecreeAwardeeImporter::class)->import($decree))
        ->toThrow(RuntimeException::class, 'The awardee could not be stored.');

    $this->assertDatabaseCount('awardees', 0);
    $this->assertDatabaseCount('awards', 0);
});

it('lets a parser failure bubble up so the caller can report it', function () {
    $decree = Decree::factory()->create();

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->andThrow(new DecreeParseException('Unable to parse decree awardees'));

    expect(fn () => app(DecreeAwardeeImporter::class)->import($decree))
        ->toThrow(DecreeParseException::class, 'Unable to parse decree awardees');

    $this->assertDatabaseCount('awardees', 0);
});

it('normalizes the award name the parser hands over', function () {
    $decree = Decree::factory()->create();
    Queue::fake([InflectAwardeeNamesJob::class]);
    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->andReturn([[
            'full_name' => 'БЕКМАНА Марка',
            'rank' => 'Спеціального старшого радника',
            'award' => 'відзнакою Президента України “Золоте cepцe”',
            'is_posthumous' => false,
        ]]);
    app(DecreeAwardeeImporter::class)->import($decree);
    $award = Award::query()->sole();
    expect($award->name)->toBe('відзнака Президента України «Золоте серце»')
        ->and($award->type)->toBe(AwardType::PresidentialDistinction);
});

it('stores the straight apostrophe in the name and the rank', function () {
    $decree = Decree::factory()->create();
    Queue::fake([InflectAwardeeNamesJob::class]);

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->andReturn([[
            'full_name' => "ЛУК\u{2019}ЯНЕНКА Олександра \u{02BC}Володимировича",
            'rank' => "директора ТОВ \u{2018}Слов\u{0060}янські \u{00B4}двори\u{FF07}»",
            'award' => 'орден «За заслуги» ІІІ ступеня',
            'is_posthumous' => false,
        ]]);

    app(DecreeAwardeeImporter::class)->import($decree);

    $this->assertDatabaseHas('awardees', [
        'decree_id' => $decree->getKey(),
        'full_name' => "ЛУК'ЯНЕНКА Олександра 'Володимировича",
        'rank' => "директора ТОВ 'Слов'янські 'двори'»",
    ]);
});

it('keeps a straight apostrophe in the name and the rank as it is', function () {
    $decree = Decree::factory()->create();
    Queue::fake([InflectAwardeeNamesJob::class]);

    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->andReturn([[
            'full_name' => "ЛУК'ЯНЕНКА Олександра Володимировича",
            'rank' => "директора ТОВ «Слов'янський двір»",
            'award' => 'орден «За заслуги» ІІІ ступеня',
            'is_posthumous' => false,
        ]]);

    app(DecreeAwardeeImporter::class)->import($decree);

    $this->assertDatabaseHas('awardees', [
        'decree_id' => $decree->getKey(),
        'full_name' => "ЛУК'ЯНЕНКА Олександра Володимировича",
        'rank' => "директора ТОВ «Слов'янський двір»",
    ]);
});

it('reuses an award stored in another spelling instead of creating a duplicate', function () {
    $decree = Decree::factory()->create();
    Queue::fake([InflectAwardeeNamesJob::class]);
    $storedAward = Award::factory()->create([
        'name' => 'орденом «За мужність» ІІІ ступеня',
        'type' => AwardType::Order,
    ]);
    $this->mock(DecreeAwardeeParser::class)
        ->shouldReceive('getAwardees')
        ->once()
        ->andReturn([[
            'full_name' => 'АНІНА Руслана Юрійовича',
            'rank' => 'учасника бойових дій',
            'award' => 'орден «За мужність» ІІІ ступеня',
            'is_posthumous' => false,
        ]]);
    app(DecreeAwardeeImporter::class)->import($decree);
    expect(Award::query()->count())->toBe(1)
        ->and(Award::query()->sole()->is($storedAward))->toBeTrue()
        ->and($storedAward->awardees()->count())->toBe(1);
});

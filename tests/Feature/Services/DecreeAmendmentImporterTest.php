<?php

use App\Contracts\DecreeAmendmentParser;
use App\Models\Decree;
use App\Models\DecreeAmendment;
use App\Services\DecreeAmendmentImporter;

/**
 * The targets of the amending decree, with the target missing from the registry.
 *
 * @return list<array{number: string, date: string, positions_count: int}>
 */
function amendedDecreeTargets(): array
{
    return [
        ['number' => '79/2022', 'date' => '2022-02-28', 'positions_count' => 2],
        ['number' => '651/2014', 'date' => '2014-08-14', 'positions_count' => 1],
    ];
}

it('links the amended decrees and resolves the targets the registry has', function () {
    $amending = Decree::factory()->create(['number' => '288/2026', 'is_amendment' => true]);
    $stored = Decree::factory()->create(['number' => '79/2022', 'date' => '2022-02-28']);

    $this->mock(DecreeAmendmentParser::class)
        ->shouldReceive('getAmendedDecrees')
        ->once()
        ->with($amending->url)
        ->andReturn(amendedDecreeTargets());

    expect(app(DecreeAmendmentImporter::class)->import($amending))->toBe(2);

    $resolvedLink = $amending->amendmentLinks()->where('amended_number', '79/2022')->sole();
    $missingLink = $amending->amendmentLinks()->where('amended_number', '651/2014')->sole();

    expect($resolvedLink->amended_decree_id)->toBe($stored->getKey())
        ->and($resolvedLink->positions_count)->toBe(2)
        ->and($resolvedLink->amended_date->toDateString())->toBe('2022-02-28')
        ->and($missingLink->amended_decree_id)->toBeNull()
        ->and($missingLink->amended_date->toDateString())->toBe('2014-08-14');

    $this->assertDatabaseCount('decree_amendments', 2);
});

it('keeps the applied mark when the links are imported twice', function () {
    $amending = Decree::factory()->create(['is_amendment' => true]);

    $this->mock(DecreeAmendmentParser::class)
        ->shouldReceive('getAmendedDecrees')
        ->twice()
        ->andReturn(amendedDecreeTargets());

    $importer = app(DecreeAmendmentImporter::class);

    expect($importer->import($amending))->toBe(2);

    $amending->amendmentLinks()->update(['applied_at' => now()]);

    expect($importer->import($amending))->toBe(2)
        ->and($amending->amendmentLinks()->count())->toBe(2)
        ->and($amending->amendmentLinks()->whereNull('applied_at')->count())->toBe(0);
});

it('attaches the decree to the link it was missing when the decree is stored', function () {
    $amending = Decree::factory()->create(['is_amendment' => true]);

    $link = DecreeAmendment::factory()
        ->for($amending, 'amendingDecree')
        ->create([
            'amended_decree_id' => null,
            'amended_number' => '123/2015',
            'amended_date' => '2015-03-01',
            'applied_at' => now(),
        ]);

    $target = Decree::factory()->create(['number' => '123/2015']);

    expect($link->fresh()?->amended_decree_id)->toBe($target->getKey())
        ->and($link->fresh()?->applied_at)->not->toBeNull();
});

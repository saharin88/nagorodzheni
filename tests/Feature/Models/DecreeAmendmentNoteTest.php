<?php

use App\Models\Decree;
use App\Models\DecreeAmendment;

it('builds the note of the amended decree from the applied amendments', function () {
    $amended = Decree::factory()->create(['number' => '79/2022']);
    $firstAmending = Decree::factory()->create([
        'number' => '288/2026',
        'date' => '2026-03-30',
        'is_amendment' => true,
    ]);
    $secondAmending = Decree::factory()->create([
        'number' => '300/2026',
        'date' => '2026-04-10',
        'is_amendment' => true,
    ]);

    DecreeAmendment::factory()
        ->for($firstAmending, 'amendingDecree')
        ->applied()
        ->create([
            'amended_decree_id' => $amended->getKey(),
            'amended_number' => '79/2022',
            'amended_date' => '2022-02-28',
        ]);

    // The second amendment is stored but has not reached the registry yet, so the note
    // must not claim it.
    DecreeAmendment::factory()
        ->for($secondAmending, 'amendingDecree')
        ->create([
            'amended_decree_id' => $amended->getKey(),
            'amended_number' => '79/2022',
            'amended_date' => '2022-02-28',
        ]);

    expect($amended->fresh()?->amendment_note)
        ->toBe('Із змінами, внесеними згідно з Указом Президента України від 30.03.2026 № 288/2026');
});

it('keeps the notes of several amendments in the order they were published', function () {
    $amended = Decree::factory()->create(['number' => '79/2022']);

    foreach ([
        ['number' => '300/2026', 'date' => '2026-04-10'],
        ['number' => '288/2026', 'date' => '2026-03-30'],
    ] as $amendingData) {
        $amending = Decree::factory()->create($amendingData + ['is_amendment' => true]);

        DecreeAmendment::factory()
            ->for($amending, 'amendingDecree')
            ->applied()
            ->create([
                'amended_decree_id' => $amended->getKey(),
                'amended_number' => '79/2022',
                'amended_date' => '2022-02-28',
            ]);
    }

    expect($amended->fresh()?->amendment_note)->toBe(implode("\n", [
        'Із змінами, внесеними згідно з Указом Президента України від 30.03.2026 № 288/2026',
        'Із змінами, внесеними згідно з Указом Президента України від 10.04.2026 № 300/2026',
    ]));
});

it('returns no note when no amendment has reached the registry', function () {
    $amended = Decree::factory()->create(['number' => '79/2022']);
    $amending = Decree::factory()->create(['is_amendment' => true]);

    DecreeAmendment::factory()
        ->for($amending, 'amendingDecree')
        ->create([
            'amended_decree_id' => $amended->getKey(),
            'amended_number' => '79/2022',
            'amended_date' => '2022-02-28',
        ]);

    expect($amended->fresh()?->amendment_note)->toBeNull();
});

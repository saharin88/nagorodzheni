<?php

use App\Models\Award;
use Illuminate\Support\Facades\Storage;

it('tells whether an award has a legislation document or a link', function () {
    expect(Award::factory()->make()->hasLegislation())->toBeFalse()
        ->and(Award::factory()->make(['legislation_path' => 'awards/legislation/statute.pdf'])->hasLegislation())->toBeTrue()
        ->and(Award::factory()->make(['legislation_url' => 'https://zakon.rada.gov.ua/laws/show/1155-96'])->hasLegislation())->toBeTrue()
        ->and(Award::factory()->make([
            'legislation_path' => 'awards/legislation/statute.pdf',
            'legislation_url' => 'https://zakon.rada.gov.ua/laws/show/1155-96',
        ])->hasLegislation())->toBeTrue();
});

it('generates the public url of the stored legislation document', function () {
    $award = Award::factory()->make(['legislation_path' => 'awards/legislation/statute.pdf']);

    expect($award->legislationPdfUrl())
        ->toBe(Storage::disk('public')->url('awards/legislation/statute.pdf'))
        ->and(Award::factory()->make()->legislationPdfUrl())->toBeNull();
});

it('removes the replaced legislation document when the award is updated', function () {
    Storage::fake('public');

    Storage::disk('public')->put('awards/legislation/old.pdf', 'old document');
    Storage::disk('public')->put('awards/legislation/new.pdf', 'new document');

    $award = Award::factory()->create(['legislation_path' => 'awards/legislation/old.pdf']);

    $award->update(['legislation_path' => 'awards/legislation/new.pdf']);

    Storage::disk('public')->assertMissing('awards/legislation/old.pdf');
    Storage::disk('public')->assertExists('awards/legislation/new.pdf');
});

it('removes the legislation document that is cleared from the award', function () {
    Storage::fake('public');

    Storage::disk('public')->put('awards/legislation/statute.pdf', 'document');

    $award = Award::factory()->create(['legislation_path' => 'awards/legislation/statute.pdf']);

    $award->update(['legislation_path' => null]);

    Storage::disk('public')->assertMissing('awards/legislation/statute.pdf');
});

it('keeps the legislation document when other award fields change', function () {
    Storage::fake('public');

    Storage::disk('public')->put('awards/legislation/statute.pdf', 'document');

    $award = Award::factory()->create([
        'legislation_path' => 'awards/legislation/statute.pdf',
        'legislation_url' => 'https://zakon.rada.gov.ua/laws/show/1155-96',
    ]);

    $award->update(['description' => 'Оновлений опис нагороди']);

    Storage::disk('public')->assertExists('awards/legislation/statute.pdf');
});

it('removes the legislation document when the award is deleted', function () {
    Storage::fake('public');

    Storage::disk('public')->put('awards/legislation/statute.pdf', 'document');

    $award = Award::factory()->create(['legislation_path' => 'awards/legislation/statute.pdf']);

    $award->delete();

    Storage::disk('public')->assertMissing('awards/legislation/statute.pdf');
});

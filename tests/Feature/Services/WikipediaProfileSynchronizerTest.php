<?php

use App\Models\Awardee;
use App\Services\WikipediaProfileSynchronizer;
use Illuminate\Support\Facades\Http;

it('keeps the stored lead when wikipedia has no stable revision yet', function () {
    $awardee = Awardee::factory()->create([
        'full_name' => 'Стус Василь Семенович',
        'full_name_nominative' => 'Стус Василь Семенович',
    ]);

    $profile = $awardee->wikipediaProfile()->create([
        'wiki_page_id' => 3686,
        'wiki_title' => 'Стус Василь Семенович',
        'stable_rev_id' => 123456,
        'extract' => 'Попередній перевірений лід.',
        'thumbnail_url' => 'https://upload.wikimedia.org/file.jpg',
        'page_url' => 'https://uk.wikipedia.org/wiki/%D0%A1%D1%82%D1%83%D1%81_%D0%92%D0%B0%D1%81%D0%B8%D0%BB%D1%8C_%D0%A1%D0%B5%D0%BC%D0%B5%D0%BD%D0%BE%D0%B2%D0%B8%D1%87',
        'synced_at' => now()->subDay(),
    ]);

    Http::fake([
        'https://uk.wikipedia.org/w/api.php*' => Http::response([
            'query' => [
                'pages' => [
                    '3686' => [
                        'pageid' => 3686,
                        'title' => 'Стус Василь Семенович',
                        'canonicalurl' => 'https://uk.wikipedia.org/wiki/%D0%A1%D1%82%D1%83%D1%81_%D0%92%D0%B0%D1%81%D0%B8%D0%BB%D1%8C_%D0%A1%D0%B5%D0%BC%D0%B5%D0%BD%D0%BE%D0%B2%D0%B8%D1%87',
                    ],
                ],
            ],
        ], 200),
    ]);

    $updated = app(WikipediaProfileSynchronizer::class)->syncAwardee($awardee->fresh('wikipediaProfile'));

    expect($updated)->toBeFalse();

    $this->assertDatabaseHas('wikipedia_profiles', [
        'id' => $profile->getKey(),
        'stable_rev_id' => 123456,
        'extract' => 'Попередній перевірений лід.',
    ]);
});

it('updates the stored lead when a new stable revision is available', function () {
    $awardee = Awardee::factory()->create([
        'full_name' => 'Стус Василь Семенович',
        'full_name_nominative' => 'Стус Василь Семенович',
    ]);

    $awardee->wikipediaProfile()->create([
        'wiki_page_id' => 3686,
        'wiki_title' => 'Стус Василь Семенович',
        'stable_rev_id' => 100,
        'extract' => 'Старий текст.',
        'thumbnail_url' => null,
        'page_url' => 'https://uk.wikipedia.org/wiki/%D0%A1%D1%82%D1%83%D1%81_%D0%92%D0%B0%D1%81%D0%B8%D0%BB%D1%8C_%D0%A1%D0%B5%D0%BC%D0%B5%D0%BD%D0%BE%D0%B2%D0%B8%D1%87',
        'synced_at' => now()->subDays(3),
    ]);

    Http::fake([
        'https://uk.wikipedia.org/w/api.php*' => Http::sequence()
            ->push([
                'query' => [
                    'pages' => [
                        '3686' => [
                            'pageid' => 3686,
                            'title' => 'Стус Василь Семенович',
                            'canonicalurl' => 'https://uk.wikipedia.org/wiki/%D0%A1%D1%82%D1%83%D1%81_%D0%92%D0%B0%D1%81%D0%B8%D0%BB%D1%8C_%D0%A1%D0%B5%D0%BC%D0%B5%D0%BD%D0%BE%D0%B2%D0%B8%D1%87',
                            'flagged' => [
                                'stable_revid' => 200,
                            ],
                        ],
                    ],
                ],
            ], 200)
            ->push([
                'parse' => [
                    'text' => [
                        '*' => '<div class="mw-parser-output"><table class="infobox"><tr><td><img src="//upload.wikimedia.org/test.jpg" alt="Стус" /></td></tr></table><p>Стус Василь Семенович — український поет, прозаїк, мислитель, перекладач і правозахисник.</p></div>',
                    ],
                ],
            ], 200),
    ]);

    $updated = app(WikipediaProfileSynchronizer::class)->syncAwardee($awardee->fresh('wikipediaProfile'));

    expect($updated)->toBeTrue();

    $this->assertDatabaseHas('wikipedia_profiles', [
        'awardee_id' => $awardee->getKey(),
        'stable_rev_id' => 200,
        'extract' => 'Стус Василь Семенович — український поет, прозаїк, мислитель, перекладач і правозахисник.',
        'thumbnail_url' => 'https://upload.wikimedia.org/test.jpg',
    ]);
});

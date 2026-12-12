<?php

use App\Filament\User\Resources\Awards\AwardResource;
use App\Filament\User\Resources\Decrees\DecreeResource;
use App\Filament\User\Resources\Decrees\Pages\ListDecrees;
use App\Filament\User\Resources\Decrees\Pages\ViewDecree;
use App\Filament\User\Resources\Decrees\RelationManagers\AwardeesRelationManager;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use App\Models\DecreeAmendment;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('user');
});

it('lists the decrees without any mutation actions', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);

    livewire(ListDecrees::class)
        ->assertOk()
        ->loadTable()
        ->assertCanSeeTableRecords([$decree])
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('importAwardees')->table($decree))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($decree))
        ->assertActionDoesNotExist(TestAction::make('delete')->table()->bulk());
});

it('counts the awardees of every decree', function () {
    $decree = Decree::factory()->create();
    Awardee::factory()->count(2)->for($decree, 'decree')->create();
    Awardee::factory()->for($decree, 'decree')->create(['is_posthumous' => true]);

    livewire(ListDecrees::class)
        ->assertTableColumnStateSet('awardees_count', 3, $decree);
});

it('filters the decrees that confer the Hero of Ukraine title', function () {
    $heroDecree = Decree::factory()->create(['is_hero' => true]);
    $awardDecree = Decree::factory()->create(['is_hero' => false]);

    livewire(ListDecrees::class)
        ->loadTable()
        ->filterTable('is_hero', true)
        ->assertCanSeeTableRecords([$heroDecree])
        ->assertCanNotSeeTableRecords([$awardDecree])
        ->filterTable('is_hero', false)
        ->assertCanSeeTableRecords([$awardDecree])
        ->assertCanNotSeeTableRecords([$heroDecree]);
});

it('links a decree in the table to its view page', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);

    expect(DecreeResource::getUrl('view', ['record' => $decree]))
        ->toEndWith('/'.DecreeResource::getSlug().'/875-2026');

    livewire(ListDecrees::class)
        ->loadTable()
        ->assertSee(DecreeResource::getUrl('view', ['record' => $decree]));
});

it('offers the president and the parliament archive links as row actions', function () {
    $decree = Decree::factory()->create([
        'number' => '875/2026',
        'url' => 'https://www.president.gov.ua/documents/8752025-50123',
    ]);

    livewire(ListDecrees::class)
        ->assertTableColumnDoesNotExist('url')
        ->assertTableColumnDoesNotExist('is_rada_available')
        ->assertActionExists(TestAction::make('president')->table($decree))
        ->assertActionHasUrl(TestAction::make('president')->table($decree), 'https://www.president.gov.ua/documents/8752025-50123')
        ->assertActionExists(TestAction::make('rada')->table($decree))
        ->assertActionHasUrl(TestAction::make('rada')->table($decree), 'https://zakon.rada.gov.ua/laws/show/875/2026');
});

it('opens the decree page with its details for the visitors', function () {
    $decree = Decree::factory()->create([
        'number' => '875/2026',
        'date' => '2025-11-14',
        'url' => 'https://www.president.gov.ua/documents/8752025-50123',
    ]);

    $this->get(DecreeResource::getUrl('view', ['record' => $decree]))
        ->assertOk()
        ->assertSee('875/2026')
        ->assertSee('14.11.2025')
        ->assertSee('https://www.president.gov.ua/documents/8752025-50123');
});

it('counts every awardee of the decree on its page', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);
    Awardee::factory()->count(3)->for($decree, 'decree')->create();

    $html = livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        ->assertSee('Всього нагороджено')
        ->html();

    // The counter stands in the details grid of the decree, beside its icon.
    expect($html)->toMatch('/fi-numeric[\s\S]*?<\/svg>\s*3\s*<\/div>/u');
});

it('names the posthumous part of the total awardees on the decree page', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);
    Awardee::factory()->count(3)->for($decree, 'decree')->create();
    Awardee::factory()->count(2)->for($decree, 'decree')->create(['is_posthumous' => true]);

    livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        ->assertSee('5 (2 посмертно)');
});

it('drops the repeated number when every awardee of the decree is posthumous', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);
    Awardee::factory()->count(3)->for($decree, 'decree')->create(['is_posthumous' => true]);

    livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        ->assertSee('3 (посмертно)')
        ->assertDontSee('3 (3 посмертно)');
});

it('does not resolve a decree by its identifier', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);

    $this->get('/'.DecreeResource::getSlug()."/{$decree->getKey()}")->assertNotFound();
});

it('shows the decree details and the awardees relation manager on the view page', function () {
    $decree = Decree::factory()->create([
        'number' => '875/2026',
        'date' => '2025-11-14',
    ]);

    livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        ->assertSee('875/2026')
        ->assertSee('14.11.2025')
        ->assertSeeLivewire(AwardeesRelationManager::class);
});

it('lists only the awardees of the decree without mutation actions', function () {
    $decree = Decree::factory()->create();
    $otherDecree = Decree::factory()->create();

    $awardees = Awardee::factory()->count(2)->for($decree, 'decree')->create();
    $foreignAwardee = Awardee::factory()->for($otherDecree, 'decree')->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords($awardees)
        ->assertCanNotSeeTableRecords([$foreignAwardee])
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($awardees->first()))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($awardees->first()))
        ->assertActionDoesNotExist(TestAction::make('delete')->table()->bulk());
});

it('opens the awardees table on the first page when the cursor is older than the sort order', function () {
    $decree = Decree::factory()->create();
    $awardee = Awardee::factory()->for($decree, 'decree')->create([
        'full_name' => 'Шевченко Тарас Григорович',
    ]);

    // The cursor names the identifier only, as the cursors issued before the table
    // started sorting by the name did, so the sort column it is applied to is missing.
    $staleCursor = rtrim(strtr(base64_encode((string) json_encode([
        'awardees.id' => 1,
        '_pointsToNextItems' => true,
    ])), '+/', '-_'), '=');

    $component = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ]);

    $component
        ->set('paginators.'.$component->instance()->getTablePaginationPageName(), $staleCursor)
        ->loadTable()
        ->assertOk()
        ->assertCanSeeTableRecords([$awardee]);
});

it('filters the awardees of the decree by the award they received', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create(['name' => 'Герой України']);
    $otherAward = Award::factory()->create(['name' => 'Орден Богдана Хмельницького']);

    $awardee = Awardee::factory()->for($decree, 'decree')->for($award, 'award')->create();
    $otherAwardee = Awardee::factory()->for($decree, 'decree')->for($otherAward, 'award')->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])
        ->assertCanSeeTableRecords([$awardee, $otherAwardee])
        ->filterTable('award', [$award->getKey()])
        ->assertCanSeeTableRecords([$awardee])
        ->assertCanNotSeeTableRecords([$otherAwardee]);
});

it('links the award of an awardee to the award page', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();
    $awardee = Awardee::factory()->for($decree, 'decree')->for($award, 'award')->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])
        ->assertOk()
        ->assertSee(AwardResource::getUrl('view', ['record' => $award]))
        ->assertCanSeeTableRecords([$awardee]);
});

it('heads the awardees table in the row of the search field', function () {
    // The title is drawn by the panel through a render hook, and the panel registers its
    // hooks when it boots; a real request boots it in the middleware.
    Filament::bootCurrentPanel();
    $decree = Decree::factory()->create();
    Awardee::factory()->for($decree, 'decree')->create();
    $component = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])
        ->assertOk()
        ->assertSee('Нагороджені')
        ->assertSee('id="awardees"', escape: false);
    $html = $component->html();
    $headingPosition = mb_strpos($html, 'id="awardees"');
    // The table grows no header row of its own, and the title stands at the start of the
    // toolbar row, before the search field at its end.
    expect($component->instance()->getTable()->getHeading())->toBeNull()
        ->and($html)->not->toContain('class="fi-ta-header"')
        ->and($headingPosition)->toBeLessThan(mb_strpos($html, 'fi-ta-search-field'));
});
it('offers only the awards the decree confers in the award filter', function () {
    $decree = Decree::factory()->create();
    $medal = Award::factory()->create(['name' => 'Медаль «За військову службу Україні»', 'sort' => 1]);
    $order = Award::factory()->create(['name' => 'Орден Богдана Хмельницького', 'sort' => 2]);
    $foreignAward = Award::factory()->create(['name' => 'Нагорода іншого указу']);

    Awardee::factory()->for($decree, 'decree')->for($medal, 'award')->create();
    Awardee::factory()->for($decree, 'decree')->for($order, 'award')->create();
    Awardee::factory()->for(Decree::factory(), 'decree')->for($foreignAward, 'award')->create();

    $component = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])->assertOk();

    // The options keep the order of the awards tables and leave out the other decrees.
    expect($component->instance()->getTable()->getFilter('award')?->getOptions())
        ->toBe([
            $medal->getKey() => $medal->name,
            $order->getKey() => $order->name,
        ]);
});

it('hides the award filter of a decree that confers a single award', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    Awardee::factory()->count(2)->for($decree, 'decree')->for($award, 'award')->create();

    $component = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])->assertOk();

    // Two awardees of the same award leave nothing to narrow down.
    expect($component->instance()->getTable()->getFilter('award'))->toBeNull();
});

it('hides the posthumous filter when the decree awards nobody posthumously', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();
    $otherAward = Award::factory()->create();

    Awardee::factory()->for($decree, 'decree')->for($award, 'award')->create();
    Awardee::factory()->for($decree, 'decree')->for($otherAward, 'award')->create();
    Awardee::factory()->for(Decree::factory(), 'decree')->create(['is_posthumous' => true]);

    $component = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])->assertOk();

    expect($component->instance()->getTable()->getFilter('is_posthumous'))->toBeNull();
});

it('offers the posthumous filter when the decree awards someone posthumously', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();
    $otherAward = Award::factory()->create();

    $posthumous = Awardee::factory()->for($decree, 'decree')->for($award, 'award')->create(['is_posthumous' => true]);
    $living = Awardee::factory()->for($decree, 'decree')->for($otherAward, 'award')->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])
        ->assertOk()
        ->filterTable('is_posthumous', '1')
        ->assertCanSeeTableRecords([$posthumous])
        ->assertCanNotSeeTableRecords([$living]);
});

it('returns not found for non-canonical decree url segments', function (string $segment) {
    Decree::factory()->create(['number' => '875/2026']);

    $this->get('/'.DecreeResource::getSlug()."/{$segment}")->assertNotFound();
})->with([
    'raw slash' => '875/2026',
    'leading zero' => '0875-2026',
    'two-digit year' => '875-26',
    'non-numeric ordinal' => 'abc-2026',
    'extra suffix' => '875-2026-extra',
]);

it('resolves decrees with single-digit and four-digit ordinal numbers', function (string $number, string $slug) {
    Decree::factory()->create(['number' => $number]);

    $this->get('/'.DecreeResource::getSlug()."/{$slug}")
        ->assertOk()
        ->assertSee($number);
})->with([
    'single-digit ordinal' => ['1/2026', '1-2026'],
    'four-digit ordinal' => ['1000/2026', '1000-2026'],
]);

it('does not transform the value when resolving route binding by an explicit non-default field', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);

    expect((new Decree)->resolveRouteBinding($decree->getKey(), 'id')?->is($decree))->toBeTrue()
        ->and((new Decree)->resolveRouteBinding('875-2026', 'id'))->toBeNull();
});

it('shows the amendment that reached the registry on the decree page', function () {
    $decree = Decree::factory()->create(['number' => '79/2022', 'date' => '2022-02-28']);
    $amending = Decree::factory()->create(['number' => '288/2026', 'date' => '2026-03-30', 'is_amendment' => true]);

    DecreeAmendment::factory()
        ->for($amending, 'amendingDecree')
        ->applied()
        ->create([
            'amended_decree_id' => $decree->getKey(),
            'amended_number' => '79/2022',
            'amended_date' => '2022-02-28',
        ]);

    livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        ->assertSee('Із змінами, внесеними згідно з Указом Президента України від 30.03.2026 № 288/2026');
});

it('does not claim an amendment that has not reached the registry yet', function () {
    $decree = Decree::factory()->create(['number' => '79/2022', 'date' => '2022-02-28']);
    $amending = Decree::factory()->create(['number' => '288/2026', 'is_amendment' => true]);

    DecreeAmendment::factory()
        ->for($amending, 'amendingDecree')
        ->create([
            'amended_decree_id' => $decree->getKey(),
            'amended_number' => '79/2022',
            'amended_date' => '2022-02-28',
        ]);

    livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        ->assertDontSee('Із змінами, внесеними згідно з Указом');
});

it('keeps the amendment decree free of any public marker', function () {
    $amending = Decree::factory()->create(['number' => '288/2026', 'is_amendment' => true]);
    $target = Decree::factory()->create(['number' => '79/2022', 'date' => '2022-02-28']);

    DecreeAmendment::factory()
        ->for($amending, 'amendingDecree')
        ->create([
            'amended_decree_id' => $target->getKey(),
            'amended_number' => '79/2022',
            'amended_date' => '2022-02-28',
            'positions_count' => 5,
        ]);

    livewire(ListDecrees::class)
        ->loadTable()
        ->assertTableColumnDoesNotExist('is_amendment');

    livewire(ViewDecree::class, ['record' => $amending->getRouteKey()])
        ->assertOk()
        ->assertDontSee('Цим указом внесено зміни')
        ->assertDontSee('Позицій: 5');
});

it('keeps an amending decree out of the public decree list', function () {
    $awarding = Decree::factory()->create(['number' => '875/2026']);
    $amending = Decree::factory()->create(['number' => '288/2026', 'is_amendment' => true]);

    livewire(ListDecrees::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$awarding])
        ->assertCanNotSeeTableRecords([$amending]);
});

it('orders the decrees by their date, the newest first', function () {
    $newer = Decree::factory()->create(['number' => '2/2026', 'date' => '2026-05-08']);
    $older = Decree::factory()->create(['number' => '1/2026', 'date' => '2026-05-07']);

    livewire(ListDecrees::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$newer, $older], inOrder: true);
});

it('navigates to the next page of the decree list', function () {
    $decrees = collect(range(1, 12))->map(fn (int $index): Decree => Decree::factory()->create([
        'number' => "{$index}/2026",
        'date' => sprintf('2026-01-%02d', $index),
    ]));

    $component = livewire(ListDecrees::class)
        ->loadTable()
        ->set('tableRecordsPerPage', 5);

    /** @var CursorPaginator $firstPage */
    $firstPage = $component->instance()->getTableRecords();
    $nextCursor = $firstPage->nextCursor()?->encode();

    expect($nextCursor)->toBeString();

    $component
        ->call('setPage', $nextCursor, $component->instance()->getTablePaginationPageName())
        ->assertOk()
        ->assertCanSeeTableRecords([$decrees[6], $decrees[2]])
        ->assertCanNotSeeTableRecords([$decrees[11], $decrees[1]]);
});

it('navigates to the next page when a decree date is stored without the time part', function () {
    $decrees = collect(range(1, 7))->map(fn (int $index): Decree => Decree::factory()->create([
        'number' => "{$index}/2026",
        'date' => sprintf('2026-01-%02d', $index),
    ]));

    // The seeder stores the date without the time part, while Eloquent stores it with one.
    // The fifth decree closes the first page, so its date is the one the cursor compares.
    DB::table('decrees')->where('id', $decrees[2]->getKey())->update(['date' => '2026-01-03']);

    $component = livewire(ListDecrees::class)
        ->loadTable()
        ->set('tableRecordsPerPage', 5);

    /** @var CursorPaginator $firstPage */
    $firstPage = $component->instance()->getTableRecords();
    $nextCursor = $firstPage->nextCursor()?->encode();

    $component
        ->call('setPage', $nextCursor, $component->instance()->getTablePaginationPageName())
        ->assertOk()
        ->assertCanSeeTableRecords([$decrees[1], $decrees[0]])
        ->assertCanNotSeeTableRecords([$decrees[2], $decrees[6]]);
});

it('leaves the years that carry only amending decrees out of the filter', function () {
    $awarding = Decree::factory()->create(['number' => '875/2026', 'date' => '2026-09-04']);
    $amending = Decree::factory()->create(['number' => '288/2026', 'date' => '2026-03-30', 'is_amendment' => true]);

    livewire(ListDecrees::class)
        ->loadTable()
        ->filterTable('decree_year', '2026')
        ->assertCanSeeTableRecords([$awarding])
        ->assertCanNotSeeTableRecords([$amending]);
});

it('summarises the awardees of the decree by award', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);
    $order = Award::factory()->create(['name' => 'Орден «За мужність» ІІІ ступеня']);
    $medal = Award::factory()->create(['name' => 'Медаль «За військову службу Україні»']);

    Awardee::factory()->count(2)->for($decree, 'decree')->for($order, 'award')->create();
    Awardee::factory()->for($decree, 'decree')->for($order, 'award')->create(['is_posthumous' => true]);
    Awardee::factory()->for($decree, 'decree')->for($medal, 'award')->create();

    livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        ->assertSee('Нагороджено')
        ->assertSee('1 посмертно')
        ->assertSee($order->name)
        ->assertSee($medal->name)
        // The award name leads to the award page it names.
        ->assertSee(AwardResource::getUrl('view', ['record' => $order]))
        ->assertSee(AwardResource::getUrl('view', ['record' => $medal]));
});

it('names the posthumous part of an award only when it is a part', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);
    $mixed = Award::factory()->create(['name' => 'Орден «За мужність»', 'sort' => 1]);
    $entirelyPosthumous = Award::factory()->create(['name' => 'Медаль «За врятоване життя»', 'sort' => 2]);
    $living = Award::factory()->create(['name' => 'Медаль «За працю і звитягу»', 'sort' => 3]);
    Awardee::factory()->count(2)->for($decree, 'decree')->for($mixed, 'award')->create();
    Awardee::factory()->for($decree, 'decree')->for($mixed, 'award')->create(['is_posthumous' => true]);
    Awardee::factory()->count(3)->for($decree, 'decree')->for($entirelyPosthumous, 'award')->create(['is_posthumous' => true]);
    Awardee::factory()->for($decree, 'decree')->for($living, 'award')->create();
    livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        // Three awardees of which one is posthumous: the number tells which part it marks.
        ->assertSee('1 посмертно')
        // Every awardee is posthumous: the number would only repeat the counter beside it.
        ->assertSee('посмертно')
        ->assertDontSee('3 посмертно');
});
it('aligns the award name and its counter in the two columns of a narrow table', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);
    $award = Award::factory()->create(['name' => 'Орден Богдана Хмельницького']);
    Awardee::factory()->count(7)->for($decree, 'decree')->for($award, 'award')->create();
    $html = livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        // The name column grows to the longest award name and the counter column starts
        // right after it; the name is aligned to the left edge of its column, and the
        // counter to its right edge.
        ->assertSee('<td class="whitespace-nowrap py-2 ps-3.5 pe-6 align-middle">', escape: false)
        ->assertSee('<td class="whitespace-nowrap py-2 ps-2 text-right align-middle font-medium tabular-nums text-gray-950 dark:text-white pe-3.5">', escape: false)
        ->html();
    // The counter is drawn as a bare localised number, and the table stays as narrow as
    // its content instead of stretching across the entry.
    expect($html)
        ->toMatch('/<td class="whitespace-nowrap py-2 ps-2[^"]*">\s*7\s*<\/td>/u')
        ->toContain('<table class="min-w-max')
        ->not->toContain('<table class="w-full');
});
it('orders the award breakdown like the awards tables', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);
    $second = Award::factory()->create(['name' => 'Друга нагорода', 'sort' => 2]);
    $first = Award::factory()->create(['name' => 'Перша нагорода', 'sort' => 1]);

    Awardee::factory()->for($decree, 'decree')->for($second, 'award')->create();
    Awardee::factory()->for($decree, 'decree')->for($first, 'award')->create();

    livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        ->assertSeeInOrder([$first->name, $second->name]);
});

it('hides the award breakdown of a decree that awards nobody', function () {
    $decree = Decree::factory()->create(['number' => '288/2026', 'is_amendment' => true]);

    livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk()
        ->assertDontSee('Нагороджено')
        ->assertDontSee('Всього нагороджено');
});

<?php

use App\Enums\AwardType;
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

it('offers the stored decree URL as a host-labelled source action', function () {
    $decree = Decree::factory()->create([
        'number' => '875/2026',
        'url' => 'https://www.president.gov.ua/documents/8752025-50123',
    ]);

    livewire(ListDecrees::class)
        ->assertTableColumnDoesNotExist('url')
        ->assertTableColumnDoesNotExist('is_rada_available')
        ->assertActionExists(TestAction::make('source')->table($decree))
        ->assertActionHasLabel(TestAction::make('source')->table($decree), 'www.president.gov.ua')
        ->assertActionHasUrl(TestAction::make('source')->table($decree), 'https://www.president.gov.ua/documents/8752025-50123');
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

it('groups the awardees of a decree by award in the relation manager', function () {
    $decree = Decree::factory()->create();
    $firstAward = Award::factory()->create(['name' => 'орден «За заслуги» III ступеня', 'sort' => 20]);
    $secondAward = Award::factory()->create(['name' => 'медаль «За військову службу»', 'sort' => 10]);

    $firstAwardee = Awardee::factory()->for($decree, 'decree')->for($firstAward, 'award')->create([
        'full_name' => 'Яків Якович',
    ]);
    $secondAwardeeLater = Awardee::factory()->for($decree, 'decree')->for($secondAward, 'award')->create([
        'full_name' => 'Яна Янівна',
    ]);
    $secondAwardeeEarlier = Awardee::factory()->for($decree, 'decree')->for($secondAward, 'award')->create([
        'full_name' => 'Анна Андріївна',
    ]);

    $component = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])->assertOk();

    $group = $component->instance()->getTableGrouping();
    $groupTitle = (string) $group?->getTitle($firstAwardee, (string) $firstAward->getKey());
    $expectedUrl = AwardResource::getUrl('view', ['record' => $firstAward]);

    expect($group?->getColumn())->toBe('award.name')
        ->and($group?->isTitlePrefixedWithLabel())->toBeFalse()
        ->and($groupTitle)->toContain('Орден «За заслуги» III ступеня')
        ->and($groupTitle)->toContain('href="'.e($expectedUrl).'"')
        ->and($groupTitle)->toContain('<span class="text-gray-500 dark:text-gray-400">(1)</span>');

    $component
        ->assertSee('Орден «За заслуги» III ступеня')
        ->assertSeeHtml('href="'.e($expectedUrl).'"')
        ->assertSeeHtml('<span class="text-gray-500 dark:text-gray-400">(1)</span>')
        ->assertSeeHtml('<span class="text-gray-500 dark:text-gray-400">(2)</span>')
        ->assertDontSee('Нагорода:')
        ->assertCanSeeTableRecords([$secondAwardeeEarlier, $secondAwardeeLater, $firstAwardee], inOrder: true);
});

it('continues grouped awardees across cursor pages', function () {
    $decree = Decree::factory()->create();
    $firstAward = Award::factory()->create(['name' => 'Перша нагорода', 'sort' => 1]);
    $secondAward = Award::factory()->create(['name' => 'Друга нагорода', 'sort' => 2]);

    $firstAwardAwardees = collect(range(1, 11))->map(fn (int $index): Awardee => Awardee::factory()
        ->for($decree, 'decree')
        ->for($firstAward, 'award')
        ->create(['full_name' => sprintf('Нагороджений %02d', $index)]));
    $secondAwardAwardee = Awardee::factory()
        ->for($decree, 'decree')
        ->for($secondAward, 'award')
        ->create(['full_name' => 'Нагороджений 12']);

    $component = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])->assertOk();

    $paginator = $component->instance()->getTableRecords();

    expect($paginator)->toBeInstanceOf(CursorPaginator::class);

    $nextCursor = $paginator->nextCursor();

    expect($nextCursor)->not->toBeNull();

    $component
        ->set('paginators.'.$component->instance()->getTablePaginationPageName(), $nextCursor->encode())
        ->loadTable()
        ->assertOk()
        ->assertCanSeeTableRecords([$firstAwardAwardees->last(), $secondAwardAwardee])
        ->assertCanNotSeeTableRecords([$firstAwardAwardees->first()]);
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
    $currentOrder = Award::factory()->create(['name' => 'Орден «За заслуги» III ступеня', 'sort' => 2]);
    $historicalOrder = Award::factory()->create([
        'name' => 'Почесна відзнака Президента України',
        'successor_id' => $currentOrder->getKey(),
    ]);
    $foreignAward = Award::factory()->create(['name' => 'Нагорода іншого указу']);

    Awardee::factory()->for($decree, 'decree')->for($medal, 'award')->create();
    Awardee::factory()->for($decree, 'decree')->for($historicalOrder, 'award')->create();
    Awardee::factory()->for(Decree::factory(), 'decree')->for($foreignAward, 'award')->create();

    $component = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])->assertOk();

    // The options keep the order of the awards tables and leave out the other decrees.
    expect($component->instance()->getTable()->getFilter('award')?->getOptions())
        ->toBe([
            $medal->getKey() => $medal->name,
            $currentOrder->getKey() => $currentOrder->name,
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

it('orders the decrees of the same date by their number', function () {
    // The identifier grows with the creation order and the stored number is a string,
    // so both the fallback order by the identifier and the plain string order would put
    // "997/2026" first.
    $thousandth = Decree::factory()->create(['number' => '1000/2026', 'date' => '2026-05-08']);
    $nineHundredNinetySeventh = Decree::factory()->create(['number' => '997/2026', 'date' => '2026-05-08']);

    livewire(ListDecrees::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$thousandth, $nineHundredNinetySeventh], inOrder: true);
});

it('keeps the decrees that share a date when the cursor crosses their group', function () {
    $sameDay = collect(range(1, 6))->map(fn (int $index): Decree => Decree::factory()->create([
        'number' => "{$index}/2026",
        'date' => '2026-01-02',
    ]));

    $previousDay = collect(range(101, 104))->map(fn (int $index): Decree => Decree::factory()->create([
        'number' => "{$index}/2026",
        'date' => '2026-01-01',
    ]));

    $component = livewire(ListDecrees::class)
        ->loadTable()
        ->set('tableRecordsPerPage', 5);

    /** @var CursorPaginator $firstPage */
    $firstPage = $component->instance()->getTableRecords();

    expect($firstPage->pluck('number')->all())
        ->toBe(['6/2026', '5/2026', '4/2026', '3/2026', '2/2026']);

    $component
        ->call('setPage', $firstPage->nextCursor()?->encode(), $component->instance()->getTablePaginationPageName())
        ->assertOk()
        ->assertCanSeeTableRecords([$sameDay[0], ...$previousDay->reverse()->all()], inOrder: true)
        ->assertCanNotSeeTableRecords([$sameDay[1]]);
});

it('filters the decrees by the type of the state award they confer', function () {
    $orderDecree = Decree::factory()->create();
    $medalDecree = Decree::factory()->create();

    $orderAward = Award::factory()->create(['type' => AwardType::Order]);
    $medalAward = Award::factory()->create(['type' => AwardType::Medal]);

    Awardee::factory()->for($orderDecree, 'decree')->for($orderAward, 'award')->create();
    Awardee::factory()->for($medalDecree, 'decree')->for($medalAward, 'award')->create();

    livewire(ListDecrees::class)
        ->loadTable()
        ->filterTable('award_type', [AwardType::Order->value])
        ->assertCanSeeTableRecords([$orderDecree])
        ->assertCanNotSeeTableRecords([$medalDecree])
        ->filterTable('award_type', [AwardType::Order->value, AwardType::Medal->value])
        ->assertCanSeeTableRecords([$orderDecree, $medalDecree]);
});

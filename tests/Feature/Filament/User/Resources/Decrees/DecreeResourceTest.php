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
        ->toEndWith('/decrees/875-2026');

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

    $this->get('/decrees/875-2026')
        ->assertOk()
        ->assertSee('875/2026')
        ->assertSee('14.11.2025')
        ->assertSee('https://www.president.gov.ua/documents/8752025-50123');
});

it('does not resolve a decree by its identifier', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);

    $this->get("/decrees/{$decree->getKey()}")->assertNotFound();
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

it('returns not found for non-canonical decree url segments', function (string $segment) {
    Decree::factory()->create(['number' => '875/2026']);

    $this->get("/decrees/{$segment}")->assertNotFound();
})->with([
    'raw slash' => '875/2026',
    'leading zero' => '0875-2026',
    'two-digit year' => '875-26',
    'non-numeric ordinal' => 'abc-2026',
    'extra suffix' => '875-2026-extra',
]);

it('resolves decrees with single-digit and four-digit ordinal numbers', function (string $number, string $slug) {
    Decree::factory()->create(['number' => $number]);

    $this->get("/decrees/{$slug}")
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

it('leaves the years that carry only amending decrees out of the filter', function () {
    $awarding = Decree::factory()->create(['number' => '875/2026', 'date' => '2026-09-04']);
    $amending = Decree::factory()->create(['number' => '288/2026', 'date' => '2026-03-30', 'is_amendment' => true]);

    livewire(ListDecrees::class)
        ->loadTable()
        ->filterTable('decree_year', '2026')
        ->assertCanSeeTableRecords([$awarding])
        ->assertCanNotSeeTableRecords([$amending]);
});

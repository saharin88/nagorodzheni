<?php

use App\Enums\AwardType;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Awardees\Pages\ListAwardees;
use App\Filament\User\Resources\Awardees\Pages\ViewAwardee;
use App\Filament\User\Resources\Awardees\RelationManagers\NamesakesRelationManager;
use App\Filament\User\Resources\Awards\AwardResource;
use App\Filament\User\Resources\Decrees\DecreeResource;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use App\Models\Profile;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Pagination\CursorPaginator;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('user');
});

it('lists the awardees without any mutation actions', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Шевченко Тарас Григорович']);

    livewire(ListAwardees::class)
        ->assertOk()
        ->loadTable()
        ->assertCanSeeTableRecords([$awardee])
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($awardee))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($awardee))
        ->assertActionDoesNotExist(TestAction::make('changeAward')->table()->bulk())
        ->assertActionDoesNotExist(TestAction::make('delete')->table()->bulk());
});

it('marks awardees that have a profile with a prefix icon', function () {
    $profile = Profile::factory()->create();
    $withProfile = Awardee::factory()->create(['full_name' => 'Іваненко Іван Іванович']);
    $withoutProfile = Awardee::factory()->create(['full_name' => 'Петренко Петро Петрович']);
    $withProfile->profileLink()->create(['profile_id' => $profile->getKey()]);

    $column = livewire(ListAwardees::class)
        ->instance()
        ->getTable()
        ->getColumn('full_name');

    expect($column
        ->record($withProfile)
        ->getIcon($withProfile->full_name, $withProfile))
        ->toBe(Heroicon::OutlinedUser)
        ->and($column
            ->record($withProfile)
            ->getTooltip($withProfile->full_name, $withProfile))
        ->toBe($profile->title)
        ->and($column
            ->record($withoutProfile)
            ->getIcon($withoutProfile->full_name, $withoutProfile))
        ->toBeNull()
        ->and($column
            ->record($withoutProfile)
            ->getTooltip($withoutProfile->full_name, $withoutProfile))
        ->toBeNull();
});

it('does not mark awardees with an unpublished profile in the public panel', function () {
    $profile = Profile::factory()->create(['is_published' => false]);
    $awardee = Awardee::factory()->create(['full_name' => 'Іваненко Іван Іванович']);
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    $column = livewire(ListAwardees::class)
        ->instance()
        ->getTable()
        ->getColumn('full_name');

    expect($column
        ->record($awardee)
        ->getIcon($awardee->full_name, $awardee))
        ->toBeNull()
        ->and($column
            ->record($awardee)
            ->getTooltip($awardee->full_name, $awardee))
        ->toBeNull();
});

it('filters the awardees by rank', function () {
    $awardee = Awardee::factory()->create(['rank' => 'капітана']);
    $otherAwardee = Awardee::factory()->create(['rank' => 'солдата']);

    livewire(ListAwardees::class)
        ->loadTable()
        ->filterTable('rank', ['капітана'])
        ->assertCanSeeTableRecords([$awardee])
        ->assertCanNotSeeTableRecords([$otherAwardee]);
});

it('orders the award filter options by the award sort position and name', function () {
    $thirdAward = Award::factory()->create(['name' => 'Альфа', 'sort' => 2]);
    $secondAward = Award::factory()->create(['name' => 'Бета', 'sort' => 1]);
    $firstAward = Award::factory()->create(['name' => 'Омега', 'sort' => 1]);

    livewire(ListAwardees::class)
        ->assertTableFilterExists('award', fn (SelectFilter $filter): bool => $filter->getRelationshipQuery()?->pluck('name', 'id')->all() === [
            $secondAward->getKey() => 'Бета',
            $firstAward->getKey() => 'Омега',
            $thirdAward->getKey() => 'Альфа',
        ]);
});

it('filters awardees by award and decree together', function () {
    $decree = Decree::factory()->create();
    $otherDecree = Decree::factory()->create();
    $award = Award::factory()->create();
    $otherAward = Award::factory()->create();

    $matchingAwardee = Awardee::factory()->for($decree, 'decree')->for($award, 'award')->create();
    $sameAwardOtherDecree = Awardee::factory()->for($otherDecree, 'decree')->for($award, 'award')->create();
    $sameDecreeOtherAward = Awardee::factory()->for($decree, 'decree')->for($otherAward, 'award')->create();

    livewire(ListAwardees::class)
        ->loadTable()
        ->filterTable('award', [$award->getKey()])
        ->filterTable('decree', [$decree->getKey()])
        ->assertCanSeeTableRecords([$matchingAwardee])
        ->assertCanNotSeeTableRecords([$sameAwardOtherDecree, $sameDecreeOtherAward]);
});

it('filters awardees of a current award together with its historical predecessors', function () {
    $currentAward = Award::factory()->create(['name' => 'Орден «За заслуги» III ступеня']);
    $historicalAward = Award::factory()->create([
        'name' => 'Почесна відзнака Президента України',
        'successor_id' => $currentAward->getKey(),
    ]);
    $otherAward = Award::factory()->create(['name' => 'Орден княгині Ольги']);

    $currentAwardee = Awardee::factory()->for($currentAward, 'award')->create();
    $historicalAwardee = Awardee::factory()->for($historicalAward, 'award')->create();
    $otherAwardee = Awardee::factory()->for($otherAward, 'award')->create();

    livewire(ListAwardees::class)
        ->loadTable()
        ->filterTable('award', [$currentAward->getKey()])
        ->assertCanSeeTableRecords([$currentAwardee, $historicalAwardee])
        ->assertCanNotSeeTableRecords([$otherAwardee]);
});

it('filters awardees by a historical award without its current successor or siblings', function () {
    $currentAward = Award::factory()->create(['name' => 'Орден «За заслуги» III ступеня']);
    $historicalAward = Award::factory()->create([
        'name' => 'Почесна відзнака Президента України',
        'successor_id' => $currentAward->getKey(),
    ]);
    $siblingAward = Award::factory()->create([
        'name' => 'Ще одна історична відзнака',
        'successor_id' => $currentAward->getKey(),
    ]);

    $currentAwardee = Awardee::factory()->for($currentAward, 'award')->create();
    $historicalAwardee = Awardee::factory()->for($historicalAward, 'award')->create();
    $siblingAwardee = Awardee::factory()->for($siblingAward, 'award')->create();

    livewire(ListAwardees::class)
        ->loadTable()
        ->filterTable('award', [$historicalAward->getKey()])
        ->assertCanSeeTableRecords([$historicalAwardee])
        ->assertCanNotSeeTableRecords([$currentAwardee, $siblingAwardee]);
});

it('filters awardees by the type of the state award', function () {
    $orderAward = Award::factory()->create(['type' => AwardType::Order]);
    $medalAward = Award::factory()->create(['type' => AwardType::Medal]);

    $orderAwardee = Awardee::factory()->for($orderAward, 'award')->create();
    $medalAwardee = Awardee::factory()->for($medalAward, 'award')->create();

    livewire(ListAwardees::class)
        ->loadTable()
        ->filterTable('award_type', [AwardType::Order->value])
        ->assertCanSeeTableRecords([$orderAwardee])
        ->assertCanNotSeeTableRecords([$medalAwardee])
        ->filterTable('award_type', [AwardType::Order->value, AwardType::Medal->value])
        ->assertCanSeeTableRecords([$orderAwardee, $medalAwardee]);
});

it('filters the awardees by the year of the award', function () {
    $firstDecree = Decree::factory()->create(['date' => '2024-05-10']);
    $secondDecree = Decree::factory()->create(['date' => '2025-11-14']);
    $thirdDecree = Decree::factory()->create(['date' => '2023-01-01']);

    $firstAwardee = Awardee::factory()->for($firstDecree, 'decree')->create();
    $secondAwardee = Awardee::factory()->for($secondDecree, 'decree')->create();
    $thirdAwardee = Awardee::factory()->for($thirdDecree, 'decree')->create();

    livewire(ListAwardees::class)
        ->loadTable()
        ->filterTable('decree_year', ['2025', '2024'])
        ->assertCanSeeTableRecords([$firstAwardee, $secondAwardee])
        ->assertCanNotSeeTableRecords([$thirdAwardee]);
});

it('offers the years of the decrees with awardees as the year filter options', function () {
    $decree = Decree::factory()->create(['date' => '2024-05-10']);
    $rewardingDecree = Decree::factory()->create(['date' => '2025-11-14']);
    // A decree without awardees must not offer a year that leads to an empty list.
    Decree::factory()->create(['date' => '2023-01-01']);

    Awardee::factory()->for($decree, 'decree')->create();
    Awardee::factory()->for($rewardingDecree, 'decree')->create();

    livewire(ListAwardees::class)
        ->loadTable()
        ->assertTableFilterExists('decree_year', fn (SelectFilter $filter): bool => $filter->getOptions() === [
            '2025' => '2025',
            '2024' => '2024',
        ]);
});

it('opens the table on the first page when the cursor is older than the sort order', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Шевченко Тарас Григорович']);

    // The cursor names the identifier only, as the cursors issued before the table
    // started sorting by the name did, so the sort column it is applied to is missing.
    $staleCursor = rtrim(strtr(base64_encode((string) json_encode([
        'awardees.id' => 1,
        '_pointsToNextItems' => true,
    ])), '+/', '-_'), '=');

    livewire(ListAwardees::class)
        ->set('paginators.page', $staleCursor)
        ->loadTable()
        ->assertOk()
        ->assertCanSeeTableRecords([$awardee]);
});

it('offers no sort that the cursor pagination cannot resume', function () {
    $table = livewire(ListAwardees::class)->instance()->getTable();

    // The nominative form is nullable, so a cursor cannot resume a sort on it.
    // The decree date is sorted through the select aliases the query adds for it,
    // which the cursor maps back to the expressions they stand for.
    expect($table->getColumn('full_name')->isSortable())->toBeTrue()
        ->and($table->getColumn('rank')->isSortable())->toBeTrue()
        ->and($table->getColumn('full_name_nominative')->isSortable())->toBeFalse()
        ->and($table->getColumn('decree.date')->isSortable())->toBeTrue();
});

it('sorts the awardees by the decree date with the number in the same direction', function () {
    $olderDecree = Decree::factory()->create(['number' => '500/2026', 'date' => '2026-09-01']);
    $lowerNumberDecree = Decree::factory()->create(['number' => '997/2026', 'date' => '2026-10-01']);
    $higherNumberDecree = Decree::factory()->create(['number' => '1000/2026', 'date' => '2026-10-01']);

    $olderAwardee = Awardee::factory()->for($olderDecree, 'decree')->create();
    $lowerNumberAwardee = Awardee::factory()->for($lowerNumberDecree, 'decree')->create();
    $higherNumberAwardee = Awardee::factory()->for($higherNumberDecree, 'decree')->create();

    livewire(ListAwardees::class)
        ->loadTable()
        ->sortTable('decree.date', 'desc')
        ->assertCanSeeTableRecords([$higherNumberAwardee, $lowerNumberAwardee, $olderAwardee], inOrder: true)
        ->sortTable('decree.date', 'asc')
        ->assertCanSeeTableRecords([$olderAwardee, $lowerNumberAwardee, $higherNumberAwardee], inOrder: true);
});

it('keeps the awardees of the same decree when the cursor crosses their group', function () {
    $newerDecree = Decree::factory()->create(['number' => '1000/2026', 'date' => '2026-01-02']);
    $olderDecree = Decree::factory()->create(['number' => '997/2026', 'date' => '2026-01-01']);

    $sameDecree = collect(range(1, 6))->map(fn (): Awardee => Awardee::factory()->for($newerDecree, 'decree')->create());
    $olderAwardees = collect(range(1, 4))->map(fn (): Awardee => Awardee::factory()->for($olderDecree, 'decree')->create());

    $component = livewire(ListAwardees::class)
        ->loadTable()
        ->sortTable('decree.date', 'desc')
        ->set('tableRecordsPerPage', 5);

    /** @var CursorPaginator $firstPage */
    $firstPage = $component->instance()->getTableRecords();

    expect($firstPage->pluck('id')->all())
        ->toBe($sameDecree->pluck('id')->reverse()->take(5)->values()->all());

    $component
        ->call('setPage', $firstPage->nextCursor()?->encode(), $component->instance()->getTablePaginationPageName())
        ->assertOk()
        ->assertCanSeeTableRecords([$sameDecree[0], ...$olderAwardees->reverse()->all()], inOrder: true)
        ->assertCanNotSeeTableRecords([$sameDecree[1]]);
});

it('opens the awardee page with the award and the decree that conferred it', function () {
    $decree = Decree::factory()->create(['number' => '875/2026', 'date' => '2025-11-14']);
    $award = Award::factory()->create(['name' => 'орденом «За мужність» ІІІ ступеня']);
    $awardee = Awardee::factory()->for($decree, 'decree')->for($award, 'award')->create([
        'full_name' => 'Шевченка Тараса Григоровича',
        'full_name_nominative' => 'Шевченко Тарас Григорович',
        'rank' => 'солдата',
    ]);

    $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))
        ->assertOk()
        ->assertSee('солдата')
        // The card shows the name as the decree writes it: the nominative form is
        // generated by the inflection job and may be missing. The page title keeps
        // the nominative form, with the decree wording as its fallback.
        ->assertSee('Шевченка Тараса Григоровича')
        ->assertSee('Шевченко Тарас Григорович')
        ->assertSee('Витяг з указу')
        ->assertSee('орденом «За мужність» ІІІ ступеня')
        ->assertSee('875/2026')
        ->assertSee('14.11.2025');

    livewire(ViewAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertOk()
        ->assertSee(AwardResource::getUrl('view', ['record' => $award]))
        ->assertSee(DecreeResource::getUrl('view', ['record' => $decree]));
});

it('shows the historical award with its current successor in brackets', function () {
    $decree = Decree::factory()->create();
    $currentAward = Award::factory()->create(['name' => 'Орден «За заслуги» III ступеня']);
    $historicalAward = Award::factory()->create([
        'name' => 'Почесна відзнака Президента України',
        'successor_id' => $currentAward->getKey(),
    ]);
    $awardee = Awardee::factory()->for($decree, 'decree')->for($historicalAward, 'award')->create();

    livewire(ViewAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertOk()
        ->assertSee('Почесна відзнака Президента України')
        ->assertSee('Орден «За заслуги» III ступеня')
        ->assertSee(AwardResource::getUrl('view', ['record' => $historicalAward]))
        ->assertSee(AwardResource::getUrl('view', ['record' => $currentAward]));
});

it('marks the award that was conferred posthumously', function (bool $isPosthumous) {
    $awardee = Awardee::factory()->create(['is_posthumous' => $isPosthumous]);

    $page = livewire(ViewAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertOk()
        ->assertSee($awardee->award->name);

    // The page carries no separate posthumous field: the award name itself says
    // that the award was conferred posthumously.
    if ($isPosthumous) {
        $page->assertSee(__('(posthumous)'));
    } else {
        $page->assertDontSee(__('(posthumous)'));
    }
})->with([
    'posthumous' => true,
    'living' => false,
]);

it('marks the award that was deprived', function (bool $isDeprived) {
    $awardee = Awardee::factory()->create(['is_deprived' => $isDeprived]);

    $page = livewire(ViewAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertOk()
        ->assertSee($awardee->award->name);

    if ($isDeprived) {
        $page->assertSee(__('(deprived)'));
    } else {
        $page->assertDontSee(__('(deprived)'));
    }
})->with([
    'deprived' => true,
    'not deprived' => false,
]);

it('links every awardee in the list to the awardee page', function () {
    $awardee = Awardee::factory()->create();

    livewire(ListAwardees::class)
        ->loadTable()
        ->assertSee(AwardeeResource::getUrl('view', ['record' => $awardee]));
});

it('hides the namesakes when no other record carries the name', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Шевченко Тарас Григорович']);

    livewire(ViewAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertOk()
        ->assertDontSeeLivewire(NamesakesRelationManager::class);
});

it('shows the namesakes of the person on the awardee page', function () {
    $awardee = Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
    ]);
    Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
    ]);

    livewire(ViewAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertOk()
        ->assertSeeLivewire(NamesakesRelationManager::class);
});

it('lists the other award records that carry the same full name', function () {
    Filament::bootCurrentPanel();

    $award = Award::factory()->create();
    $otherAward = Award::factory()->create();
    $decree = Decree::factory()->create();
    $otherDecree = Decree::factory()->create();

    $current = Awardee::factory()->for($decree, 'decree')->for($award, 'award')->create([
        'full_name' => 'Шевченка Тараса Григоровича',
    ]);
    $namesake = Awardee::factory()->for($otherDecree, 'decree')->for($otherAward, 'award')->create([
        'full_name' => 'Шевченка Тараса Григоровича',
    ]);
    $unrelated = Awardee::factory()->create([
        'full_name' => 'Інший Іван Іванович',
    ]);

    livewire(NamesakesRelationManager::class, [
        'ownerRecord' => $current,
        'pageClass' => ViewAwardee::class,
    ])
        ->assertOk()
        ->assertSee('Збіги за ПІБ')
        ->assertSee($namesake->rank)
        ->assertSee(AwardResource::getUrl('view', ['record' => $otherAward]))
        ->assertSee(DecreeResource::getUrl('view', ['record' => $otherDecree]))
        ->assertCanSeeTableRecords([$namesake])
        ->assertCanNotSeeTableRecords([$current, $unrelated])
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($namesake))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($namesake))
        ->assertActionDoesNotExist(TestAction::make('delete')->table()->bulk());
});

it('sorts the namesakes by the decree date with the number in the same direction', function () {
    $current = Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
    ]);

    $olderDecree = Decree::factory()->create(['number' => '500/2026', 'date' => '2026-09-01']);
    $lowerNumberDecree = Decree::factory()->create(['number' => '997/2026', 'date' => '2026-10-01']);
    $higherNumberDecree = Decree::factory()->create(['number' => '1000/2026', 'date' => '2026-10-01']);

    $olderNamesake = Awardee::factory()->for($olderDecree, 'decree')->create([
        'full_name' => 'Шевченка Тараса Григоровича',
    ]);
    $lowerNumberNamesake = Awardee::factory()->for($lowerNumberDecree, 'decree')->create([
        'full_name' => 'Шевченка Тараса Григоровича',
    ]);
    $higherNumberNamesake = Awardee::factory()->for($higherNumberDecree, 'decree')->create([
        'full_name' => 'Шевченка Тараса Григоровича',
    ]);

    livewire(NamesakesRelationManager::class, [
        'ownerRecord' => $current,
        'pageClass' => ViewAwardee::class,
    ])
        ->loadTable()
        ->sortTable('decree.date', 'desc')
        ->assertCanSeeTableRecords([$higherNumberNamesake, $lowerNumberNamesake, $olderNamesake], inOrder: true)
        ->sortTable('decree.date', 'asc')
        ->assertCanSeeTableRecords([$olderNamesake, $lowerNumberNamesake, $higherNumberNamesake], inOrder: true);
});

it('matches the namesakes by the restored nominative name', function () {
    $first = Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
        'full_name_nominative' => 'Шевченко Тарас Григорович',
    ]);
    // The same person, restored from another case the decree writes.
    $otherCase = Awardee::factory()->create([
        'full_name' => 'Шевченку Тарасу Григоровичу',
        'full_name_nominative' => 'Шевченко Тарас Григорович',
    ]);
    // A namesake under the same wording of the decree is another person.
    $anotherPerson = Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
        'full_name_nominative' => 'Шевченко Тарас Іванович',
    ]);

    $ids = $first->namesakes()->pluck('id')->all();

    expect($ids)->toContain($otherCase->getKey())
        ->and($ids)->not->toContain($anotherPerson->getKey())
        ->and($ids)->not->toContain($first->getKey());
});

it('matches the namesakes by the decree wording while the nominative name is missing', function () {
    $first = Awardee::factory()->create([
        'full_name' => 'Шевченко Тарас Григорович',
        'full_name_nominative' => null,
    ]);
    $second = Awardee::factory()->create([
        'full_name' => 'Шевченко Тарас Григорович',
        'full_name_nominative' => null,
    ]);
    $empty = Awardee::factory()->create([
        'full_name' => 'Шевченко Тарас Григорович',
        'full_name_nominative' => '',
    ]);
    $otherWording = Awardee::factory()->create([
        'full_name' => 'Шевченку Тарасу Григоровичу',
        'full_name_nominative' => null,
    ]);

    $ids = $first->namesakes()->pluck('id')->all();

    expect($ids)->toContain($second->getKey())
        ->and($ids)->toContain($empty->getKey())
        ->and($ids)->not->toContain($otherWording->getKey())
        ->and($ids)->not->toContain($first->getKey());
});

it('shows the full name of the namesake in the namesakes table', function () {
    $current = Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
    ]);
    $namesake = Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
    ]);

    livewire(NamesakesRelationManager::class, [
        'ownerRecord' => $current,
        'pageClass' => ViewAwardee::class,
    ])
        ->assertOk()
        ->assertSee($namesake->full_name);
});

it('falls back to the decree wording in the page title', function () {
    $awardee = Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
        'full_name_nominative' => null,
    ]);

    livewire(ViewAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertOk()
        ->assertSee('Шевченка Тараса Григоровича');
});

it('addresses the awardee page by the transliterated slug', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Ґанжа Іван Петрович']);

    expect($awardee->slug)->toBe('ganzha-ivan-petrovych');

    $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))->assertOk();
});

it('does not resolve an awardee by the sequential identifier', function () {
    $awardee = Awardee::factory()->create(['full_name' => 'Шевченко Тарас Григорович']);

    $this->get('/'.AwardeeResource::getSlug()."/{$awardee->getKey()}")->assertNotFound();
});

it('shows the profile block with the biography and the photo', function () {
    $awardee = Awardee::factory()->create([
        'full_name' => 'Шевченко Тарас Григорович',
        'full_name_nominative' => 'Шевченко Тарас Григорович',
    ]);
    $profile = Profile::factory()->create([
        'title' => 'Шевченко Тарас Григорович',
        'is_published' => true,
        'is_ai_generated' => true,
        'bio' => 'Тарас Шевченко — український поет і художник.',
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
        'wikipedia_url' => 'https://uk.wikipedia.org/wiki/'.rawurlencode('Шевченко_Тарас_Григорович'),
    ]);
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);
    $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))
        ->assertOk()
        ->assertSee('Тарас Шевченко — український поет і художник.')
        ->assertSee('upload.wikimedia.org/wikipedia/commons/example.jpg')
        ->assertSee('Читати повну статтю у Вікіпедії')
        ->assertSee(__('This abstract was generated by artificial intelligence'))
        ->assertSee('cursor-pointer', escape: false)
        ->assertSee('x-tooltip', escape: false)
        ->assertSee('href="https://uk.wikipedia.org/wiki/'.rawurlencode('Шевченко_Тарас_Григорович').'"', escape: false);
});

it('hides the AI icon for a manually created profile', function () {
    $awardee = Awardee::factory()->create();
    $profile = Profile::factory()->create([
        'is_published' => true,
        'is_ai_generated' => false,
        'bio' => 'Ручна біографія.',
    ]);
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))
        ->assertOk()
        ->assertDontSee('Цей абстракт згенеровано штучним інтелектом');
});

it('hides the wikipedia article link when the profile has no source url', function () {
    $awardee = Awardee::factory()->create();
    $profile = Profile::factory()->create([
        'bio' => 'Біографія без джерела.',
        'wikipedia_url' => null,
    ]);
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))
        ->assertOk()
        ->assertSee('Біографія без джерела.')
        ->assertDontSee('Читати повну статтю у Вікіпедії');
});
it('renders the biography paragraphs without extra blank lines between them', function () {
    $awardee = Awardee::factory()->create();
    $profile = Profile::factory()->create([
        'bio' => "Перший абзац біографії.\n\nДругий абзац біографії.",
    ]);
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    $response = $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))
        ->assertOk()
        ->assertSee('<p>Перший абзац біографії.</p>', escape: false)
        ->assertSee('<p>Другий абзац біографії.</p>', escape: false);

    expect($response->getContent())
        ->not->toContain('<br')
        ->not->toContain("Перший абзац біографії.\n<br");
});
it('floats the profile photo so the biography wraps around it', function () {
    $awardee = Awardee::factory()->create();
    $profile = Profile::factory()->create([
        'bio' => 'Тарас Шевченко — український поет і художник.',
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
    ]);
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    $response = $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))
        ->assertOk()
        ->assertSee('float-left', escape: false);

    // The photo must precede the text in the markup: a float only wraps the
    // content that follows it in the document.
    $content = $response->getContent();
    $photoPosition = strpos($content, 'upload.wikimedia.org/wikipedia/commons/example.jpg');
    $bioPosition = strpos($content, 'Тарас Шевченко — український поет і художник.');

    expect($photoPosition)->not->toBeFalse()
        ->and($bioPosition)->not->toBeFalse()
        ->and($photoPosition)->toBeLessThan($bioPosition);
});
it('uses the full width of the profile block when the profile has no photo', function () {
    $awardee = Awardee::factory()->create([
        'full_name' => 'Абдураманов Алім Ісламович',
        'full_name_nominative' => 'Абдураманов Алім Ісламович',
    ]);
    $profile = Profile::factory()->create([
        'title' => 'Абдураманов Алім Ісламович',
        'bio' => 'Алім Ісламович Абдураманов — молодший сержант Збройних сил України. Герой України (2026).',
        'photo' => null,
    ]);
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);
    $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))
        ->assertOk()
        ->assertSee('Алім Ісламович Абдураманов — молодший сержант Збройних сил України. Герой України (2026).')
        ->assertDontSee('float-left', escape: false);
});
it('shows the shared profile on every award record of the same person', function () {
    $heroAward = Award::factory()->create(['name' => 'звання Герой України']);
    $orderAward = Award::factory()->create(['name' => 'орден Богдана Хмельницького ІІІ ступеня']);
    $heroRecord = Awardee::factory()->for($heroAward, 'award')->create([
        'full_name' => 'Білецькому Андрію Євгенійовичу',
        'full_name_nominative' => 'Білецький Андрій Євгенійович',
    ]);
    $orderRecord = Awardee::factory()->for($orderAward, 'award')->create([
        'full_name' => 'Білецькому Андрію Євгенійовичу',
        'full_name_nominative' => 'Білецький Андрій Євгенійович',
    ]);
    $profile = Profile::factory()->create([
        'title' => 'Білецький Андрій Євгенійович',
        'bio' => 'Андрій Євгенійович Білецький — український військовий, Герой України.',
    ]);
    $heroRecord->profileLink()->updateOrCreate([], ['profile_id' => $profile->getKey()]);
    $orderRecord->profileLink()->updateOrCreate([], ['profile_id' => $profile->getKey()]);
    foreach ([$heroRecord, $orderRecord] as $record) {
        $this->get(AwardeeResource::getUrl('view', ['record' => $record]))
            ->assertOk()
            ->assertSee('Андрій Євгенійович Білецький — український військовий, Герой України.');
    }
});
it('hides the profile block when the awardee has no profile', function () {
    $awardee = Awardee::factory()->create();
    $otherAwardee = Awardee::factory()->create();
    $otherProfile = Profile::factory()->create([
        'title' => 'Інша особа',
        'bio' => 'Біографія іншої особи не має бути на цій сторінці.',
    ]);
    $otherAwardee->profileLink()->create(['profile_id' => $otherProfile->getKey()]);
    $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))
        ->assertOk()
        ->assertDontSee('Біографія іншої особи не має бути на цій сторінці.');
});
it('hides the profile block when the profile is unpublished', function () {
    $awardee = Awardee::factory()->create();
    $profile = Profile::factory()->create([
        'bio' => 'Цю біографію не повинно бути видно.',
        'is_published' => false,
    ]);
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))
        ->assertOk()
        ->assertDontSee('Цю біографію не повинно бути видно.');
});
it('stacks the profile photo above the text on mobile and floats it on larger screens', function () {
    $awardee = Awardee::factory()->create();
    $profile = Profile::factory()->create([
        'bio' => 'Тарас Шевченко — український поет і художник.',
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
    ]);
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    $response = $this->get(AwardeeResource::getUrl('view', ['record' => $awardee]))
        ->assertOk();

    $content = $response->getContent();

    // The float starts only from the sm breakpoint: on a phone the narrow column
    // beside a floated photo would leave the biography unreadable.
    expect($content)
        ->toContain('sm:float-left')
        ->toContain('mx-auto mb-4 block')
        ->not->toMatch('/class="float-left\b/');

    // The photo must precede the text in the markup: a float only wraps the
    // content that follows it in the document.
    $photoPosition = strpos($content, 'upload.wikimedia.org/wikipedia/commons/example.jpg');
    $bioPosition = strpos($content, 'Тарас Шевченко — український поет і художник.');

    expect($photoPosition)->not->toBeFalse()
        ->and($bioPosition)->not->toBeFalse()
        ->and($photoPosition)->toBeLessThan($bioPosition);
});

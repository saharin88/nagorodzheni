<?php

use App\Enums\AwardType;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Awards\AwardResource;
use App\Filament\User\Resources\Awards\Pages\ListAwards;
use App\Filament\User\Resources\Awards\Pages\ViewAward;
use App\Filament\User\Resources\Awards\RelationManagers\AwardeesRelationManager;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('user');
});

it('lists the awards without any mutation actions', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    livewire(ListAwards::class)
        ->assertOk()
        ->loadTable()
        ->assertCanSeeTableRecords([$award])
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($award))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($award))
        ->assertActionDoesNotExist(TestAction::make('moveToEndOfSort')->table($award))
        ->assertActionDoesNotExist(TestAction::make('mergeAwards')->table()->bulk())
        ->assertActionDoesNotExist(TestAction::make('moveToEndOfSort')->table()->bulk())
        ->assertActionDoesNotExist(TestAction::make('delete')->table()->bulk());
});

it('links the awardee count to the awardee list of the user panel', function () {
    $award = Award::factory()->create();
    Awardee::factory()->for($award, 'award')->create();

    livewire(ListAwards::class)
        ->assertTableColumnStateSet('awardees_count', 1, $award);

    expect(urldecode(AwardeeResource::getFilteredIndexUrl(['award' => [$award->getKey()]])))
        ->toContain('/'.AwardeeResource::getSlug())
        ->not->toContain('/'.Filament::getPanel('admin')->getPath());
});

it('sorts the awards by their sort position', function () {
    $thirdAward = Award::factory()->create(['name' => 'Третя нагорода', 'sort' => 3]);
    $secondAward = Award::factory()->create(['name' => 'Друга нагорода', 'sort' => 2]);
    $firstAward = Award::factory()->create(['name' => 'Перша нагорода', 'sort' => 1]);

    livewire(ListAwards::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$firstAward, $secondAward, $thirdAward], inOrder: true);
});

it('does not let the visitors reorder the awards', function () {
    $firstAward = Award::factory()->create(['sort' => 1]);
    $secondAward = Award::factory()->create(['sort' => 2]);

    livewire(ListAwards::class)
        ->call('reorderTable', [$secondAward->getKey(), $firstAward->getKey()])
        ->assertHasNoErrors();

    expect($firstAward->refresh()->sort)->toBe(1)
        ->and($secondAward->refresh()->sort)->toBe(2);
});

it('shows the founding date of an award in the table', function () {
    $award = Award::factory()->create(['established_date' => '1996-08-23']);

    livewire(ListAwards::class)
        ->assertTableColumnFormattedStateSet('established_date', '23.08.1996', $award);
});

it('opens the award page for the visitors', function () {
    $award = Award::factory()->create([
        'name' => 'Герой України',
        'description' => 'Найвище звання України.',
        'established_date' => '1996-08-23',
    ]);
    Awardee::factory()->for($award, 'award')->create();

    expect($award->getRouteKey())->toBe('heroi-ukrainy');

    $this->get(AwardResource::getUrl('view', ['record' => $award]))
        ->assertOk()
        ->assertSee('Герой України')
        ->assertSee('Дата заснування')
        ->assertSee('23 серпня 1996 року')
        ->assertSee('Найвище звання України.');

    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertSeeLivewire(AwardeesRelationManager::class);
});

it('hides the awardee list when nobody has been awarded yet', function () {
    $award = Award::factory()->create();

    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertDontSeeLivewire(AwardeesRelationManager::class);
});

it('shows the awardee list when only a historical predecessor has awardees', function () {
    $currentAward = Award::factory()->create();
    $historicalAward = Award::factory()->create(['successor_id' => $currentAward->getKey()]);
    Awardee::factory()->for($historicalAward, 'award')->create();

    livewire(ViewAward::class, ['record' => $currentAward->getRouteKey()])
        ->assertOk()
        ->assertSeeLivewire(AwardeesRelationManager::class);
});

it('does not resolve an award by its identifier', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    $this->get('/'.AwardResource::getSlug()."/{$award->getKey()}")->assertNotFound();
});

it('counts the historical awardees under their current award', function () {
    $currentAward = Award::factory()->create();
    $historicalAward = Award::factory()->create(['successor_id' => $currentAward->getKey()]);

    Awardee::factory()->for($currentAward, 'award')->create();
    Awardee::factory()->for($historicalAward, 'award')->create(['is_posthumous' => true]);

    livewire(ListAwards::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$currentAward, $historicalAward])
        ->assertTableColumnStateSet('awardees_count', 2, $currentAward)
        ->assertTableColumnFormattedStateSet('awardees_count', '2 (1 посмертно)', $currentAward)
        ->assertTableColumnStateSet('awardees_count', 1, $historicalAward)
        ->assertTableColumnFormattedStateSet('awardees_count', '1 (1 посмертно)', $historicalAward);
});

it('links an award in the table to its slug page', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    livewire(ListAwards::class)
        ->loadTable()
        ->assertSee(AwardResource::getUrl('view', ['record' => $award]));
});

it('lists the awardees of the award without mutation actions', function () {
    $award = Award::factory()->create();
    $otherAward = Award::factory()->create();

    $awardees = Awardee::factory()->count(2)->for($award, 'award')->create();
    $foreignAwardee = Awardee::factory()->for($otherAward, 'award')->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $award,
        'pageClass' => ViewAward::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords($awardees)
        ->assertCanNotSeeTableRecords([$foreignAwardee])
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($awardees->first()))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($awardees->first()));
});

it('shows awardees of historical predecessors in the current award relation manager', function () {
    $currentAward = Award::factory()->create();
    $historicalAward = Award::factory()->create(['successor_id' => $currentAward->getKey()]);
    $otherAward = Award::factory()->create();

    $currentAwardee = Awardee::factory()->for($currentAward, 'award')->create();
    $historicalAwardee = Awardee::factory()->for($historicalAward, 'award')->create();
    $otherAwardee = Awardee::factory()->for($otherAward, 'award')->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $currentAward,
        'pageClass' => ViewAward::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$currentAwardee, $historicalAwardee])
        ->assertCanNotSeeTableRecords([$otherAwardee]);
});

it('shows only the own awardees of a historical award in the relation manager', function () {
    $currentAward = Award::factory()->create();
    $historicalAward = Award::factory()->create(['successor_id' => $currentAward->getKey()]);

    $currentAwardee = Awardee::factory()->for($currentAward, 'award')->create();
    $historicalAwardee = Awardee::factory()->for($historicalAward, 'award')->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $historicalAward,
        'pageClass' => ViewAward::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$historicalAwardee])
        ->assertCanNotSeeTableRecords([$currentAwardee]);
});

it('filters the awardees of the award by the decree year', function () {
    $award = Award::factory()->create();
    $firstDecree = Decree::factory()->create(['date' => '2024-05-10']);
    $secondDecree = Decree::factory()->create(['date' => '2025-11-14']);

    $firstAwardee = Awardee::factory()->for($award, 'award')->for($firstDecree, 'decree')->create();
    $secondAwardee = Awardee::factory()->for($award, 'award')->for($secondDecree, 'decree')->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $award,
        'pageClass' => ViewAward::class,
    ])
        ->loadTable()
        ->assertTableFilterExists('decree_year')
        ->filterTable('decree_year', ['2025'])
        ->assertCanSeeTableRecords([$secondAwardee])
        ->assertCanNotSeeTableRecords([$firstAwardee]);
});

it('offers the decree years of historical predecessor awardees in the award relation manager', function () {
    $currentAward = Award::factory()->create();
    $historicalAward = Award::factory()->create(['successor_id' => $currentAward->getKey()]);
    $decree = Decree::factory()->create(['date' => '1998-11-26']);

    Awardee::factory()->for($historicalAward, 'award')->for($decree, 'decree')->create();

    $component = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $currentAward,
        'pageClass' => ViewAward::class,
    ])->assertOk();

    expect($component->instance()->getTable()->getFilter('decree_year')?->getOptions())
        ->toBe([1998 => '1998']);
});

it('sorts the awardees of the award by the decree date with the number in the same direction', function () {
    $award = Award::factory()->create();
    $olderDecree = Decree::factory()->create(['number' => '500/2026', 'date' => '2026-09-01']);
    $lowerNumberDecree = Decree::factory()->create(['number' => '997/2026', 'date' => '2026-10-01']);
    $higherNumberDecree = Decree::factory()->create(['number' => '1000/2026', 'date' => '2026-10-01']);

    $olderAwardee = Awardee::factory()->for($award, 'award')->for($olderDecree, 'decree')->create();
    $lowerNumberAwardee = Awardee::factory()->for($award, 'award')->for($lowerNumberDecree, 'decree')->create();
    $higherNumberAwardee = Awardee::factory()->for($award, 'award')->for($higherNumberDecree, 'decree')->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $award,
        'pageClass' => ViewAward::class,
    ])
        ->loadTable()
        ->sortTable('decree.date', 'desc')
        ->assertCanSeeTableRecords([$higherNumberAwardee, $lowerNumberAwardee, $olderAwardee], inOrder: true)
        ->sortTable('decree.date', 'asc')
        ->assertCanSeeTableRecords([$olderAwardee, $lowerNumberAwardee, $higherNumberAwardee], inOrder: true);
});

it('names the award page after what was done with the award', function (string $name, string $title) {
    $award = Award::factory()->create(['name' => $name]);
    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertSee($title);
})->with([
    'state prize' => [Award::STATE_PRIZE_NAME, 'Державна премія України'],
    'honorary title' => ['Заслужений лікар України', 'Заслужений лікар України'],
    'hero of Ukraine' => [Award::HERO_OF_UKRAINE_NAME, 'Звання Герой України'],
    'order' => ['орден «За мужність» ІІІ ступеня', 'Орден «За мужність» ІІІ ступеня'],
    'medal' => ['медаль «За врятоване життя»', 'Медаль «За врятоване життя»'],
]);
it('recognises the awards the registry generalizes by their name', function () {
    expect(Award::factory()->make(['name' => Award::STATE_PRIZE_NAME])->isStatePrize())->toBeTrue()
        ->and(Award::factory()->make(['name' => Award::STATE_PRIZE_NAME])->isHonoraryTitle())->toBeFalse()
        ->and(Award::factory()->make(['name' => Award::HONORARY_TITLE_NAME])->isHonoraryTitle())->toBeTrue()
        ->and(Award::factory()->make(['name' => Award::HONORARY_TITLE_NAME])->isStatePrize())->toBeFalse()
        ->and(Award::factory()->make(['name' => Award::HERO_OF_UKRAINE_NAME])->isHeroOfUkraine())->toBeTrue()
        ->and(Award::factory()->make(['name' => Award::HERO_OF_UKRAINE_NAME])->isStatePrize())->toBeFalse()
        ->and(Award::factory()->make(['name' => Award::HERO_OF_UKRAINE_NAME])->isHonoraryTitle())->toBeFalse()
        ->and(Award::factory()->make(['name' => 'орденом «За мужність» ІІІ ступеня'])->isStatePrize())->toBeFalse()
        ->and(Award::factory()->make(['name' => 'орденом «За мужність» ІІІ ступеня'])->isHonoraryTitle())->toBeFalse()
        ->and(Award::factory()->make(['name' => 'орденом «За мужність» ІІІ ступеня'])->isOrder())->toBeTrue()
        ->and(Award::factory()->make(['name' => 'медаллю «За врятоване життя»'])->isOrder())->toBeFalse()
        ->and(Award::factory()->make(['name' => 'відзнакою Президента України «Золоте серце»'])->isOrder())->toBeFalse();
});

it('names the Hero of Ukraine page after the title alone', function () {
    $award = Award::factory()->create(['name' => Award::HERO_OF_UKRAINE_NAME]);
    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertSee('Звання Герой України')
        ->assertDontSee('Нагороджені звання Герой України');
});

it('names the honorary title page after the award alone', function () {
    $award = Award::factory()->create(['name' => 'Заслужений лікар України']);
    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertSee('Заслужений лікар України')
        ->assertDontSee('Присвоєно');
});

it('shows statute for the Hero of Ukraine title and orders', function (string $name) {
    $award = Award::factory()->create([
        'name' => $name,
        'legislation_url' => 'https://zakon.rada.gov.ua/laws/show/1155-96',
    ]);

    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertSee('Статут');
})->with([
    'Hero of Ukraine' => [Award::HERO_OF_UKRAINE_NAME],
    'order' => ['орденом «За мужність» ІІІ ступеня'],
]);

it('shows regulations for medals, badges, honorary titles, and state prizes', function (string $name) {
    $award = Award::factory()->create([
        'name' => $name,
        'legislation_url' => 'https://zakon.rada.gov.ua/laws/show/1155-96',
    ]);

    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertSee('Положення');
})->with([
    'medal' => ['медаллю «За врятоване життя»'],
    'badge' => ['відзнакою Президента України «Золоте серце»'],
    'honorary title' => [Award::HONORARY_TITLE_NAME],
    'state prize' => [Award::STATE_PRIZE_NAME],
]);

it('shows the legislation section with the official link only', function () {
    $award = Award::factory()->create([
        'type' => AwardType::Medal,
        'legislation_url' => 'https://zakon.rada.gov.ua/laws/show/1155-96',
    ]);

    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertSee('Положення')
        ->assertSee('Текст документу на сайті Верховної Ради')
        ->assertSee('https://zakon.rada.gov.ua/laws/show/1155-96', false)
        ->assertDontSee('<iframe', false);
});

it('embeds the legislation document with a fallback link', function () {
    $award = Award::factory()->create([
        'type' => AwardType::Medal,
        'legislation_path' => 'awards/legislation/statute.pdf',
    ]);

    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertSee('Положення')
        ->assertSee('Відкрити PDF у новій вкладці або завантажити')
        ->assertSee('awards/legislation/statute.pdf')
        ->assertSee('<iframe', false)
        ->assertDontSee('Текст документу на сайті Верховної Ради');
});

it('shows both legislation sources in one row when they are both given', function () {
    $award = Award::factory()->create([
        'type' => AwardType::Medal,
        'legislation_path' => 'awards/legislation/statute.pdf',
        'legislation_url' => 'https://zakon.rada.gov.ua/laws/show/1155-96',
    ]);

    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertSeeInOrder([
            'Відкрити PDF у новій вкладці або завантажити',
            'Текст документу на сайті Верховної Ради',
        ])
        ->assertSee('sm:justify-between', false)
        ->assertSee('<iframe', false);
});

it('hides the legislation section when the award has no documents', function () {
    $award = Award::factory()->create();

    livewire(ViewAward::class, ['record' => $award->getRouteKey()])
        ->assertOk()
        ->assertDontSee('Статут')
        ->assertDontSee('Положення')
        ->assertDontSee('<iframe', false);
});

it('collapses the legislation section on the award page', function () {
    $award = Award::factory()->create([
        'type' => AwardType::Medal,
        'legislation_url' => 'https://zakon.rada.gov.ua/laws/show/1155-96',
    ]);

    $this->get(AwardResource::getUrl('view', ['record' => $award]))
        ->assertOk()
        ->assertSee('Положення')
        ->assertSee('fi-collapsible', false);
});

it('filters the awards by state award type', function () {
    $order = Award::factory()->create(['type' => AwardType::Order]);
    $medal = Award::factory()->create(['type' => AwardType::Medal]);
    $hero = Award::factory()->create(['type' => AwardType::HeroOfUkraine]);

    livewire(ListAwards::class)
        ->loadTable()
        ->filterTable('type', [AwardType::Order->value, AwardType::Medal->value])
        ->assertCanSeeTableRecords([$order, $medal])
        ->assertCanNotSeeTableRecords([$hero]);
});

it('shows the prize name alone on the state prize page', function () {
    $award = Award::factory()->create(['name' => Award::STATE_PRIZE_NAME]);
    Awardee::factory()->for($award, 'award')->create();

    $this->get(AwardResource::getUrl('view', ['record' => $award]))
        ->assertOk()
        ->assertSee(Award::STATE_PRIZE_NAME)
        ->assertDontSee('Присуджена');
});

it('titles the awardees table after the award', function (string $name, string $heading) {
    Filament::bootCurrentPanel();

    $award = Award::factory()->create(['name' => $name]);
    Awardee::factory()->for($award, 'award')->create();

    expect(AwardeesRelationManager::getTitle($award, ViewAward::class))->toBe($heading);

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $award,
        'pageClass' => ViewAward::class,
    ])
        ->assertOk()
        ->assertSee($heading);
})->with([
    'state prize' => [Award::STATE_PRIZE_NAME, 'Лауреати'],
    'honorary title' => [Award::HONORARY_TITLE_NAME, 'Удостоєні звання'],
    'hero of Ukraine' => [Award::HERO_OF_UKRAINE_NAME, 'Герої України'],
    'order' => ['орденом «За мужність» ІІІ ступеня', 'Нагороджені'],
    'medal' => ['медаллю «За врятоване життя»', 'Нагороджені'],
]);

it('capitalizes the first letter of the award name in the table', function () {
    $award = Award::factory()->create(['name' => 'орден «За мужність» ІІІ ступеня']);

    livewire(ListAwards::class)
        ->loadTable()
        ->assertTableColumnFormattedStateSet('name', 'Орден «За мужність» ІІІ ступеня', $award);
});

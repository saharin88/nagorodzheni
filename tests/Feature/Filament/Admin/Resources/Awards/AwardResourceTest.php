<?php

use App\Enums\AwardType;
use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Admin\Resources\Awards\AwardResource;
use App\Filament\Admin\Resources\Awards\Pages\CreateAward;
use App\Filament\Admin\Resources\Awards\Pages\EditAward;
use App\Filament\Admin\Resources\Awards\Pages\ListAwards;
use App\Filament\Admin\Resources\Awards\RelationManagers\AwardeesRelationManager;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create());
});

it('renders the awards list page', function () {
    $firstAward = Award::factory()->create(['name' => 'Герой України']);
    $secondAward = Award::factory()->create(['name' => 'Орден Богдана Хмельницького']);
    $awards = Award::query()->whereKey([$firstAward->getKey(), $secondAward->getKey()])->get();

    livewire(ListAwards::class)
        ->assertOk()
        ->assertActionHasLabel(CreateAction::class, 'Додати нагороду')
        ->assertCanSeeTableRecords($awards);
});

it('creates an award from the create page', function () {
    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
            'description' => 'Найвище звання України.',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('awards', [
        'name' => 'Герой України',
        'type' => AwardType::HeroOfUkraine->value,
        'description' => 'Найвище звання України.',
    ]);
});

it('appends a newly created award to the end of the sort order', function () {
    Award::factory()->create(['sort' => 5]);
    Award::factory()->create(['sort' => 12]);

    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Award::query()->where('name', 'Герой України')->sole()->sort)->toBe(13);
});

it('places a newly created award after the selected award', function () {
    $currentAward = Award::factory()->create(['sort' => 20]);
    $historicalAward = Award::factory()->create([
        'name' => 'Орден «За мужність» ІІІ ступеня',
        'sort' => 10,
        'successor_id' => $currentAward->getKey(),
    ]);

    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
            'place_after_id' => $historicalAward->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $createdAward = Award::query()->where('name', 'Герой України')->sole();

    expect($historicalAward->refresh()->sort)->toBe(0)
        ->and($createdAward->sort)->toBe(1)
        ->and($currentAward->refresh()->sort)->toBe(2);
});

it('shows the current predecessor award in the place after field', function () {
    $firstAward = Award::factory()->create(['sort' => 10]);
    $secondAward = Award::factory()->create(['sort' => 20]);

    livewire(EditAward::class, ['record' => $secondAward->getRouteKey()])
        ->assertSchemaStateSet([
            'place_after_id' => $firstAward->getKey(),
        ]);

    livewire(EditAward::class, ['record' => $firstAward->getRouteKey()])
        ->assertSchemaStateSet([
            'place_after_id' => null,
        ]);
});

it('places an edited award after the selected award', function () {
    $firstAward = Award::factory()->create(['sort' => 10]);
    $secondAward = Award::factory()->create(['sort' => 20]);
    $thirdAward = Award::factory()->create(['sort' => 30]);

    livewire(EditAward::class, ['record' => $thirdAward->getRouteKey()])
        ->fillForm(['place_after_id' => $firstAward->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($firstAward->refresh()->sort)->toBe(0)
        ->and($thirdAward->refresh()->sort)->toBe(1)
        ->and($secondAward->refresh()->sort)->toBe(2);
});

it('rejects placing an award after itself in the form', function () {
    $award = Award::factory()->create(['sort' => 10]);

    livewire(EditAward::class, ['record' => $award->getRouteKey()])
        ->fillForm(['place_after_id' => $award->getKey()])
        ->call('save')
        ->assertHasFormErrors(['place_after_id']);

    expect($award->refresh()->sort)->toBe(10);
});

it('shows the create page heading in the correct grammatical case', function () {
    $this->get(AwardResource::getUrl('create'))
        ->assertOk()
        ->assertSee('Додати нагороду');
});

it('shows awardees in the award edit relation manager', function () {
    $award = Award::factory()->create();
    $linkedAwardee = Awardee::factory()->for($award, 'award')->create(['full_name' => 'Іваненко Іван Іванович']);
    Awardee::factory()->create(['full_name' => 'Петренко Петро Петрович']);

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $award,
        'pageClass' => EditAward::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$linkedAwardee])
        ->assertTableFilterExists('decree_year')
        ->assertTableFilterExists('is_posthumous')
        ->assertTableFilterExists('is_deprived');

    $filters = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $award,
        'pageClass' => EditAward::class,
    ])->instance()->getTable()->getFilters();

    expect(array_values(array_map(
        fn (mixed $filter): string => $filter->getName(),
        $filters,
    )))->toBe([
        'decree_year',
        'is_posthumous',
        'is_deprived',
    ]);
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
        'pageClass' => EditAward::class,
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
        'pageClass' => EditAward::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$historicalAwardee])
        ->assertCanNotSeeTableRecords([$currentAwardee]);
});

it('offers the decree years of historical predecessor awardees in the current award relation manager', function () {
    $currentAward = Award::factory()->create();
    $historicalAward = Award::factory()->create(['successor_id' => $currentAward->getKey()]);
    $decree = Decree::factory()->create(['date' => '1998-11-26']);

    Awardee::factory()->for($historicalAward, 'award')->for($decree, 'decree')->create();

    $component = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $currentAward,
        'pageClass' => EditAward::class,
    ])->assertOk();

    expect($component->instance()->getTable()->getFilter('decree_year')?->getOptions())
        ->toBe([1998 => '1998']);
});

it('registers the awardees relation manager', function () {
    expect(AwardResource::getRelations())->toContain(AwardeesRelationManager::class);
});

it('creates an award without a description', function () {
    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Award::query()->where('name', 'Герой України')->sole()->description)->toBeNull();
});

it('validates the award form fields on create', function () {
    livewire(CreateAward::class)
        ->fillForm([
            'name' => null,
        ])
        ->call('create')
        ->assertHasFormErrors([
            'name' => 'required',
            'type' => 'required',
        ]);
});

it('rejects a duplicate award name', function () {
    Award::factory()->create(['name' => 'Герой України']);

    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
        ])
        ->call('create')
        ->assertHasFormErrors([
            'name' => 'unique',
        ]);
});

it('edits an award from the edit page', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    livewire(EditAward::class, ['record' => $award->getRouteKey()])
        ->fillForm(['name' => 'Орден Богдана Хмельницького'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($award->refresh()->name)->toBe('Орден Богдана Хмельницького');
});

it('edits the award description from the edit page', function () {
    $award = Award::factory()->create(['description' => 'Старий опис нагороди']);

    livewire(EditAward::class, ['record' => $award->getRouteKey()])
        ->fillForm(['description' => 'Новий опис нагороди'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($award->refresh()->description)->toBe('Новий опис нагороди');
});

it('shows the edit page heading in the correct grammatical case', function () {
    $award = Award::factory()->create();

    $this->get(AwardResource::getUrl('edit', ['record' => $award]))
        ->assertOk()
        ->assertSee('Змінити інформацію про нагороду');
});

it('allows an award to keep its current name when edited', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    livewire(EditAward::class, ['record' => $award->getRouteKey()])
        ->fillForm(['name' => 'Герой України'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($award->refresh()->name)->toBe('Герой України');
});

it('rejects another award name while editing', function () {
    Award::factory()->create(['name' => 'Герой України']);
    $award = Award::factory()->create(['name' => 'Орден За мужність']);

    livewire(EditAward::class, ['record' => $award->getRouteKey()])
        ->fillForm(['name' => 'Герой України'])
        ->call('save')
        ->assertHasFormErrors([
            'name' => 'unique',
        ]);

    expect($award->refresh()->name)->toBe('Орден За мужність');
});

it('deletes an award from the table', function () {
    $award = Award::factory()->create();

    livewire(ListAwards::class)
        ->callAction(TestAction::make('delete')->table($award));

    expect(Award::query()->whereKey($award->getKey())->exists())->toBeFalse();
});

it('does not offer deleting an award that still has awardees', function () {
    $award = Award::factory()->create();
    Awardee::factory()->for($award, 'award')->create();

    livewire(ListAwards::class)
        ->assertCanSeeTableRecords([$award])
        ->assertActionHidden(TestAction::make('delete')->table($award));

    expect(Award::query()->whereKey($award->getKey())->exists())->toBeTrue();
});

it('counts the awardees of every award', function () {
    $award = Award::factory()->create();
    Awardee::factory()->count(2)->for($award, 'award')->create();
    $awardWithoutAwardees = Award::factory()->create();

    livewire(ListAwards::class)
        ->assertCanSeeTableRecords([$award, $awardWithoutAwardees])
        ->assertTableColumnStateSet('awardees_count', 2, $award)
        ->assertTableColumnStateSet('awardees_count', 0, $awardWithoutAwardees);
});

it('separates the posthumous awardees from the total count', function () {
    $award = Award::factory()->create();
    Awardee::factory()->count(2)->for($award, 'award')->create();
    Awardee::factory()->for($award, 'award')->create(['is_posthumous' => true]);

    $awardWithoutPosthumousAwardees = Award::factory()->create();
    Awardee::factory()->for($awardWithoutPosthumousAwardees, 'award')->create();

    livewire(ListAwards::class)
        ->assertTableColumnFormattedStateSet('awardees_count', '3 (1 посмертно)', $award)
        ->assertTableColumnFormattedStateSet('awardees_count', 1, $awardWithoutPosthumousAwardees);
});

it('counts the historical awardees under their current award', function () {
    $currentAward = Award::factory()->create();
    $historicalAward = Award::factory()->create(['successor_id' => $currentAward->getKey()]);

    Awardee::factory()->for($currentAward, 'award')->create();
    Awardee::factory()->for($historicalAward, 'award')->create(['is_posthumous' => true]);

    livewire(ListAwards::class)
        ->assertCanSeeTableRecords([$currentAward, $historicalAward])
        ->assertTableColumnStateSet('awardees_count', 2, $currentAward)
        ->assertTableColumnFormattedStateSet('awardees_count', '2 (1 посмертно)', $currentAward)
        ->assertTableColumnStateSet('awardees_count', 1, $historicalAward)
        ->assertTableColumnFormattedStateSet('awardees_count', '1 (1 посмертно)', $historicalAward);
});

it('sorts awards by their effective awardee count', function () {
    $firstAward = Award::factory()->create(['sort' => 1]);
    $secondAward = Award::factory()->create(['sort' => 2]);
    $historicalAward = Award::factory()->create([
        'sort' => 3,
        'successor_id' => $secondAward->getKey(),
    ]);

    Awardee::factory()->for($firstAward, 'award')->create();
    Awardee::factory()->for($secondAward, 'award')->create();
    Awardee::factory()->for($historicalAward, 'award')->create();

    livewire(ListAwards::class)
        ->sortTable('awardees_count', 'desc')
        ->assertCanSeeTableRecords([$secondAward, $firstAward, $historicalAward], inOrder: true);
});

it('links the awardees count to the awardee list filtered by the award', function () {
    $award = Award::factory()->create();

    $url = urldecode(AwardeeResource::getFilteredIndexUrl(['award' => [$award->getKey()]]));

    expect($url)
        ->toContain('/'.AwardeeResource::getSlug())
        ->toContain('filters[award][values][0]='.$award->getKey());
});

it('registers the edit and create pages', function () {
    expect(AwardResource::hasPage('create'))->toBeTrue()
        ->and(AwardResource::hasPage('edit'))->toBeTrue();
});

it('offers the award merging bulk action', function () {
    livewire(ListAwards::class)
        ->assertActionExists(TestAction::make('mergeAwards')->table()->bulk())
        ->assertActionHasLabel(TestAction::make('mergeAwards')->table()->bulk(), 'Об\'єднати нагороди');
});

it('offers the move to end of sorting actions', function () {
    $award = Award::factory()->create();

    livewire(ListAwards::class)
        ->assertActionExists(TestAction::make('moveToEndOfSort')->table($award))
        ->assertActionHasLabel(TestAction::make('moveToEndOfSort')->table($award), 'Перемістити в кінець сортування')
        ->assertActionExists(TestAction::make('moveToEndOfSort')->table()->bulk())
        ->assertActionHasLabel(TestAction::make('moveToEndOfSort')->table()->bulk(), 'Перемістити в кінець сортування');
});

it('moves the selected awards to the end of the sort order', function () {
    $firstAward = Award::factory()->create(['sort' => 1]);
    $secondAward = Award::factory()->create(['sort' => 5]);
    $thirdAward = Award::factory()->create(['sort' => 10]);
    $fourthAward = Award::factory()->create(['sort' => 15]);

    livewire(ListAwards::class)
        ->selectTableRecords([$thirdAward, $firstAward])
        ->callAction(TestAction::make('moveToEndOfSort')->table()->bulk())
        ->assertNotified(
            Notification::make()
                ->success()
                ->title('Нагороди переміщено')
                ->body('Переміщено нагород: 2'),
        );

    expect($firstAward->refresh()->sort)->toBe(16)
        ->and($thirdAward->refresh()->sort)->toBe(17)
        ->and($secondAward->refresh()->sort)->toBe(5)
        ->and($fourthAward->refresh()->sort)->toBe(15);
});

it('moves a single award to the end of the sort order from the row action', function () {
    $firstAward = Award::factory()->create(['sort' => 1]);
    $secondAward = Award::factory()->create(['sort' => 2]);

    livewire(ListAwards::class)
        ->callAction(TestAction::make('moveToEndOfSort')->table($firstAward))
        ->assertNotified(
            Notification::make()
                ->success()
                ->title('Нагороди переміщено')
                ->body('Переміщено нагород: 1'),
        );

    expect($firstAward->refresh()->sort)->toBe(3)
        ->and($secondAward->refresh()->sort)->toBe(2);
});

it('merges the selected awards into the one with the most awardees', function () {
    $primaryAward = Award::factory()->create(['name' => 'Герой України']);
    $duplicateAward = Award::factory()->create(['name' => 'Орден Богдана Хмельницького']);

    Awardee::factory()->count(2)->for($primaryAward, 'award')->create();
    $duplicateAwardee = Awardee::factory()->for($duplicateAward, 'award')->create();

    livewire(ListAwards::class)
        ->selectTableRecords([$duplicateAward, $primaryAward])
        ->callAction(TestAction::make('mergeAwards')->table()->bulk())
        ->assertNotified(
            Notification::make()
                ->success()
                ->title('Нагороди об\'єднано')
                ->body('Нагороджених прив\'язано до «Герой України». Видалено нагород: 1'),
        );

    expect($duplicateAwardee->refresh()->award_id)->toBe($primaryAward->getKey())
        ->and(Award::query()->whereKey($duplicateAward->getKey())->exists())->toBeFalse()
        ->and(Award::query()->whereKey($primaryAward->getKey())->exists())->toBeTrue();
});

it('refuses to merge a single selected award', function () {
    $award = Award::factory()->create();

    livewire(ListAwards::class)
        ->selectTableRecords([$award])
        ->callAction(TestAction::make('mergeAwards')->table()->bulk())
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title('Не вдалося об\'єднати нагороди')
                ->body('Виберіть щонайменше дві нагороди для об\'єднання.'),
        );

    expect(Award::query()->whereKey($award->getKey())->exists())->toBeTrue();
});

it('sorts the awards by their sort position', function () {
    $thirdAward = Award::factory()->create(['name' => 'Третя нагорода', 'sort' => 3]);
    $secondAward = Award::factory()->create(['name' => 'Друга нагорода', 'sort' => 2]);
    $firstAward = Award::factory()->create(['name' => 'Перша нагорода', 'sort' => 1]);

    livewire(ListAwards::class)
        ->assertCanSeeTableRecords([$firstAward, $secondAward, $thirdAward], inOrder: true);
});

it('persists the sort positions after reordering the awards', function () {
    $firstAward = Award::factory()->create(['sort' => 1]);
    $secondAward = Award::factory()->create(['sort' => 2]);
    $thirdAward = Award::factory()->create(['sort' => 3]);

    livewire(ListAwards::class)
        ->call('reorderTable', [$thirdAward->getKey(), $firstAward->getKey(), $secondAward->getKey()])
        ->assertHasNoErrors();

    expect($thirdAward->refresh()->sort)->toBe(1)
        ->and($firstAward->refresh()->sort)->toBe(2)
        ->and($secondAward->refresh()->sort)->toBe(3);

    livewire(ListAwards::class)
        ->assertCanSeeTableRecords([$thirdAward, $firstAward, $secondAward], inOrder: true);
});

it('creates an award with a founding date', function () {
    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
            'established_date' => '1996-08-23',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Award::query()->where('name', 'Герой України')->sole()->established_date?->toDateString())
        ->toBe('1996-08-23');
});

it('shows the founding date of an award in the table', function () {
    $award = Award::factory()->create(['established_date' => '1996-08-23']);

    livewire(ListAwards::class)
        ->assertTableColumnFormattedStateSet('established_date', '23.08.1996', $award);
});

it('generates a slug from the award name on create', function () {
    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Award::query()->where('name', 'Герой України')->sole()->slug)->toBe('heroi-ukrainy');
});

it('stores a slug provided in the form', function () {
    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
            'slug' => 'hero-of-ukraine',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Award::query()->where('name', 'Герой України')->sole()->slug)->toBe('hero-of-ukraine');
});

it('rejects a duplicate award slug', function () {
    Award::factory()->create(['name' => 'Герой України']);

    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Орден Богдана Хмельницького',
            'type' => AwardType::Order->value,
            'slug' => 'heroi-ukrainy',
        ])
        ->call('create')
        ->assertHasFormErrors([
            'slug' => 'unique',
        ]);
});

it('prefills the slug field from the award name', function () {
    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
        ])
        ->assertSchemaStateSet([
            'slug' => 'heroi-ukrainy',
        ]);
});

it('keeps the slug when the award name changes', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    livewire(EditAward::class, ['record' => $award->getRouteKey()])
        ->fillForm(['name' => 'Орден Богдана Хмельницького'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($award->refresh()->slug)->toBe('heroi-ukrainy');
});

it('stores the official legislation link of an award', function () {
    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
            'legislation_url' => 'https://zakon.rada.gov.ua/laws/show/1155-96',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Award::query()->where('name', 'Герой України')->sole()->legislation_url)
        ->toBe('https://zakon.rada.gov.ua/laws/show/1155-96');
});

it('rejects an invalid legislation link', function () {
    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
            'legislation_url' => 'не-посилання',
        ])
        ->call('create')
        ->assertHasFormErrors([
            'legislation_url' => 'url',
        ]);

    expect(Award::query()->where('name', 'Герой України')->exists())->toBeFalse();
});

it('rejects a legislation link longer than the column allows', function () {
    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
            'legislation_url' => 'https://zakon.rada.gov.ua/'.str_repeat('a', 490),
        ])
        ->call('create')
        ->assertHasFormErrors([
            'legislation_url' => 'max',
        ]);
});

it('stores an uploaded legislation document', function () {
    Storage::fake('public');

    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
            'legislation_path' => UploadedFile::fake()->createWithContent(
                'statute.pdf',
                "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF",
            ),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $award = Award::query()->where('name', 'Герой України')->sole();

    expect($award->legislation_path)
        ->toStartWith(Award::LEGISLATION_DIRECTORY.'/')
        ->toEndWith('.pdf');

    Storage::disk('public')->assertExists($award->legislation_path);
});

it('rejects a legislation document that is not a pdf', function () {
    Storage::fake('public');

    livewire(CreateAward::class)
        ->fillForm([
            'name' => 'Герой України',
            'type' => AwardType::HeroOfUkraine->value,
            'legislation_path' => UploadedFile::fake()->createWithContent(
                'statute.txt',
                'Це не PDF-документ.',
            ),
        ])
        ->call('create')
        ->assertHasFormErrors([
            'legislation_path',
        ]);

    expect(Award::query()->where('name', 'Герой України')->exists())->toBeFalse();
});

it('shows the state award type in the table', function () {
    $award = Award::factory()->create(['type' => AwardType::Medal]);

    livewire(ListAwards::class)
        ->assertTableColumnFormattedStateSet('type', 'Медаль', $award);
});

it('capitalizes the first letter of the award name in the table', function () {
    $award = Award::factory()->create(['name' => 'орден «За мужність» ІІІ ступеня']);

    livewire(ListAwards::class)
        ->assertTableColumnFormattedStateSet('name', 'Орден «За мужність» ІІІ ступеня', $award);
});

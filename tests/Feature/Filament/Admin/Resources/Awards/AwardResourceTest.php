<?php

use App\Enums\AwardType;
use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Admin\Resources\Awards\AwardResource;
use App\Filament\Admin\Resources\Awards\Pages\ListAwards;
use App\Models\Award;
use App\Models\Awardee;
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

it('creates an award from the modal action', function () {
    livewire(ListAwards::class)
        ->mountAction('create')
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->set('mountedActions.0.data.description', 'Найвище звання України.')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('awards', [
        'name' => 'Герой України',
        'type' => AwardType::HeroOfUkraine->value,
        'description' => 'Найвище звання України.',
    ]);
});

it('creates an award without a description', function () {
    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(Award::query()->where('name', 'Герой України')->sole()->description)->toBeNull();
});

it('validates the award form fields on create', function () {
    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', null)
        ->callMountedAction()
        ->assertHasFormErrors([
            'name' => 'required',
            'type' => 'required',
        ]);
});

it('rejects a description longer than the allowed length', function () {
    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->set('mountedActions.0.data.description', str_repeat('а', 2001))
        ->callMountedAction()
        ->assertHasFormErrors([
            'description' => 'max',
        ]);
});

it('rejects a duplicate award name', function () {
    Award::factory()->create(['name' => 'Герой України']);

    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->callMountedAction()
        ->assertHasFormErrors([
            'name' => 'unique',
        ]);
});

it('edits an award from the modal table action', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    livewire(ListAwards::class)
        ->mountAction(TestAction::make('edit')->table($award))
        ->set('mountedActions.0.data.name', 'Орден Богдана Хмельницького')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($award->refresh()->name)->toBe('Орден Богдана Хмельницького');
});

it('edits the award description from the modal table action', function () {
    $award = Award::factory()->create(['description' => 'Старий опис нагороди']);

    livewire(ListAwards::class)
        ->mountAction(TestAction::make('edit')->table($award))
        ->set('mountedActions.0.data.description', 'Новий опис нагороди')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($award->refresh()->description)->toBe('Новий опис нагороди');
});

it('allows an award to keep its current name when edited', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    livewire(ListAwards::class)
        ->mountAction(TestAction::make('edit')->table($award))
        ->set('mountedActions.0.data.name', 'Герой України')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($award->refresh()->name)->toBe('Герой України');
});

it('rejects another award name while editing', function () {
    Award::factory()->create(['name' => 'Герой України']);
    $award = Award::factory()->create(['name' => 'Орден За мужність']);

    livewire(ListAwards::class)
        ->mountAction(TestAction::make('edit')->table($award))
        ->set('mountedActions.0.data.name', 'Герой України')
        ->callMountedAction()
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

it('links the awardees count to the awardee list filtered by the award', function () {
    $award = Award::factory()->create();

    $url = urldecode(AwardeeResource::getFilteredIndexUrl(['award' => [$award->getKey()]]));

    expect($url)
        ->toContain('/'.AwardeeResource::getSlug())
        ->toContain('filters[award][values][0]='.$award->getKey());
});

it('does not register separate create and edit pages', function () {
    expect(AwardResource::hasPage('create'))->toBeFalse()
        ->and(AwardResource::hasPage('edit'))->toBeFalse();
});

it('offers the award merging bulk action', function () {
    livewire(ListAwards::class)
        ->assertActionExists(TestAction::make('mergeAwards')->table()->bulk())
        ->assertActionHasLabel(TestAction::make('mergeAwards')->table()->bulk(), 'Об\'єднати нагороди');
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
    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->set('mountedActions.0.data.established_date', '1996-08-23')
        ->callMountedAction()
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
    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(Award::query()->where('name', 'Герой України')->sole()->slug)->toBe('heroi-ukrainy');
});

it('stores a slug provided in the form', function () {
    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->set('mountedActions.0.data.slug', 'hero-of-ukraine')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(Award::query()->where('name', 'Герой України')->sole()->slug)->toBe('hero-of-ukraine');
});

it('rejects a duplicate award slug', function () {
    Award::factory()->create(['name' => 'Герой України']);

    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Орден Богдана Хмельницького')
        ->set('mountedActions.0.data.type', AwardType::Order->value)
        ->set('mountedActions.0.data.slug', 'heroi-ukrainy')
        ->callMountedAction()
        ->assertHasFormErrors([
            'slug' => 'unique',
        ]);
});

it('prefills the slug field from the award name', function () {
    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->assertSchemaStateSet([
            'slug' => 'heroi-ukrainy',
        ]);
});

it('keeps the slug when the award name changes', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);

    livewire(ListAwards::class)
        ->mountAction(TestAction::make('edit')->table($award))
        ->set('mountedActions.0.data.name', 'Орден Богдана Хмельницького')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($award->refresh()->slug)->toBe('heroi-ukrainy');
});

it('stores the official legislation link of an award', function () {
    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->set('mountedActions.0.data.legislation_url', 'https://zakon.rada.gov.ua/laws/show/1155-96')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(Award::query()->where('name', 'Герой України')->sole()->legislation_url)
        ->toBe('https://zakon.rada.gov.ua/laws/show/1155-96');
});

it('rejects an invalid legislation link', function () {
    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->set('mountedActions.0.data.legislation_url', 'не-посилання')
        ->callMountedAction()
        ->assertHasFormErrors([
            'legislation_url' => 'url',
        ]);

    expect(Award::query()->where('name', 'Герой України')->exists())->toBeFalse();
});

it('rejects a legislation link longer than the column allows', function () {
    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->set('mountedActions.0.data.legislation_url', 'https://zakon.rada.gov.ua/'.str_repeat('a', 490))
        ->callMountedAction()
        ->assertHasFormErrors([
            'legislation_url' => 'max',
        ]);
});

it('stores an uploaded legislation document', function () {
    Storage::fake('public');

    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->set('mountedActions.0.data.legislation_path', UploadedFile::fake()->createWithContent(
            'statute.pdf',
            "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF",
        ))
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $award = Award::query()->where('name', 'Герой України')->sole();

    expect($award->legislation_path)
        ->toStartWith(Award::LEGISLATION_DIRECTORY.'/')
        ->toEndWith('.pdf');

    Storage::disk('public')->assertExists($award->legislation_path);
});

it('rejects a legislation document that is not a pdf', function () {
    Storage::fake('public');

    livewire(ListAwards::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.name', 'Герой України')
        ->set('mountedActions.0.data.type', AwardType::HeroOfUkraine->value)
        ->set('mountedActions.0.data.legislation_path', UploadedFile::fake()->createWithContent(
            'statute.txt',
            'Це не PDF-документ.',
        ))
        ->callMountedAction()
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

it('filters the awards by state award type', function () {
    $order = Award::factory()->create(['type' => AwardType::Order]);
    $medal = Award::factory()->create(['type' => AwardType::Medal]);
    $hero = Award::factory()->create(['type' => AwardType::HeroOfUkraine]);

    livewire(ListAwards::class)
        ->filterTable('type', [AwardType::Order->value, AwardType::Medal->value])
        ->assertCanSeeTableRecords([$order, $medal])
        ->assertCanNotSeeTableRecords([$hero]);
});

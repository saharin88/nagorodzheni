<?php

use App\Contracts\AwardDecreeSynchronizer;
use App\Contracts\DecreeAmendmentImporter as DecreeAmendmentImporterContract;
use App\Contracts\DecreeMetaParser;
use App\Contracts\RadaAwardDecreeSynchronizer;
use App\Enums\AwardType;
use App\Exceptions\DecreeParseException;
use App\Filament\Admin\Resources\Decrees\DecreeResource;
use App\Filament\Admin\Resources\Decrees\Pages\ListDecrees;
use App\Filament\Admin\Resources\Decrees\Pages\ViewDecree;
use App\Filament\Admin\Resources\Decrees\RelationManagers\AwardeesRelationManager;
use App\Filament\User\Resources\Awards\AwardResource as UserAwardResource;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use App\Models\DecreeAmendment;
use App\Models\User;
use App\Services\DecreeAwardeeImporter;
use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Enums\IconSize;
use Filament\Support\Icons\Heroicon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create());
});

it('renders the decrees list page', function () {
    $firstDecree = Decree::factory()->create([
        'number' => '123/2026',
        'date' => '2026-09-08',
        'url' => 'https://example.com/123',
    ]);
    $secondDecree = Decree::factory()->create([
        'number' => '124/2026',
        'date' => '2026-09-09',
        'url' => 'https://example.com/124',
    ]);
    $decrees = Decree::query()->whereKey([$firstDecree->getKey(), $secondDecree->getKey()])->get();

    livewire(ListDecrees::class)
        ->assertOk()
        ->assertActionHasLabel(CreateAction::class, 'Додати указ')
        ->assertCanSeeTableRecords($decrees);
});

it('renders a decree view page with the awardees relation manager', function () {
    $decree = Decree::factory()->create([
        'number' => '123/2026',
        'date' => '2026-09-08',
        'url' => 'https://example.com/123',
    ]);
    $linkedAwardee = Awardee::factory()->for($decree, 'decree')->create([
        'full_name' => 'Іваненко Іван Іванович',
        'is_posthumous' => true,
    ]);
    Awardee::factory()->create([
        'full_name' => 'Петренко Петро Петрович',
    ]);

    livewire(ViewDecree::class, ['record' => $decree->getRouteKey()])
        ->assertOk();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$linkedAwardee])
        ->assertTableFilterExists('award')
        ->assertTableFilterExists('is_posthumous')
        ->assertTableFilterExists('is_deprived');

    $filters = livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])->instance()->getTable()->getFilters();

    expect(array_values(array_map(
        fn (mixed $filter): string => $filter->getName(),
        $filters,
    )))->toBe([
        'award',
        'is_posthumous',
        'is_deprived',
    ]);
});

it('hides the posthumous filter in a decree without posthumous awardees', function () {
    $decree = Decree::factory()->create();
    Awardee::factory()->for($decree, 'decree')->create([
        'is_posthumous' => false,
    ]);

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $decree,
        'pageClass' => ViewDecree::class,
    ])
        ->assertOk()
        ->assertTableFilterHidden('is_posthumous');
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
    $expectedUrl = UserAwardResource::getUrl('view', ['record' => $firstAward], panel: 'user');

    expect($group?->getColumn())->toBe('award.name')
        ->and($group?->isTitlePrefixedWithLabel())->toBeFalse()
        ->and($groupTitle)->toContain('Орден «За заслуги» III ступеня')
        ->and($groupTitle)->toContain('href="'.e($expectedUrl).'"')
        ->and($groupTitle)->toContain('target="_blank"')
        ->and($groupTitle)->toContain('rel="noopener noreferrer"')
        ->and($groupTitle)->toContain('<span class="text-gray-500 dark:text-gray-400">(1)</span>');

    $component
        ->assertSee('Орден «За заслуги» III ступеня')
        ->assertSeeHtml('href="'.e($expectedUrl).'"')
        ->assertDontSee('Нагорода:')
        ->assertCanSeeTableRecords([$secondAwardeeEarlier, $secondAwardeeLater, $firstAwardee], inOrder: true);
});

it('registers the decree view page and awardees relation manager', function () {
    expect(DecreeResource::hasPage('view'))->toBeTrue()
        ->and(DecreeResource::getRelations())->toContain(AwardeesRelationManager::class);
});

it('sorts the decrees by date', function () {
    $olderDecree = Decree::factory()->create([
        'number' => '121/2026',
        'date' => '2026-01-05',
        'url' => 'https://example.com/121',
    ]);
    $newerDecree = Decree::factory()->create([
        'number' => '122/2026',
        'date' => '2026-09-09',
        'url' => 'https://example.com/122',
    ]);

    livewire(ListDecrees::class)
        ->sortTable('date', 'asc')
        ->assertCanSeeTableRecords([$olderDecree, $newerDecree], inOrder: true);
});

it('sorts the decree numbers of the same date in the direction of the date sort', function () {
    $lowerNumberDecree = Decree::factory()->create([
        'number' => '997/2026',
        'date' => '2026-10-01',
        'url' => 'https://example.com/997-2026',
    ]);
    $higherNumberDecree = Decree::factory()->create([
        'number' => '1000/2026',
        'date' => '2026-10-01',
        'url' => 'https://example.com/1000-2026',
    ]);

    livewire(ListDecrees::class)
        ->assertCanSeeTableRecords([$higherNumberDecree, $lowerNumberDecree], inOrder: true)
        ->sortTable('date', 'asc')
        ->assertCanSeeTableRecords([$lowerNumberDecree, $higherNumberDecree], inOrder: true)
        ->sortTable('date', 'desc')
        ->assertCanSeeTableRecords([$higherNumberDecree, $lowerNumberDecree], inOrder: true);
});

it('creates a decree from the form', function () {
    $url = 'https://www.president.gov.ua/documents/8752026-61465';

    $decreeMetaParser = Mockery::mock(DecreeMetaParser::class);
    $decreeMetaParser->shouldReceive('getDecreeNumber')
        ->once()
        ->with($url)
        ->andReturn('875/2026');
    $decreeMetaParser->shouldReceive('getDecreeDate')
        ->once()
        ->with($url)
        ->andReturn(CarbonImmutable::parse('2026-09-04'));
    $decreeMetaParser->shouldReceive('isHeroDecree')
        ->once()
        ->with($url)
        ->andReturn(false);

    $decreeMetaParser->shouldReceive('isAmendmentDecree')
        ->once()
        ->with($url)
        ->andReturn(false);

    $this->app->instance(DecreeMetaParser::class, $decreeMetaParser);

    livewire(ListDecrees::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.url', $url)
        ->goToNextWizardStep()
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('decrees', [
        'number' => '875/2026',
        'url' => $url,
        'is_hero' => false,
    ]);
    expect(Decree::query()->where('number', '875/2026')->firstOrFail()->date->toDateString())->toBe('2026-09-04');
});

it('creates a Rada decree and imports its awardees from the wizard', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/1317/98';

    $decreeMetaParser = Mockery::mock(DecreeMetaParser::class);
    $decreeMetaParser->shouldReceive('getDecreeNumber')
        ->once()
        ->with($url)
        ->andReturn('1317/98');
    $decreeMetaParser->shouldReceive('getDecreeDate')
        ->once()
        ->with($url)
        ->andReturn(CarbonImmutable::parse('1998-11-26'));
    $decreeMetaParser->shouldReceive('isHeroDecree')
        ->once()
        ->with($url)
        ->andReturn(true);
    $decreeMetaParser->shouldReceive('isAmendmentDecree')
        ->once()
        ->with($url)
        ->andReturn(false);

    $this->app->instance(DecreeMetaParser::class, $decreeMetaParser);

    $this->mock(DecreeAwardeeImporter::class)
        ->shouldReceive('import')
        ->once()
        ->with(Mockery::on(fn (Decree $decree): bool => $decree->number === '1317/98'))
        ->andReturn(1);

    livewire(ListDecrees::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.url', $url)
        ->goToNextWizardStep()
        ->callMountedAction(['importAwardees' => true])
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('decrees', [
        'number' => '1317/98',
        'url' => $url,
        'is_hero' => true,
        'is_amendment' => false,
    ]);
});

it('creates a Rada decree without importing awardees', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/499/2025';

    $decreeMetaParser = Mockery::mock(DecreeMetaParser::class);
    $decreeMetaParser->shouldReceive('getDecreeNumber')
        ->once()
        ->with($url)
        ->andReturn('499/2025');
    $decreeMetaParser->shouldReceive('getDecreeDate')
        ->once()
        ->with($url)
        ->andReturn(CarbonImmutable::parse('2025-07-19'));
    $decreeMetaParser->shouldReceive('isHeroDecree')
        ->once()
        ->with($url)
        ->andReturn(true);
    $decreeMetaParser->shouldReceive('isAmendmentDecree')
        ->once()
        ->with($url)
        ->andReturn(false);

    $this->app->instance(DecreeMetaParser::class, $decreeMetaParser);
    $this->mock(DecreeAwardeeImporter::class)->shouldNotReceive('import');

    livewire(ListDecrees::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.url', $url)
        ->goToNextWizardStep()
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('decrees', [
        'number' => '499/2025',
        'url' => $url,
        'is_hero' => true,
        'is_amendment' => false,
    ]);
});

it('rolls back Rada decree creation when awardee import fails', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/499/2025';

    $decreeMetaParser = Mockery::mock(DecreeMetaParser::class);
    $decreeMetaParser->shouldReceive('getDecreeNumber')
        ->once()
        ->with($url)
        ->andReturn('499/2025');
    $decreeMetaParser->shouldReceive('getDecreeDate')
        ->once()
        ->with($url)
        ->andReturn(CarbonImmutable::parse('2025-07-19'));
    $decreeMetaParser->shouldReceive('isHeroDecree')
        ->once()
        ->with($url)
        ->andReturn(true);
    $decreeMetaParser->shouldReceive('isAmendmentDecree')
        ->once()
        ->with($url)
        ->andReturn(false);

    $this->app->instance(DecreeMetaParser::class, $decreeMetaParser);

    $this->mock(DecreeAwardeeImporter::class)
        ->shouldReceive('import')
        ->once()
        ->andThrow(new DecreeParseException('Unable to parse Rada awardees.'));

    livewire(ListDecrees::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.url', $url)
        ->goToNextWizardStep()
        ->callMountedAction(['importAwardees' => true])
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title(__('Unable to import awardees and awards'))
                ->body('Unable to parse Rada awardees.')
        );

    $this->assertDatabaseMissing('decrees', [
        'number' => '499/2025',
    ]);
});

it('marks a manually created hero decree', function () {
    $url = 'https://www.president.gov.ua/documents/2642022-42217';

    $decreeMetaParser = Mockery::mock(DecreeMetaParser::class);
    $decreeMetaParser->shouldReceive('getDecreeNumber')
        ->once()
        ->with($url)
        ->andReturn('264/2022');
    $decreeMetaParser->shouldReceive('getDecreeDate')
        ->once()
        ->with($url)
        ->andReturn(CarbonImmutable::parse('2022-04-13'));
    $decreeMetaParser->shouldReceive('isHeroDecree')
        ->once()
        ->with($url)
        ->andReturn(true);

    $decreeMetaParser->shouldReceive('isAmendmentDecree')
        ->once()
        ->with($url)
        ->andReturn(false);

    $this->app->instance(DecreeMetaParser::class, $decreeMetaParser);

    livewire(ListDecrees::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.url', $url)
        ->goToNextWizardStep()
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(Decree::query()->where('number', '264/2022')->sole()->is_hero)->toBeTrue();
});

it('validates decree form fields on create', function () {
    livewire(ListDecrees::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.url', 'not-an-url')
        ->goToNextWizardStep()
        ->assertHasFormErrors([
            'url' => 'url',
        ]);
});

it('does not expose decree editing actions', function () {
    $decree = Decree::factory()->create([
        'number' => '126/2026',
        'date' => '2026-09-11',
        'url' => 'https://example.com/126',
    ]);

    livewire(ListDecrees::class)
        ->assertActionDoesNotExist(TestAction::make('edit')->table($decree));
});

it('counts the awardees of every decree and separates the posthumous ones', function () {
    $decree = Decree::factory()->create();
    Awardee::factory()->count(2)->for($decree, 'decree')->create();
    Awardee::factory()->for($decree, 'decree')->create(['is_posthumous' => true]);

    $decreeWithoutPosthumousAwardees = Decree::factory()->create();
    Awardee::factory()->for($decreeWithoutPosthumousAwardees, 'decree')->create();

    livewire(ListDecrees::class)
        ->assertTableColumnStateSet('awardees_count', 3, $decree)
        ->assertTableColumnFormattedStateSet('awardees_count', '3 (1 посмертно)', $decree)
        ->assertTableColumnFormattedStateSet('awardees_count', 1, $decreeWithoutPosthumousAwardees);
});

it('marks the hero decrees with a star next to the number', function () {
    $heroDecrees = Decree::factory()->createMany([
        [
            'number' => '264/2022',
            'date' => '2022-04-13',
            'is_hero' => true,
        ],
        [
            'number' => '367/2022',
            'date' => '2022-05-27',
            'is_hero' => true,
        ],
    ]);

    $tableHtml = livewire(ListDecrees::class)->html();

    foreach ($heroDecrees as $heroDecree) {
        expect(decreeNumberCellHtml($tableHtml, $heroDecree))->toContain(starIconPath());
    }
});

it('does not mark the state award decrees with a star', function () {
    $heroDecrees = Decree::factory()->count(2)->create(['is_hero' => true]);

    $awardDecrees = Decree::factory()->createMany([
        [
            'number' => '875/2026',
            'date' => '2026-09-04',
            'is_hero' => false,
        ],
        [
            'number' => '876/2026',
            'date' => '2026-09-05',
            'is_hero' => false,
        ],
    ]);

    $tableHtml = livewire(ListDecrees::class)->html();

    foreach ($awardDecrees as $awardDecree) {
        expect(decreeNumberCellHtml($tableHtml, $awardDecree))->not->toContain('<svg');
    }

    // The star is rendered for the hero decrees only, one per hero decree.
    expect(substr_count($tableHtml, starIconPath()))->toBe($heroDecrees->count());
});

it('filters the decrees that confer the Hero of Ukraine title', function () {
    $heroDecree = Decree::factory()->create(['is_hero' => true]);
    $awardDecree = Decree::factory()->create(['is_hero' => false]);

    livewire(ListDecrees::class)
        ->filterTable('is_hero', true)
        ->assertCanSeeTableRecords([$heroDecree])
        ->assertCanNotSeeTableRecords([$awardDecree])
        ->filterTable('is_hero', false)
        ->assertCanSeeTableRecords([$awardDecree])
        ->assertCanNotSeeTableRecords([$heroDecree]);
});

it('filters the decrees by the type of the state award they confer', function () {
    $orderDecree = Decree::factory()->create();
    $medalDecree = Decree::factory()->create();

    $orderAward = Award::factory()->create(['type' => AwardType::Order]);
    $medalAward = Award::factory()->create(['type' => AwardType::Medal]);

    Awardee::factory()->for($orderDecree, 'decree')->for($orderAward, 'award')->create();
    Awardee::factory()->for($medalDecree, 'decree')->for($medalAward, 'award')->create();

    livewire(ListDecrees::class)
        ->filterTable('award_type', [AwardType::Order->value])
        ->assertCanSeeTableRecords([$orderDecree])
        ->assertCanNotSeeTableRecords([$medalDecree])
        ->filterTable('award_type', [AwardType::Order->value, AwardType::Medal->value])
        ->assertCanSeeTableRecords([$orderDecree, $medalDecree]);
});

it('offers the awardee import action for every decree', function () {
    $decree = Decree::factory()->create();

    livewire(ListDecrees::class)
        ->assertActionExists(TestAction::make('importAwardees')->table($decree))
        ->assertActionHasLabel(TestAction::make('importAwardees')->table($decree), 'Імпортувати нагороджених і нагороди');
});

it('offers the manual decrees sync action', function () {
    livewire(ListDecrees::class)
        ->assertActionExists(TestAction::make('syncDecrees'))
        ->assertActionHasLabel(TestAction::make('syncDecrees'), __('President of Ukraine website'));
});

it('offers the Rada decrees sync action', function () {
    livewire(ListDecrees::class)
        ->assertActionExists(TestAction::make('syncRadaDecrees'))
        ->assertActionHasLabel(TestAction::make('syncRadaDecrees'), __('Verkhovna Rada of Ukraine website'));
});

it('runs Rada decree synchronization from the header action', function () {
    $this->mock(RadaAwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->once()
        ->with(1998, 2000)
        ->andReturn([
            'added' => 2,
            'awardees' => 174,
            'skipped' => 0,
            'noText' => 0,
            'failedLists' => 0,
            'failedDownloads' => 0,
            'zeroAwardees' => 0,
        ]);

    livewire(ListDecrees::class)
        ->callAction(TestAction::make('syncRadaDecrees'), [
            'from' => '1998',
            'to' => '2000',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified(
            Notification::make()
                ->success()
                ->title(__('Rada synchronization completed'))
                ->body(__('Rada synchronization statistics: :added, :awardees, :skipped, :noText, :failedLists, :failedDownloads, :zeroAwardees', [
                    'added' => __('New decrees: :count', ['count' => 2]),
                    'awardees' => __('Imported awardees: :count', ['count' => 174]),
                    'skipped' => __('Decrees skipped: :count', ['count' => 0]),
                    'noText' => __('Decrees without text: :count', ['count' => 0]),
                    'failedLists' => __('Failed decree searches: :count', ['count' => 0]),
                    'failedDownloads' => __('Failed decree downloads: :count', ['count' => 0]),
                    'zeroAwardees' => __('Decrees stored without awardees: :count', ['count' => 0]),
                ])),
        );
});

it('warns about partial Rada synchronization errors', function () {
    $this->mock(RadaAwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->once()
        ->with(1998, 2000)
        ->andReturn([
            'added' => 1,
            'awardees' => 35,
            'skipped' => 2,
            'noText' => 3,
            'failedLists' => 1,
            'failedDownloads' => 4,
            'zeroAwardees' => 1,
        ]);

    livewire(ListDecrees::class)
        ->callAction(TestAction::make('syncRadaDecrees'), [
            'from' => '1998',
            'to' => '2000',
        ])
        ->assertNotified(
            Notification::make()
                ->warning()
                ->title(__('Rada synchronization completed with errors'))
                ->body(__('Rada synchronization statistics: :added, :awardees, :skipped, :noText, :failedLists, :failedDownloads, :zeroAwardees', [
                    'added' => __('New decrees: :count', ['count' => 1]),
                    'awardees' => __('Imported awardees: :count', ['count' => 35]),
                    'skipped' => __('Decrees skipped: :count', ['count' => 2]),
                    'noText' => __('Decrees without text: :count', ['count' => 3]),
                    'failedLists' => __('Failed decree searches: :count', ['count' => 1]),
                    'failedDownloads' => __('Failed decree downloads: :count', ['count' => 4]),
                    'zeroAwardees' => __('Decrees stored without awardees: :count', ['count' => 1]),
                ]))
        );
});

it('reports Rada synchronization failure', function () {
    $this->mock(RadaAwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->once()
        ->with(1998, 2000)
        ->andThrow(new DecreeParseException('Unable to read every Rada decree list.'));

    livewire(ListDecrees::class)
        ->callAction(TestAction::make('syncRadaDecrees'), [
            'from' => '1998',
            'to' => '2000',
        ])
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title(__('Unable to synchronize Rada decrees'))
                ->body('Unable to read every Rada decree list.')
        );
});

it('rejects a reversed Rada synchronization period', function () {
    $this->mock(RadaAwardDecreeSynchronizer::class)->shouldNotReceive('sync');

    livewire(ListDecrees::class)
        ->callAction(TestAction::make('syncRadaDecrees'), [
            'from' => '2000',
            'to' => '1998',
        ])
        ->assertHasFormErrors([
            'to' => 'gte',
        ]);
});

it('runs decree synchronization from the header action', function () {
    $this->mock(AwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->once()
        ->andReturn([
            'added' => 2,
            'awardees' => 174,
            'amendments' => 0,
            'skipped' => 0,
            'failedSearches' => 0,
        ]);

    livewire(ListDecrees::class)
        ->callAction(TestAction::make('syncDecrees'))
        ->assertNotified(
            Notification::make()
                ->success()
                ->title(__('Synchronization completed'))
                ->body(__('New decrees: :added, Imported awardees: :awardees, Linked amendments: :amendments, Skipped decrees: :skipped, Failed searches: :failedSearches', [
                    'added' => 2,
                    'awardees' => 174,
                    'amendments' => 0,
                    'skipped' => 0,
                    'failedSearches' => 0,
                ])),
        );
});

it('warns about the searches it has failed to read during the manual sync', function () {
    $this->mock(AwardDecreeSynchronizer::class)
        ->shouldReceive('sync')
        ->once()
        ->andReturn([
            'added' => 2,
            'awardees' => 174,
            'amendments' => 0,
            'skipped' => 0,
            'failedSearches' => 2,
        ]);

    livewire(ListDecrees::class)
        ->callAction(TestAction::make('syncDecrees'))
        ->assertNotified(
            Notification::make()
                ->warning()
                ->title(__('Synchronization completed with errors'))
                ->body(__('New decrees: :added, Imported awardees: :awardees, Linked amendments: :amendments, Skipped decrees: :skipped, Failed searches: :failedSearches', [
                    'added' => 2,
                    'awardees' => 174,
                    'amendments' => 0,
                    'skipped' => 0,
                    'failedSearches' => 2,
                ])),
        );
});

it('imports the awardees of the decree from the table action', function () {
    $decree = Decree::factory()->create();

    $this->mock(DecreeAwardeeImporter::class)
        ->shouldReceive('import')
        ->once()
        ->with(Mockery::on(fn (Decree $record): bool => $record->getKey() === $decree->getKey()))
        ->andReturn(174);

    livewire(ListDecrees::class)
        ->callAction(TestAction::make('importAwardees')->table($decree))
        ->assertNotified(
            Notification::make()
                ->success()
                ->title('Нагороджених і нагороди імпортовано')
                ->body('Імпортовано нагороджених: 174'),
        );
});

it('notifies when the awardees of the decree cannot be imported', function () {
    $decree = Decree::factory()->create();

    $this->mock(DecreeAwardeeImporter::class)
        ->shouldReceive('import')
        ->once()
        ->andThrow(new DecreeParseException('Decree is not about state awards.'));

    livewire(ListDecrees::class)
        ->callAction(TestAction::make('importAwardees')->table($decree))
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title('Не вдалося імпортувати нагороджених і нагороди')
                ->body('Decree is not about state awards.'),
        );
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

it('uses the Rada host and URL for a parliament decree source action', function () {
    $decree = Decree::factory()->create([
        'number' => '1317/98',
        'url' => 'https://zakon.rada.gov.ua/laws/show/1317/98',
    ]);

    livewire(ListDecrees::class)
        ->assertActionExists(TestAction::make('source')->table($decree))
        ->assertActionHasLabel(TestAction::make('source')->table($decree), 'zakon.rada.gov.ua')
        ->assertActionHasUrl(TestAction::make('source')->table($decree), 'https://zakon.rada.gov.ua/laws/show/1317/98');
});
/**
 * Extract the markup of the number cell of the given decree row from the rendered decrees table.
 */
function decreeNumberCellHtml(string $tableHtml, Decree $decree): string
{
    $cellStart = strpos($tableHtml, ".table.record.{$decree->getKey()}.column.number");

    expect($cellStart)->not->toBeFalse("The number cell of the decree {$decree->number} was not rendered.");

    return Str::before(substr($tableHtml, $cellStart), '</td>');
}

/**
 * Get the SVG path of the star icon the decrees table marks the hero decrees with.
 */
function starIconPath(): string
{
    $starIcon = svg(Heroicon::Star->getIconForSize(IconSize::Small))->toHtml();

    preg_match('/\sd="([^"]+)"/', $starIcon, $matches);

    expect($matches)->toHaveKey(1);

    return $matches[1];
}

/**
 * Get the SVG path of the pencil icon the decrees table marks the amending decrees with.
 */
function pencilIconPath(): string
{
    $pencilIcon = svg(Heroicon::OutlinedPencilSquare->getIconForSize(IconSize::Small))->toHtml();

    preg_match('/\sd="([^"]+)"/', $pencilIcon, $matches);

    expect($matches)->toHaveKey(1);

    return $matches[1];
}

it('filters the decrees that amend other decrees', function () {
    $amendment = Decree::factory()->create(['is_amendment' => true]);
    $awarding = Decree::factory()->create(['is_amendment' => false]);

    livewire(ListDecrees::class)
        ->filterTable('is_amendment', true)
        ->assertCanSeeTableRecords([$amendment])
        ->assertCanNotSeeTableRecords([$awarding]);
});

it('offers the amendments action for an amendment decree only', function () {
    $amendment = Decree::factory()->create(['is_amendment' => true]);
    $awarding = Decree::factory()->create();

    livewire(ListDecrees::class)
        ->assertActionExists(TestAction::make('amendments')->table($amendment))
        ->assertActionHidden(TestAction::make('amendments')->table($awarding));
});

it('hides the awardee import for an amendment decree', function () {
    $amendment = Decree::factory()->create(['is_amendment' => true]);

    livewire(ListDecrees::class)
        ->assertActionHidden(TestAction::make('importAwardees')->table($amendment));
});

it('hides the awardee import for a decree whose amendments are applied', function () {
    $amended = Decree::factory()->create();
    $amending = Decree::factory()->create(['is_amendment' => true]);

    DecreeAmendment::factory()
        ->for($amending, 'amendingDecree')
        ->applied()
        ->create([
            'amended_decree_id' => $amended->getKey(),
            'amended_number' => $amended->number,
            'amended_date' => $amended->date->toDateString(),
        ]);

    livewire(ListDecrees::class)
        ->assertActionHidden(TestAction::make('importAwardees')->table($amended))
        ->assertActionExists(TestAction::make('toggleAmendmentsApplied')->table($amended));
});

it('marks the amendments of the decree as applied and builds the note', function () {
    $amended = Decree::factory()->create();
    $amending = Decree::factory()->create(['number' => '288/2026', 'date' => '2026-03-30', 'is_amendment' => true]);

    DecreeAmendment::factory()
        ->for($amending, 'amendingDecree')
        ->create([
            'amended_decree_id' => $amended->getKey(),
            'amended_number' => $amended->number,
            'amended_date' => $amended->date->toDateString(),
        ]);

    expect($amended->fresh()?->amendment_note)->toBeNull();

    livewire(ListDecrees::class)
        ->callAction(TestAction::make('toggleAmendmentsApplied')->table($amended))
        ->assertNotified('Зміни позначено як застосовані');

    expect($amended->amendmentReferences()->sole()->applied_at)->not->toBeNull()
        ->and($amended->fresh()?->amendment_note)->toContain('№ 288/2026');
});

it('links the amendments of a manually created amending decree', function () {
    $url = 'https://www.president.gov.ua/documents/2882026-59033';

    $decreeMetaParser = Mockery::mock(DecreeMetaParser::class);
    $decreeMetaParser->shouldReceive('getDecreeNumber')
        ->once()
        ->with($url)
        ->andReturn('288/2026');
    $decreeMetaParser->shouldReceive('getDecreeDate')
        ->once()
        ->with($url)
        ->andReturn(CarbonImmutable::parse('2026-03-30'));
    $decreeMetaParser->shouldReceive('isHeroDecree')
        ->once()
        ->with($url)
        ->andReturn(false);
    $decreeMetaParser->shouldReceive('isAmendmentDecree')
        ->once()
        ->with($url)
        ->andReturn(true);

    $this->app->instance(DecreeMetaParser::class, $decreeMetaParser);

    $this->mock(DecreeAmendmentImporterContract::class)
        ->shouldReceive('import')
        ->once()
        ->andReturn(101);

    livewire(ListDecrees::class)
        ->mountAction(CreateAction::class)
        ->set('mountedActions.0.data.url', $url)
        ->goToNextWizardStep()
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Зміни пов\'язано');

    expect(Decree::query()->where('number', '288/2026')->sole()->is_amendment)->toBeTrue();
});
it('lists the targets of the amendment in the action modal', function () {
    $amending = Decree::factory()->create(['number' => '288/2026', 'is_amendment' => true]);
    $target = Decree::factory()->create(['number' => '79/2022', 'date' => '2022-02-28']);

    DecreeAmendment::factory()
        ->for($amending, 'amendingDecree')
        ->create([
            'amended_decree_id' => $target->getKey(),
            'amended_number' => '79/2022',
            'amended_date' => '2022-02-28',
            'positions_count' => 3,
        ]);

    $html = view('filament.tables.columns.decree-amendments', ['decree' => $amending])->render();
    expect($html)->toContain('79/2022')
        ->toContain('Позицій: 3')
        ->toContain('Очікує');
});
it('links the amended decree to the decree list filtered by its number', function () {
    $amending = Decree::factory()->create(['number' => '288/2026', 'is_amendment' => true]);
    $target = Decree::factory()->create(['number' => '79/2022', 'date' => '2022-02-28']);
    DecreeAmendment::factory()
        ->for($amending, 'amendingDecree')
        ->create([
            'amended_decree_id' => $target->getKey(),
            'amended_number' => '79/2022',
            'amended_date' => '2022-02-28',
        ]);
    $html = urldecode(view('filament.tables.columns.decree-amendments', ['decree' => $amending])->render());
    expect($html)
        ->toContain('/admin/decrees?search=79/2022')
        ->not->toContain('/admin/awardees');
});

it('marks an amending decree in the awardees column instead of a count', function () {
    $amendment = Decree::factory()->create(['is_amendment' => true]);
    $awarding = Decree::factory()->create();
    Awardee::factory()->for($awarding, 'decree')->create();

    livewire(ListDecrees::class)
        ->assertTableColumnDoesNotExist('is_amendment')
        ->assertTableColumnFormattedStateSet('awardees_count', '—', $amendment)
        ->assertTableColumnFormattedStateSet('awardees_count', '1', $awarding);
});

it('labels the amendment filter as the decrees with amendments', function () {
    livewire(ListDecrees::class)
        ->filterTable('is_amendment', true)
        ->assertSee('Укази зі змінами');
});

it('marks an amending decree with a pencil next to the number', function () {
    $amendment = Decree::factory()->create(['number' => '288/2026', 'is_amendment' => true]);
    $awarding = Decree::factory()->create(['number' => '875/2026']);

    $tableHtml = livewire(ListDecrees::class)->html();

    expect(decreeNumberCellHtml($tableHtml, $amendment))->toContain(pencilIconPath())
        ->and(decreeNumberCellHtml($tableHtml, $awarding))->not->toContain(pencilIconPath());
});

it('marks a hero decree with a star and not with a pencil', function () {
    $heroDecree = Decree::factory()->create(['number' => '264/2022', 'is_hero' => true]);

    expect(decreeNumberCellHtml(livewire(ListDecrees::class)->html(), $heroDecree))
        ->toContain(starIconPath())
        ->not->toContain(pencilIconPath());
});

it('does not offer deleting a decree that still has awardees', function () {
    $decree = Decree::factory()->create(['number' => '875/2026']);
    Awardee::factory()->for($decree, 'decree')->create();

    livewire(ListDecrees::class)
        ->assertCanSeeTableRecords([$decree])
        ->assertActionHidden(TestAction::make('delete')->table($decree));

    expect(Decree::query()->whereKey($decree->getKey())->exists())->toBeTrue();
});

it('deletes a decree that has no awardees', function () {
    $decree = Decree::factory()->create(['number' => '288/2026', 'is_amendment' => true]);

    livewire(ListDecrees::class)
        ->callAction(TestAction::make('delete')->table($decree));

    expect(Decree::query()->whereKey($decree->getKey())->exists())->toBeFalse();
});

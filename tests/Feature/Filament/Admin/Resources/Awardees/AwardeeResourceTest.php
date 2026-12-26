<?php

use App\Ai\Agents\ArticleAbstractWriter;
use App\Ai\Agents\ArticleIdentityClassifier;
use App\Enums\AwardType;
use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Admin\Resources\Awardees\Pages\CreateAwardee;
use App\Filament\Admin\Resources\Awardees\Pages\EditAwardee;
use App\Filament\Admin\Resources\Awardees\Pages\ListAwardees;
use App\Filament\Admin\Resources\Profiles\ProfileResource;
use App\Filament\User\Resources\Awardees\AwardeeResource as UserAwardeeResource;
use App\Jobs\CreateProfilesFromWikipediaJob;
use App\Jobs\InflectAwardeeNamesJob;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use App\Models\Profile;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create());
});

it('renders the awardees list page', function () {
    $firstAwardee = Awardee::factory()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'rank' => 'капітан',
    ]);
    $secondAwardee = Awardee::factory()->create([
        'full_name' => 'Петренко Петро Петрович',
        'rank' => 'майор',
    ]);
    $awardees = Awardee::query()->whereKey([$firstAwardee->getKey(), $secondAwardee->getKey()])->get();

    livewire(ListAwardees::class)
        ->assertOk()
        ->assertActionHasLabel(CreateAction::class, 'Додати нагородженого')
        ->assertCanSeeTableRecords($awardees);
});

it('marks awardees that have a profile with a prefix icon', function () {
    $profile = Profile::factory()->create([
        'title' => 'Непублікований профіль',
        'is_published' => false,
    ]);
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

it('offers the nominative names filling action', function () {
    livewire(ListAwardees::class)
        ->assertActionExists(TestAction::make('fillNominativeNames')->table()->bulk())
        ->assertActionHasLabel(TestAction::make('fillNominativeNames')->table()->bulk(), __('Fill nominative names'));
});

it('offers a link to the awardee public view', function () {
    $awardee = Awardee::factory()->create();

    livewire(ListAwardees::class)
        ->assertActionExists(TestAction::make('viewInUserPanel')->table($awardee))
        ->assertActionHasLabel(TestAction::make('viewInUserPanel')->table($awardee), __('View'))
        ->assertActionHasUrl(
            TestAction::make('viewInUserPanel')->table($awardee),
            UserAwardeeResource::getUrl('view', ['record' => $awardee], panel: 'user'),
        );
});

it('offers the profile creation bulk action', function () {
    livewire(ListAwardees::class)
        ->assertActionExists(TestAction::make('createProfilesFromWikipedia')->table()->bulk())
        ->assertActionHasLabel(TestAction::make('createProfilesFromWikipedia')->table()->bulk(), __('Create profiles from Wikipedia'));
});

it('lists awards with their decree numbers in the table', function () {
    $decree = Decree::factory()->create(['number' => '123/2026']);
    $award = Award::factory()->create(['name' => 'Герой України']);

    $decree->awardees()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'rank' => 'капітан',
        'award_id' => $award->getKey(),
    ]);

    livewire(ListAwardees::class)
        ->assertOk()
        ->assertSee('Герой України')
        ->assertSee('123/2026');
});

it('filters awardees by rank', function () {
    $captain = Awardee::factory()->create(['rank' => 'капітан']);
    $major = Awardee::factory()->create(['rank' => 'майор']);

    livewire(ListAwardees::class)
        ->filterTable('rank', 'капітан')
        ->assertCanSeeTableRecords([$captain])
        ->assertCanNotSeeTableRecords([$major]);
});

it('offers the distinct ranks of the awardees as rank filter options', function () {
    Awardee::factory()->create(['rank' => 'майор']);
    Awardee::factory()->create(['rank' => 'капітан']);
    Awardee::factory()->create(['rank' => 'капітан']);

    livewire(ListAwardees::class)
        ->assertTableFilterExists('rank', fn (SelectFilter $filter): bool => $filter->getOptions() === [
            'капітан' => 'капітан',
            'майор' => 'майор',
        ]);
});

it('shortens the rank filter label while keeping the full rank as the option value', function () {
    $rank = str_repeat('радника ', 40); // 320 characters
    Awardee::factory()->create(['rank' => $rank]);

    livewire(ListAwardees::class)
        ->assertTableFilterExists('rank', fn (SelectFilter $filter): bool => $filter->getOptions() === [
            $rank => Str::limit($rank, 60),
        ]);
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

it('filters awardees by award', function () {
    $heroAward = Award::factory()->create(['name' => 'Герой України']);
    $orderAward = Award::factory()->create(['name' => 'Орден Богдана Хмельницького']);

    $heroAwardee = Awardee::factory()->for($heroAward, 'award')->create();
    $orderAwardee = Awardee::factory()->for($orderAward, 'award')->create();

    livewire(ListAwardees::class)
        ->filterTable('award', $heroAward->getKey())
        ->assertCanSeeTableRecords([$heroAwardee])
        ->assertCanNotSeeTableRecords([$orderAwardee]);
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
        ->filterTable('award', $currentAward->getKey())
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
        ->filterTable('award', $historicalAward->getKey())
        ->assertCanSeeTableRecords([$historicalAwardee])
        ->assertCanNotSeeTableRecords([$currentAwardee, $siblingAwardee]);
});

it('filters awardees by decree number', function () {
    $firstDecree = Decree::factory()->create(['number' => '123/2026']);
    $secondDecree = Decree::factory()->create(['number' => '456/2026']);

    $firstAwardee = Awardee::factory()->for($firstDecree, 'decree')->create();
    $secondAwardee = Awardee::factory()->for($secondDecree, 'decree')->create();

    livewire(ListAwardees::class)
        ->filterTable('decree', $firstDecree->getKey())
        ->assertCanSeeTableRecords([$firstAwardee])
        ->assertCanNotSeeTableRecords([$secondAwardee]);
});

it('filters awardees by the year of the award', function () {
    $firstDecree = Decree::factory()->create(['date' => '2024-05-10']);
    $secondDecree = Decree::factory()->create(['date' => '2025-11-14']);
    $thirdDecree = Decree::factory()->create(['date' => '2023-01-01']);

    $firstAwardee = Awardee::factory()->for($firstDecree, 'decree')->create();
    $secondAwardee = Awardee::factory()->for($secondDecree, 'decree')->create();
    $thirdAwardee = Awardee::factory()->for($thirdDecree, 'decree')->create();

    livewire(ListAwardees::class)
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
        ->assertTableFilterExists('decree_year', fn (SelectFilter $filter): bool => $filter->getOptions() === [
            '2025' => '2025',
            '2024' => '2024',
        ]);
});

it('creates an awardee from the form', function () {
    $decree = Decree::factory()->create(['number' => '123/2026']);
    $award = Award::factory()->create(['name' => 'Герой України']);

    livewire(CreateAwardee::class)
        ->fillForm([
            'full_name' => 'Сидоренко Сидір Сидорович',
            'full_name_nominative' => 'Сидоренко Сидір Сидорович',
            'rank' => 'полковник',
            'decree_id' => $decree->getKey(),
            'award_id' => $award->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('awardees', [
        'full_name' => 'Сидоренко Сидір Сидорович',
        'full_name_nominative' => 'Сидоренко Сидір Сидорович',
        'rank' => 'полковник',
        'decree_id' => $decree->getKey(),
        'award_id' => $award->getKey(),
    ]);
});

it('accepts a rank longer than the former 255-character limit', function () {
    $decree = Decree::factory()->create(['number' => '123/2026']);
    $award = Award::factory()->create(['name' => 'Герой України']);
    $rank = str_repeat('радника ', 40); // 320 characters

    livewire(CreateAwardee::class)
        ->fillForm([
            'full_name' => 'Сидоренко Сидір Сидорович',
            'rank' => $rank,
            'decree_id' => $decree->getKey(),
            'award_id' => $award->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Awardee::query()->sole()->rank)->toBe($rank);
});

it('validates awardee form fields on create', function () {
    livewire(CreateAwardee::class)
        ->fillForm([
            'full_name' => null,
            'rank' => null,
            'decree_id' => null,
            'award_id' => null,
        ])
        ->call('create')
        ->assertHasFormErrors([
            'full_name' => 'required',
            'rank' => 'required',
            'decree_id' => 'required',
            'award_id' => 'required',
        ]);
});

it('registers the edit and create pages', function () {
    $awardee = Awardee::factory()->create();

    expect(AwardeeResource::hasPage('create'))->toBeTrue()
        ->and(AwardeeResource::hasPage('edit'))->toBeTrue();

    $this->get(AwardeeResource::getUrl('edit', ['record' => $awardee]))->assertOk();
});

it('edits an awardee from the edit page', function () {
    $originalDecree = Decree::factory()->create();
    $originalAward = Award::factory()->create(['name' => 'Герой України']);
    $newAward = Award::factory()->create(['name' => 'Орден Богдана Хмельницького']);

    $awardee = Awardee::factory()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'full_name_nominative' => 'Іваненко Іван Іванович',
        'rank' => 'капітан',
        'decree_id' => $originalDecree->getKey(),
        'award_id' => $originalAward->getKey(),
        'is_posthumous' => false,
        'is_deprived' => false,
    ]);

    livewire(EditAwardee::class, ['record' => $awardee->getRouteKey()])
        ->fillForm([
            'full_name' => 'Іваненко Іван Петрович',
            'full_name_nominative' => 'Іваненко Іван Петрович',
            'rank' => 'майор',
            'award_id' => $newAward->getKey(),
            'is_posthumous' => true,
            'is_deprived' => true,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $awardee->refresh();

    expect($awardee->full_name)->toBe('Іваненко Іван Петрович')
        ->and($awardee->full_name_nominative)->toBe('Іваненко Іван Петрович')
        ->and($awardee->rank)->toBe('майор')
        ->and($awardee->award_id)->toBe($newAward->getKey())
        ->and($awardee->decree_id)->toBe($originalDecree->getKey())
        ->and($awardee->is_posthumous)->toBeTrue()
        ->and($awardee->is_deprived)->toBeTrue();
});

it('shows the edit page heading in the correct grammatical case', function () {
    $awardee = Awardee::factory()->create();

    $this->get(AwardeeResource::getUrl('edit', ['record' => $awardee]))
        ->assertOk()
        ->assertSee('Змінити інформацію про нагородженого');
});

it('shows the create page heading in the correct grammatical case', function () {
    $this->get(AwardeeResource::getUrl('create'))
        ->assertOk()
        ->assertSee('Додати нагородженого');
});

it('shows the decree source link under the decree field on the edit page', function () {
    $url = 'https://www.president.gov.ua/documents/8752026-61465';
    $decree = Decree::factory()->create(compact('url'));
    $awardee = Awardee::factory()->for($decree, 'decree')->create();

    $this->get(AwardeeResource::getUrl('edit', ['record' => $awardee]))
        ->assertOk()
        ->assertSee(Uri::of($url)->host())
        ->assertSee('href="'.$url.'"', escape: false);
});

it('queues the nominative names filling for the selected awardees', function () {
    Queue::fake([InflectAwardeeNamesJob::class]);

    $firstAwardee = Awardee::factory()->create([
        'full_name' => 'Іваненка Івана Івановича',
        'full_name_nominative' => null,
    ]);
    $secondAwardee = Awardee::factory()->create([
        'full_name' => 'Петренка Петра Петровича',
        'full_name_nominative' => null,
    ]);
    $alreadyFilledAwardee = Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
        'full_name_nominative' => 'Шевченко Тарас Григорович',
    ]);

    livewire(ListAwardees::class)
        ->selectTableRecords([$firstAwardee, $secondAwardee, $alreadyFilledAwardee])
        ->callAction(TestAction::make('fillNominativeNames')->table()->bulk())
        ->assertNotified(
            Notification::make()
                ->success()
                ->title('Обробку розпочато')
                ->body('ПІБ у називному відмінку буде згенеровано у фоновому режимі.'),
        );

    Queue::assertPushed(InflectAwardeeNamesJob::class, function (InflectAwardeeNamesJob $job) use ($firstAwardee, $secondAwardee, $alreadyFilledAwardee): bool {
        $dispatchedAwardeeIds = $job->awardeeIds;
        $selectedAwardeeIds = [$firstAwardee->getKey(), $secondAwardee->getKey(), $alreadyFilledAwardee->getKey()];

        sort($dispatchedAwardeeIds);
        sort($selectedAwardeeIds);

        return $dispatchedAwardeeIds === $selectedAwardeeIds;
    });
});

it('queues the profile creation for the selected awardees', function () {
    Queue::fake([CreateProfilesFromWikipediaJob::class]);

    $firstAwardee = Awardee::factory()->create();
    $secondAwardee = Awardee::factory()->create();

    livewire(ListAwardees::class)
        ->selectTableRecords([$firstAwardee, $secondAwardee])
        ->callAction(TestAction::make('createProfilesFromWikipedia')->table()->bulk())
        ->assertNotified(
            Notification::make()
                ->success()
                ->title(__('Process started'))
                ->body(__('Profiles are being created in the background. You will receive a notification with the results.')),
        );

    Queue::assertPushed(CreateProfilesFromWikipediaJob::class, function (CreateProfilesFromWikipediaJob $job) use ($firstAwardee, $secondAwardee): bool {
        $dispatchedAwardeeIds = $job->awardeeIds;
        $selectedAwardeeIds = [$firstAwardee->getKey(), $secondAwardee->getKey()];

        sort($dispatchedAwardeeIds);
        sort($selectedAwardeeIds);

        return $dispatchedAwardeeIds === $selectedAwardeeIds
            && $job->userId === auth()->id();
    });
});

it('creates a profile from Wikipedia with the table row action', function () {
    fakeWikipediaArticle(
        'Шевченко Тарас Григорович',
        'Шевченко Тарас Григорович — український поет.',
        'https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg',
    );
    ArticleAbstractWriter::fake([['abstract' => 'Тарас Шевченко — український поет.']]);
    ArticleIdentityClassifier::fake([['matches' => true, 'reason' => 'Збігається ПІБ.']]);

    $awardee = Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
        'full_name_nominative' => 'Шевченко Тарас Григорович',
    ]);

    livewire(ListAwardees::class)
        ->callAction(TestAction::make('createProfileFromWikipedia')->table($awardee), data: [
            'wiki_title' => 'Шевченко Тарас Григорович',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified(
            Notification::make()
                ->success()
                ->title(__('Profile created'))
                ->body(__('The profile ":title" was created and linked to the awardee.', ['title' => 'Шевченко Тарас Григорович'])),
        );

    $profile = Profile::query()->sole();

    expect($profile->title)->toBe('Шевченко Тарас Григорович')
        ->and($profile->bio)->toBe('Тарас Шевченко — український поет.')
        ->and($profile->photo)->toBe('https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg')
        ->and($profile->wikipedia_url)->toBe('https://uk.wikipedia.org/wiki/'.rawurlencode('Шевченко_Тарас_Григорович'))
        ->and($profile->is_ai_generated)->toBeTrue()
        ->and($awardee->fresh()->profile?->is($profile))->toBeTrue();
});

it('rejects a Wikipedia article that describes another person in the table row action', function () {
    fakeWikipediaArticle('Іваненко Іван Іванович', 'Іваненко Іван Іванович — український футболіст.');
    ArticleAbstractWriter::fake([['abstract' => 'Іван Іваненко — український футболіст.']]);
    ArticleIdentityClassifier::fake([['matches' => false, 'reason' => 'Інша сфера діяльності.']]);

    $awardee = Awardee::factory()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'full_name_nominative' => 'Іваненко Іван Іванович',
    ]);

    livewire(ListAwardees::class)
        ->callAction(TestAction::make('createProfileFromWikipedia')->table($awardee), data: [
            'wiki_title' => 'Іваненко Іван Іванович',
        ])
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title(__('The article does not describe this awardee'))
                ->body('Інша сфера діяльності.'),
        );

    expect(Profile::query()->count())->toBe(0)
        ->and($awardee->fresh()->profile)->toBeNull();
});
it('deletes an awardee from the table', function () {
    $awardee = Awardee::factory()->create();

    livewire(ListAwardees::class)
        ->callAction(TestAction::make('delete')->table($awardee));

    expect(Awardee::query()->whereKey($awardee->getKey())->exists())->toBeFalse();
});

it('changes the award of the selected awardees in bulk', function () {
    $heroAward = Award::factory()->create(['name' => 'Герой України']);
    $orderAward = Award::factory()->create(['name' => 'Орден Богдана Хмельницького']);

    $firstAwardee = Awardee::factory()->for($heroAward, 'award')->create();
    $secondAwardee = Awardee::factory()->for($heroAward, 'award')->create();
    $unselectedAwardee = Awardee::factory()->for($heroAward, 'award')->create();

    livewire(ListAwardees::class)
        ->selectTableRecords([$firstAwardee, $secondAwardee])
        ->callAction(
            TestAction::make('changeAward')->table()->bulk(),
            data: ['award_id' => $orderAward->getKey()],
        )
        ->assertHasNoFormErrors()
        ->assertNotified(
            Notification::make()
                ->success()
                ->title('Нагороду змінено')
                ->body('Нагороджених прив\'язано до «Орден Богдана Хмельницького». Оновлено нагороджених: 2'),
        );

    expect($firstAwardee->refresh()->award_id)->toBe($orderAward->getKey())
        ->and($secondAwardee->refresh()->award_id)->toBe($orderAward->getKey())
        ->and($unselectedAwardee->refresh()->award_id)->toBe($heroAward->getKey());
});

it('offers the award choice when changing the award of the selected awardees', function () {
    $heroAward = Award::factory()->create(['name' => 'Герой України']);
    $orderAward = Award::factory()->create(['name' => 'Орден Богдана Хмельницького']);
    $awardee = Awardee::factory()->for($heroAward, 'award')->create();

    livewire(ListAwardees::class)
        ->selectTableRecords([$awardee])
        ->callAction(
            TestAction::make('changeAward')->table()->bulk(),
            data: ['award_id' => $heroAward->getKey()],
        )
        ->assertHasNoFormErrors()
        ->callAction(
            TestAction::make('changeAward')->table()->bulk(),
            data: ['award_id' => $orderAward->getKey()],
        )
        ->assertHasNoFormErrors();

    expect($awardee->refresh()->award_id)->toBe($orderAward->getKey());
});

it('requires an award to change the award of the selected awardees', function () {
    $heroAward = Award::factory()->create(['name' => 'Герой України']);
    $awardee = Awardee::factory()->for($heroAward, 'award')->create();

    livewire(ListAwardees::class)
        ->selectTableRecords([$awardee])
        ->callAction(TestAction::make('changeAward')->table()->bulk())
        ->assertHasFormErrors([
            'award_id' => 'required',
        ]);

    expect($awardee->refresh()->award_id)->toBe($heroAward->getKey());
});

it('rejects a rank longer than the 500-character column', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    livewire(CreateAwardee::class)
        ->fillForm([
            'full_name' => 'Сидоренко Сидір Сидорович',
            'rank' => str_repeat('а', 501),
            'decree_id' => $decree->getKey(),
            'award_id' => $award->getKey(),
        ])
        ->call('create')
        ->assertHasFormErrors(['rank' => 'max']);
});

it('filters awardees by the type of the state award', function () {
    $orderAward = Award::factory()->create(['type' => AwardType::Order]);
    $medalAward = Award::factory()->create(['type' => AwardType::Medal]);

    $orderAwardee = Awardee::factory()->for($orderAward, 'award')->create();
    $medalAwardee = Awardee::factory()->for($medalAward, 'award')->create();

    livewire(ListAwardees::class)
        ->filterTable('award_type', [AwardType::Order->value])
        ->assertCanSeeTableRecords([$orderAwardee])
        ->assertCanNotSeeTableRecords([$medalAwardee])
        ->filterTable('award_type', [AwardType::Order->value, AwardType::Medal->value])
        ->assertCanSeeTableRecords([$orderAwardee, $medalAwardee]);
});

it('offers every state award type as the award type filter option', function () {
    livewire(ListAwardees::class)
        ->assertTableFilterExists('award_type', fn (SelectFilter $filter): bool => $filter->getOptions() === collect(AwardType::cases())
            ->mapWithKeys(fn (AwardType $type): array => [$type->value => $type->getLabel()])
            ->all());
});

it('sorts the awardees by the decree date with the number in the same direction', function () {
    $olderDecree = Decree::factory()->create(['number' => '500/2026', 'date' => '2026-09-01']);
    $lowerNumberDecree = Decree::factory()->create(['number' => '997/2026', 'date' => '2026-10-01']);
    $higherNumberDecree = Decree::factory()->create(['number' => '1000/2026', 'date' => '2026-10-01']);

    $olderAwardee = Awardee::factory()->for($olderDecree, 'decree')->create();
    $lowerNumberAwardee = Awardee::factory()->for($lowerNumberDecree, 'decree')->create();
    $higherNumberAwardee = Awardee::factory()->for($higherNumberDecree, 'decree')->create();

    livewire(ListAwardees::class)
        // The column is hidden by default, so it is shown before it can be sorted.
        ->toggleAllTableColumns()
        ->sortTable('decree.date', 'desc')
        ->assertCanSeeTableRecords([$higherNumberAwardee, $lowerNumberAwardee, $olderAwardee], inOrder: true)
        ->sortTable('decree.date', 'asc')
        ->assertCanSeeTableRecords([$olderAwardee, $lowerNumberAwardee, $higherNumberAwardee], inOrder: true);
});

it('filters the awardees without a profile', function () {
    $profile = Profile::factory()->create();

    $withProfile = Awardee::factory()->create();
    $withoutProfile = Awardee::factory()->create();
    $withProfile->profileLink()->create(['profile_id' => $profile->getKey()]);

    livewire(ListAwardees::class)
        ->filterTable('without_profile')
        ->assertCanSeeTableRecords([$withoutProfile])
        ->assertCanNotSeeTableRecords([$withProfile]);
});

it('shows the profile title in the table and links it to the profile page', function () {
    $profile = Profile::factory()->create(['title' => 'Шевченко Тарас Григорович']);
    $awardee = Awardee::factory()->create();
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    livewire(ListAwardees::class)
        ->assertTableColumnStateSet('profile.title', 'Шевченко Тарас Григорович', $awardee)
        ->assertSee(ProfileResource::getUrl('edit', ['record' => $profile]));
});

it('prefills the linked profile on the edit form', function () {
    $awardee = Awardee::factory()->create();
    $profile = Profile::factory()->create(['title' => 'Шевченко Тарас Григорович']);
    $awardee->profileLink()->create([
        'profile_id' => $profile->getKey(),
    ]);
    livewire(EditAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertSchemaStateSet([
            'profile_id' => $profile->getKey(),
        ])
        ->assertSee(ProfileResource::getUrl('edit', ['record' => $profile]), escape: false);
});
it('links the selected profile to the awardee', function () {
    $awardee = Awardee::factory()->create();
    $profile = Profile::factory()->create(['title' => 'Шевченко Тарас Григорович']);
    livewire(EditAwardee::class, ['record' => $awardee->getRouteKey()])
        ->fillForm([
            'profile_id' => $profile->getKey(),
        ])
        ->call('save')
        ->assertHasNoFormErrors();
    $this->assertDatabaseHas('awardee_profile', [
        'awardee_id' => $awardee->getKey(),
        'profile_id' => $profile->getKey(),
    ]);
});
it('replaces the linked profile when another one is chosen', function () {
    $awardee = Awardee::factory()->create();
    $oldProfile = Profile::factory()->create();
    $newProfile = Profile::factory()->create(['title' => 'Шевченко Тарас Григорович']);
    $awardee->profileLink()->create([
        'profile_id' => $oldProfile->getKey(),
    ]);
    livewire(EditAwardee::class, ['record' => $awardee->getRouteKey()])
        ->fillForm([
            'profile_id' => $newProfile->getKey(),
        ])
        ->call('save')
        ->assertHasNoFormErrors();
    $this->assertDatabaseHas('awardee_profile', [
        'awardee_id' => $awardee->getKey(),
        'profile_id' => $newProfile->getKey(),
    ]);
    $this->assertDatabaseMissing('awardee_profile', [
        'awardee_id' => $awardee->getKey(),
        'profile_id' => $oldProfile->getKey(),
    ]);
    expect($awardee->profileLink()->count())->toBe(1);
});
it('unlinks the profile when the selection is cleared', function () {
    $awardee = Awardee::factory()->create();
    $profile = Profile::factory()->create();
    $awardee->profileLink()->create([
        'profile_id' => $profile->getKey(),
    ]);
    livewire(EditAwardee::class, ['record' => $awardee->getRouteKey()])
        ->fillForm([
            'profile_id' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();
    $this->assertDatabaseMissing('awardee_profile', [
        'awardee_id' => $awardee->getKey(),
    ]);
});
it('offers a link to the awardee public view on the edit page', function () {
    $awardee = Awardee::factory()->create();

    livewire(EditAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertActionExists(TestAction::make('viewInUserPanel'))
        ->assertActionHasLabel(TestAction::make('viewInUserPanel'), __('View'))
        ->assertActionHasUrl(
            TestAction::make('viewInUserPanel'),
            UserAwardeeResource::getUrl('view', ['record' => $awardee], panel: 'user'),
        );
});

it('offers the profile creation from Wikipedia on the awardee page', function () {
    $awardee = Awardee::factory()->create();

    livewire(EditAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertActionExists(TestAction::make('createProfileFromWikipedia'))
        ->assertActionHasLabel(TestAction::make('createProfileFromWikipedia'), __('Create profile from Wikipedia'));
});

it('hides the profile creation action on the awardee page when the profile exists', function () {
    $profile = Profile::factory()->create();
    $awardee = Awardee::factory()->create();
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    livewire(EditAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertActionHidden(TestAction::make('createProfileFromWikipedia'));
});

it('creates a profile from Wikipedia with the awardee page action', function () {
    fakeWikipediaArticle(
        'Шевченко Тарас Григорович',
        'Шевченко Тарас Григорович — український поет.',
        'https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg',
    );
    ArticleAbstractWriter::fake([['abstract' => 'Тарас Шевченко — український поет.']]);
    ArticleIdentityClassifier::fake([['matches' => true, 'reason' => 'Збігається ПІБ.']]);

    $awardee = Awardee::factory()->create([
        'full_name' => 'Шевченка Тараса Григоровича',
        'full_name_nominative' => 'Шевченко Тарас Григорович',
    ]);

    $component = livewire(EditAwardee::class, ['record' => $awardee->getRouteKey()])
        ->callAction(TestAction::make('createProfileFromWikipedia'), data: [
            'wiki_title' => 'Шевченко Тарас Григорович',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified(
            Notification::make()
                ->success()
                ->title(__('Profile created'))
                ->body(__('The profile ":title" was created and linked to the awardee.', ['title' => 'Шевченко Тарас Григорович'])),
        );

    $profile = Profile::query()->sole();

    expect($profile->title)->toBe('Шевченко Тарас Григорович')
        ->and($profile->bio)->toBe('Тарас Шевченко — український поет.')
        ->and($profile->photo)->toBe('https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg')
        ->and($profile->wikipedia_url)->toBe('https://uk.wikipedia.org/wiki/'.rawurlencode('Шевченко_Тарас_Григорович'))
        ->and($profile->is_ai_generated)->toBeTrue()
        ->and($awardee->fresh()->profile?->is($profile))->toBeTrue();

    $component->assertSchemaStateSet(['profile_id' => $profile->getKey()]);

    // The form still holds the linked profile, so saving the page keeps the link.
    $component->call('save')->assertHasNoFormErrors();

    expect($awardee->fresh()->profile?->is($profile))->toBeTrue();
});

it('passes the selected decree and award filters to the create page link', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    livewire(ListAwardees::class)
        ->assertActionHasUrl(CreateAction::class, AwardeeResource::getUrl('create'))
        ->filterTable('decree', $decree->getKey())
        ->assertActionHasUrl(CreateAction::class, AwardeeResource::getUrl('create', [
            CreateAwardee::DECREE_QUERY_PARAMETER => $decree->getKey(),
        ]))
        ->filterTable('award', $award->getKey())
        ->assertActionHasUrl(CreateAction::class, AwardeeResource::getUrl('create', [
            CreateAwardee::DECREE_QUERY_PARAMETER => $decree->getKey(),
            CreateAwardee::AWARD_QUERY_PARAMETER => $award->getKey(),
        ]));
});

it('does not pass a filter with multiple selected values to the create page link', function () {
    $firstDecree = Decree::factory()->create();
    $secondDecree = Decree::factory()->create();
    $firstAward = Award::factory()->create();
    $secondAward = Award::factory()->create();

    livewire(ListAwardees::class)
        ->filterTable('decree', [$firstDecree->getKey(), $secondDecree->getKey()])
        ->filterTable('award', $firstAward->getKey())
        ->assertActionHasUrl(CreateAction::class, AwardeeResource::getUrl('create', [
            CreateAwardee::AWARD_QUERY_PARAMETER => $firstAward->getKey(),
        ]))
        ->filterTable('decree', $firstDecree->getKey())
        ->filterTable('award', [$firstAward->getKey(), $secondAward->getKey()])
        ->assertActionHasUrl(CreateAction::class, AwardeeResource::getUrl('create', [
            CreateAwardee::DECREE_QUERY_PARAMETER => $firstDecree->getKey(),
        ]))
        ->filterTable('decree', [$firstDecree->getKey(), $secondDecree->getKey()])
        ->assertActionHasUrl(CreateAction::class, AwardeeResource::getUrl('create'));
});

it('passes filters restored from the list query string to the create page link', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    Livewire::withQueryParams([
        'filters' => [
            'decree' => ['values' => [$decree->getKey()]],
            'award' => ['values' => [$award->getKey()]],
        ],
    ])->test(ListAwardees::class)
        ->assertActionHasUrl(CreateAction::class, AwardeeResource::getUrl('create', [
            CreateAwardee::DECREE_QUERY_PARAMETER => $decree->getKey(),
            CreateAwardee::AWARD_QUERY_PARAMETER => $award->getKey(),
        ]));
});

it('passes filters restored from the session to the create page link', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    livewire(ListAwardees::class)
        ->filterTable('decree', $decree->getKey())
        ->filterTable('award', $award->getKey());

    Livewire::withQueryParams([])->test(ListAwardees::class)
        ->assertActionHasUrl(CreateAction::class, AwardeeResource::getUrl('create', [
            CreateAwardee::DECREE_QUERY_PARAMETER => $decree->getKey(),
            CreateAwardee::AWARD_QUERY_PARAMETER => $award->getKey(),
        ]));
});

it('prefills the decree and award fields from the create page query parameters', function () {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();

    Livewire::withQueryParams([
        CreateAwardee::DECREE_QUERY_PARAMETER => $decree->getKey(),
        CreateAwardee::AWARD_QUERY_PARAMETER => $award->getKey(),
    ])->test(CreateAwardee::class)
        ->assertSchemaStateSet([
            'decree_id' => $decree->getKey(),
            'award_id' => $award->getKey(),
        ]);
});

it('prefills only the filtered create form field', function (string $parameter, string $field, string $otherField) {
    $decree = Decree::factory()->create();
    $award = Award::factory()->create();
    $selectedId = $field === 'decree_id' ? $decree->getKey() : $award->getKey();

    Livewire::withQueryParams([$parameter => $selectedId])
        ->test(CreateAwardee::class)
        ->assertSchemaStateSet([
            $field => $selectedId,
            $otherField => null,
        ]);
})->with([
    'decree' => [CreateAwardee::DECREE_QUERY_PARAMETER, 'decree_id', 'award_id'],
    'award' => [CreateAwardee::AWARD_QUERY_PARAMETER, 'award_id', 'decree_id'],
]);

it('ignores invalid create page filter query parameters', function () {
    Livewire::withQueryParams([
        CreateAwardee::DECREE_QUERY_PARAMETER => 'not-an-id',
        CreateAwardee::AWARD_QUERY_PARAMETER => [1],
    ])->test(CreateAwardee::class)
        ->assertSchemaStateSet([
            'decree_id' => null,
            'award_id' => null,
        ]);

    Livewire::withQueryParams([
        CreateAwardee::DECREE_QUERY_PARAMETER => 999_999_999,
        CreateAwardee::AWARD_QUERY_PARAMETER => 999_999_999,
    ])->test(CreateAwardee::class)
        ->assertSchemaStateSet([
            'decree_id' => null,
            'award_id' => null,
        ]);
});

it('allows changing prefilled create form values before saving', function () {
    $decree = Decree::factory()->create();
    $prefilledAward = Award::factory()->create();
    $selectedAward = Award::factory()->create();

    Livewire::withQueryParams([
        CreateAwardee::DECREE_QUERY_PARAMETER => $decree->getKey(),
        CreateAwardee::AWARD_QUERY_PARAMETER => $prefilledAward->getKey(),
    ])->test(CreateAwardee::class)
        ->fillForm([
            'full_name' => 'Сидоренко Сидір Сидорович',
            'rank' => 'полковник',
            'award_id' => $selectedAward->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('awardees', [
        'full_name' => 'Сидоренко Сидір Сидорович',
        'rank' => 'полковник',
        'decree_id' => $decree->getKey(),
        'award_id' => $selectedAward->getKey(),
    ]);
});

it('does not apply create page filter query parameters to the edit page', function () {
    $originalDecree = Decree::factory()->create();
    $originalAward = Award::factory()->create();
    $filterDecree = Decree::factory()->create();
    $filterAward = Award::factory()->create();
    $awardee = Awardee::factory()->create([
        'decree_id' => $originalDecree->getKey(),
        'award_id' => $originalAward->getKey(),
    ]);

    Livewire::withQueryParams([
        CreateAwardee::DECREE_QUERY_PARAMETER => $filterDecree->getKey(),
        CreateAwardee::AWARD_QUERY_PARAMETER => $filterAward->getKey(),
    ])->test(EditAwardee::class, ['record' => $awardee->getRouteKey()])
        ->assertSchemaStateSet([
            'decree_id' => $originalDecree->getKey(),
            'award_id' => $originalAward->getKey(),
        ]);
});

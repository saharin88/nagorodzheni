<?php

use App\Ai\Agents\ArticleAbstractWriter;
use App\Ai\Agents\ArticleIdentityClassifier;
use App\Filament\Admin\Resources\Profiles\Pages\CreateProfile;
use App\Filament\Admin\Resources\Profiles\Pages\EditProfile;
use App\Filament\Admin\Resources\Profiles\Pages\ListProfiles;
use App\Filament\Admin\Resources\Profiles\ProfileResource;
use App\Filament\Admin\Resources\Profiles\RelationManagers\AwardeesRelationManager;
use App\Filament\User\Resources\Awardees\AwardeeResource as UserAwardeeResource;
use App\Models\Awardee;
use App\Models\Profile;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create());
});

it('renders the profiles list page', function () {
    $profile = Profile::factory()->create(['title' => 'Шевченко Тарас Григорович']);

    livewire(ListProfiles::class)
        ->assertOk()
        ->assertActionHasLabel(CreateAction::class, __('Add profile'))
        ->assertCanSeeTableRecords([$profile]);
});

it('shows the Sparkles icon beside an AI-generated biography', function () {
    $generated = Profile::factory()->create([
        'title' => 'Згенерований профіль',
        'is_ai_generated' => true,
    ]);
    $manual = Profile::factory()->create([
        'title' => 'Ручний профіль',
        'is_ai_generated' => false,
    ]);

    $column = livewire(ListProfiles::class)
        ->instance()
        ->getTable()
        ->getColumn('bio');

    $generatedIcon = $column
        ->record($generated)
        ->getIcon($generated->bio);
    $manualIcon = $column
        ->record($manual)
        ->getIcon($manual->bio);

    expect($generatedIcon)->toBe(Heroicon::OutlinedSparkles)
        ->and($manualIcon)->toBeNull();
});

it('creates a profile with an external photo', function () {
    livewire(CreateProfile::class)
        ->fillForm([
            'title' => 'Шевченко Тарас Григорович',
            'is_published' => true,
            'is_ai_generated' => false,
            'photo_mode' => 'url',
            'photo_url' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
            'bio' => 'Тарас Шевченко — український поет.',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $profile = Profile::query()->sole();

    expect($profile->title)->toBe('Шевченко Тарас Григорович')
        ->and($profile->is_published)->toBeTrue()
        ->and($profile->is_ai_generated)->toBeFalse()
        ->and($profile->photo)->toBe('https://upload.wikimedia.org/wikipedia/commons/example.jpg')
        ->and($profile->bio)->toBe('Тарас Шевченко — український поет.');
});

it('creates a profile and closes to the profiles list', function () {
    livewire(CreateProfile::class)
        ->fillForm([
            'title' => 'Шевченко Тарас Григорович',
            'bio' => 'Тарас Шевченко — український поет.',
        ])
        ->call('createAndClose')
        ->assertHasNoFormErrors()
        ->assertRedirect(ProfileResource::getUrl('index'));

    expect(Profile::query()->where('title', 'Шевченко Тарас Григорович')->exists())->toBeTrue();
});

it('stores an uploaded photo on the public disk', function () {
    Storage::fake('public');

    livewire(CreateProfile::class)
        ->fillForm([
            'title' => 'Шевченко Тарас Григорович',
            'photo_mode' => 'upload',
            'photo_file' => UploadedFile::fake()->image('photo.jpg'),
            'bio' => 'Тарас Шевченко — український поет.',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $profile = Profile::query()->sole();

    expect($profile->photo)->toStartWith('profile-photos/')
        ->and($profile->hasExternalPhoto())->toBeFalse();

    Storage::disk('public')->assertExists((string) $profile->photo);
});

it('validates the profile title', function () {
    livewire(CreateProfile::class)
        ->fillForm(['title' => null])
        ->call('create')
        ->assertHasFormErrors(['title' => 'required']);
});

it('prefills the form with the external photo', function () {
    $profile = Profile::factory()->create([
        'title' => 'Шевченко Тарас Григорович',
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
    ]);
    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->assertSchemaStateSet([
            'title' => 'Шевченко Тарас Григорович',
            'photo_mode' => 'url',
            'photo_url' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
        ])
        ->assertSee('https://upload.wikimedia.org/wikipedia/commons/example.jpg', escape: false);
});

it('prefills the form with a stored photo', function () {
    Storage::fake('public');
    Storage::disk('public')->put('profile-photos/example.jpg', 'image');

    $profile = Profile::factory()->create([
        'photo' => 'profile-photos/example.jpg',
    ]);

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->assertSchemaStateSet([
            'photo_mode' => 'upload',
            'photo_file' => 'profile-photos/example.jpg',
        ]);
});

it('keeps the stored photo when the profile is saved without changing the photo', function () {
    Storage::fake('public');
    Storage::disk('public')->put('profile-photos/example.jpg', 'image');

    $profile = Profile::factory()->create(['photo' => 'profile-photos/example.jpg']);

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->fillForm(['title' => 'Новий заголовок'])
        ->call('save')
        ->assertHasNoFormErrors();

    $profile->refresh();

    expect($profile->title)->toBe('Новий заголовок')
        ->and($profile->photo)->toBe('profile-photos/example.jpg');
});

it('saves a profile and closes to the profiles list', function () {
    $profile = Profile::factory()->create(['title' => 'Старий заголовок']);

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->fillForm(['title' => 'Новий заголовок'])
        ->call('saveAndClose')
        ->assertHasNoFormErrors()
        ->assertRedirect(ProfileResource::getUrl('index'));

    expect($profile->refresh()->title)->toBe('Новий заголовок');
});

it('preserves the profile table filter when saving and closing', function () {
    $profileWithoutPhoto = Profile::factory()->create(['photo' => null]);
    $profileWithPhoto = Profile::factory()->create([
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
    ]);

    livewire(ListProfiles::class)
        ->filterTable('has_photo', false)
        ->assertCanSeeTableRecords([$profileWithoutPhoto])
        ->assertCanNotSeeTableRecords([$profileWithPhoto]);

    livewire(EditProfile::class, ['record' => $profileWithoutPhoto->getKey()])
        ->fillForm(['title' => 'Збережений заголовок'])
        ->call('saveAndClose')
        ->assertHasNoFormErrors()
        ->assertRedirect(ProfileResource::getUrl('index'));

    livewire(ListProfiles::class)
        ->assertCanSeeTableRecords([$profileWithoutPhoto])
        ->assertCanNotSeeTableRecords([$profileWithPhoto]);
});

it('updates a profile and clears the photo when the link is removed', function () {
    $profile = Profile::factory()->create([
        'title' => 'Старий заголовок',
        'bio' => 'Стара біографія',
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
    ]);

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->fillForm([
            'title' => 'Новий заголовок',
            'bio' => 'Нова біографія',
            'photo_mode' => 'url',
            'photo_url' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $profile->refresh();

    expect($profile->title)->toBe('Новий заголовок')
        ->and($profile->bio)->toBe('Нова біографія')
        ->and($profile->photo)->toBeNull();
});

it('offers a link to the awardee public view in the profile manager', function () {
    $profile = Profile::factory()->create();
    $awardee = Awardee::factory()->create();
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $profile,
        'pageClass' => EditProfile::class,
    ])
        ->assertActionExists(TestAction::make('viewInUserPanel')->table($awardee))
        ->assertActionHasUrl(
            TestAction::make('viewInUserPanel')->table($awardee),
            UserAwardeeResource::getUrl('view', ['record' => $awardee], panel: 'user'),
        );
});

it('detaches an awardee from the profile manager', function () {
    $profile = Profile::factory()->create();
    $awardee = Awardee::factory()->create();
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $profile,
        'pageClass' => EditProfile::class,
    ])
        ->callAction(TestAction::make('detach')->table($awardee))
        ->assertNotified();

    expect($awardee->fresh()->profile)->toBeNull();
});

it('attaches an awardee from the profile manager', function () {
    $profile = Profile::factory()->create();
    $awardee = Awardee::factory()->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $profile,
        'pageClass' => EditProfile::class,
    ])
        ->callAction(TestAction::make('attach')->table(), data: [
            'recordId' => [$awardee->getKey()],
        ])
        ->assertNotified();

    expect($awardee->fresh()->profile?->is($profile))->toBeTrue();
});

it('does not offer an awardee that is already linked to another profile', function () {
    $otherProfile = Profile::factory()->create();
    $awardee = Awardee::factory()->create();
    $awardee->profileLink()->create(['profile_id' => $otherProfile->getKey()]);

    $profile = Profile::factory()->create();

    livewire(AwardeesRelationManager::class, [
        'ownerRecord' => $profile,
        'pageClass' => EditProfile::class,
    ])
        ->assertCanNotSeeTableRecords([$awardee]);

    expect($awardee->fresh()->profile?->is($otherProfile))->toBeTrue();
});

it('offers the profile merging bulk action', function () {
    livewire(ListProfiles::class)
        ->assertActionExists(TestAction::make('mergeProfiles')->table()->bulk())
        ->assertActionHasLabel(TestAction::make('mergeProfiles')->table()->bulk(), 'Об\'єднати профілі');
});

it('merges selected profiles into the one with the most award records', function () {
    $primaryProfile = Profile::factory()->create(['title' => 'Шевченко Тарас Григорович']);
    $duplicateProfile = Profile::factory()->create(['title' => 'Шевченко Т. Г.']);

    $primaryAwardees = Awardee::factory()->count(2)->create();
    $duplicateAwardee = Awardee::factory()->create();

    foreach ($primaryAwardees as $awardee) {
        $awardee->profileLink()->create(['profile_id' => $primaryProfile->getKey()]);
    }
    $duplicateAwardee->profileLink()->create(['profile_id' => $duplicateProfile->getKey()]);

    livewire(ListProfiles::class)
        ->selectTableRecords([$duplicateProfile, $primaryProfile])
        ->callAction(TestAction::make('mergeProfiles')->table()->bulk())
        ->assertNotified(
            Notification::make()
                ->success()
                ->title('Профілі об\'єднано')
                ->body('Записи нагороджених прив\'язано до «Шевченко Тарас Григорович». Видалено профілів: 1'),
        );

    expect($duplicateAwardee->refresh()->profile?->is($primaryProfile))->toBeTrue()
        ->and(Profile::query()->whereKey($duplicateProfile->getKey())->exists())->toBeFalse()
        ->and(Profile::query()->whereKey($primaryProfile->getKey())->exists())->toBeTrue();
});

it('refuses to merge a single selected profile', function () {
    $profile = Profile::factory()->create();

    livewire(ListProfiles::class)
        ->selectTableRecords([$profile])
        ->callAction(TestAction::make('mergeProfiles')->table()->bulk())
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title('Не вдалося об\'єднати профілі')
                ->body('Виберіть щонайменше два профілі для об\'єднання.'),
        );

    expect(Profile::query()->whereKey($profile->getKey())->exists())->toBeTrue();
});

it('fills the form with the biography generated from Wikipedia without saving', function () {
    fakeWikipediaArticle(
        'Шевченко Тарас Григорович',
        'Шевченко Тарас Григорович — український поет і письменник.',
        'https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg',
    );
    ArticleAbstractWriter::fake([['abstract' => 'Тарас Шевченко — український поет і письменник.']]);

    livewire(CreateProfile::class)
        ->callAction(TestAction::make('generateFromWikipedia'), data: [
            'wiki_title' => 'Шевченко Тарас Григорович',
        ])
        ->assertHasNoFormErrors()
        ->assertSchemaStateSet([
            'title' => 'Шевченко Тарас Григорович',
            'bio' => 'Тарас Шевченко — український поет і письменник.',
            'is_ai_generated' => true,
            'photo_mode' => 'url',
            'photo_url' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg',
            'wikipedia_url' => 'https://uk.wikipedia.org/wiki/'.rawurlencode('Шевченко_Тарас_Григорович'),
        ])
        ->assertNotified(
            Notification::make()
                ->success()
                ->title(__('Biography generated'))
                ->body(__('The biography from the article ":title" is inserted into the form. Review it and save the profile.', [
                    'title' => 'Шевченко Тарас Григорович',
                ])),
        );

    expect(Profile::query()->count())->toBe(0);
});

it('stores the source article url and hides the field from the form', function () {
    fakeWikipediaArticle(
        'Шевченко Тарас Григорович',
        'Шевченко Тарас Григорович — український поет і письменник.',
    );
    ArticleAbstractWriter::fake([['abstract' => 'Тарас Шевченко — український поет і письменник.']]);

    livewire(CreateProfile::class)
        ->assertFormFieldExists(
            'wikipedia_url',
            checkFieldUsing: fn (mixed $field): bool => $field instanceof Hidden,
        )
        ->callAction(TestAction::make('generateFromWikipedia'), data: [
            'wiki_title' => 'Шевченко Тарас Григорович',
        ])
        ->assertHasNoFormErrors()
        ->call('create')
        ->assertHasNoFormErrors();

    $profile = Profile::query()->sole();

    expect($profile->wikipedia_url)->toBe('https://uk.wikipedia.org/wiki/'.rawurlencode('Шевченко_Тарас_Григорович'));
});

it('keeps the source article url when the profile is edited', function () {
    $profile = Profile::factory()->create([
        'title' => 'Старий заголовок',
        'wikipedia_url' => 'https://uk.wikipedia.org/wiki/'.rawurlencode('Шевченко_Тарас_Григорович'),
    ]);

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->fillForm(['title' => 'Новий заголовок'])
        ->call('save')
        ->assertHasNoFormErrors();

    $profile->refresh();

    expect($profile->title)->toBe('Новий заголовок')
        ->and($profile->wikipedia_url)->toBe('https://uk.wikipedia.org/wiki/'.rawurlencode('Шевченко_Тарас_Григорович'));
});

it('reports an article that could not be loaded and keeps the modal open', function () {
    fakeWikipediaPage(['pageid' => 0, 'title' => 'Невідома стаття', 'missing' => true]);

    livewire(CreateProfile::class)
        ->callAction(TestAction::make('generateFromWikipedia'), data: [
            'wiki_title' => 'Невідома стаття',
        ])
        ->assertNotified(
            Notification::make()
                ->danger()
                ->title(__('Unable to generate the biography'))
                ->body(__('Unable to find a Wikipedia article by this title.')),
        );
});

it('warns when the generated biography looks like another person', function () {
    $profile = Profile::factory()->create();
    $awardee = Awardee::factory()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'full_name_nominative' => 'Іваненко Іван Іванович',
    ]);
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    fakeWikipediaArticle('Іваненко Іван Іванович', 'Іваненко Іван Іванович — український футболіст.');
    ArticleAbstractWriter::fake([['abstract' => 'Іван Іваненко — український футболіст.']]);
    ArticleIdentityClassifier::fake([['matches' => false, 'reason' => 'Інша сфера діяльності.']]);

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->callAction(TestAction::make('generateFromWikipedia'), data: [
            'wiki_title' => 'Іваненко Іван Іванович',
        ])
        ->assertNotified(
            Notification::make()
                ->warning()
                ->title(__('Check the article and the awardee'))
                ->body(__('The article may describe another person: :details', [
                    'details' => 'Іваненко Іван Іванович — Інша сфера діяльності.',
                ])),
        );
});

it('deletes a profile from the table action', function () {
    $profile = Profile::factory()->create();

    livewire(ListProfiles::class)
        ->callAction(TestAction::make('delete')->table($profile));

    expect(Profile::query()->whereKey($profile->getKey())->exists())->toBeFalse();
});

it('publishes the selected profiles in bulk', function () {
    $profiles = Profile::factory()->count(2)->create(['is_published' => false]);

    livewire(ListProfiles::class)
        ->assertActionExists(TestAction::make('publishProfiles')->table()->bulk())
        ->assertActionHasLabel(TestAction::make('publishProfiles')->table()->bulk(), __('Publish'))
        ->selectTableRecords($profiles)
        ->callAction(TestAction::make('publishProfiles')->table()->bulk())
        ->assertNotified(
            Notification::make()
                ->success()
                ->title(__('Profiles published')),
        );

    expect($profiles->every(fn (Profile $profile): bool => $profile->refresh()->is_published))->toBeTrue();
});

it('unpublishes the selected profiles in bulk', function () {
    $profiles = Profile::factory()->count(2)->create(['is_published' => true]);

    livewire(ListProfiles::class)
        ->assertActionExists(TestAction::make('unpublishProfiles')->table()->bulk())
        ->assertActionHasLabel(TestAction::make('unpublishProfiles')->table()->bulk(), __('Unpublish'))
        ->selectTableRecords($profiles)
        ->callAction(TestAction::make('unpublishProfiles')->table()->bulk())
        ->assertNotified(
            Notification::make()
                ->success()
                ->title(__('Profiles unpublished')),
        );

    expect($profiles->every(fn (Profile $profile): bool => ! $profile->refresh()->is_published))->toBeTrue();
});

it('filters profiles by AI generation status', function () {
    $generated = Profile::factory()->create(['is_ai_generated' => true]);
    $manual = Profile::factory()->create(['is_ai_generated' => false]);

    livewire(ListProfiles::class)
        ->loadTable()
        ->filterTable('is_ai_generated', true)
        ->assertCanSeeTableRecords([$generated])
        ->assertCanNotSeeTableRecords([$manual]);
});

it('filters profiles without an image', function () {
    $withoutPhoto = Profile::factory()->create(['photo' => null]);
    $withEmptyPhoto = Profile::factory()->create(['photo' => '   ']);
    $withPhoto = Profile::factory()->create(['photo' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg']);

    livewire(ListProfiles::class)
        ->loadTable()
        ->filterTable('has_photo', false)
        ->assertCanSeeTableRecords([$withoutPhoto, $withEmptyPhoto])
        ->assertCanNotSeeTableRecords([$withPhoto]);
});

it('preserves an external photo URL when switching between photo modes', function () {
    $profile = Profile::factory()->create([
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
    ]);

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->fillForm(['photo_mode' => 'upload'])
        ->assertSchemaStateSet([
            'photo_mode' => 'upload',
            'photo_url' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
        ])
        ->fillForm(['photo_mode' => 'url'])
        ->assertSchemaStateSet([
            'photo_mode' => 'url',
            'photo_url' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
        ]);
});

it('preserves a stored photo when switching to URL mode without changing the URL', function () {
    Storage::fake('public');
    Storage::disk('public')->put('profile-photos/example.jpg', 'image');

    $profile = Profile::factory()->create(['photo' => 'profile-photos/example.jpg']);

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->fillForm([
            'photo_mode' => 'url',
            'photo_url' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($profile->refresh()->photo)->toBe('profile-photos/example.jpg');
});

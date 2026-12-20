<?php

use App\Ai\Agents\ArticleAbstractWriter;
use App\Ai\Agents\ArticleIdentityClassifier;
use App\Filament\Admin\Resources\Profiles\Pages\CreateProfile;
use App\Filament\Admin\Resources\Profiles\Pages\EditProfile;
use App\Filament\Admin\Resources\Profiles\Pages\ListProfiles;
use App\Models\Awardee;
use App\Models\Profile;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Notifications\Notification;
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

it('creates a profile with an external photo and linked awardees', function () {
    $awardee = Awardee::factory()->create();

    livewire(CreateProfile::class)
        ->fillForm([
            'title' => 'Шевченко Тарас Григорович',
            'is_published' => true,
            'photo_mode' => 'url',
            'photo_url' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
            'bio' => 'Тарас Шевченко — український поет.',
            'awardee_ids' => [$awardee->getKey()],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $profile = Profile::query()->sole();

    expect($profile->title)->toBe('Шевченко Тарас Григорович')
        ->and($profile->is_published)->toBeTrue()
        ->and($profile->photo)->toBe('https://upload.wikimedia.org/wikipedia/commons/example.jpg')
        ->and($profile->bio)->toBe('Тарас Шевченко — український поет.')
        ->and($awardee->fresh()->profile?->is($profile))->toBeTrue();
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

it('prefills the form with the linked awardees and the external photo', function () {
    $profile = Profile::factory()->create([
        'title' => 'Шевченко Тарас Григорович',
        'photo' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
    ]);
    $awardee = Awardee::factory()->create();
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->assertSchemaStateSet([
            'title' => 'Шевченко Тарас Григорович',
            'photo_mode' => 'url',
            'photo_url' => 'https://upload.wikimedia.org/wikipedia/commons/example.jpg',
            'awardee_ids' => [$awardee->getKey()],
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

it('unlinks an awardee removed from the profile', function () {
    $profile = Profile::factory()->create();
    $awardee = Awardee::factory()->create();
    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->fillForm(['awardee_ids' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($awardee->fresh()->profile)->toBeNull();
});

it('skips an awardee that is already linked to another profile', function () {
    $otherProfile = Profile::factory()->create();
    $awardee = Awardee::factory()->create();
    $awardee->profileLink()->create(['profile_id' => $otherProfile->getKey()]);

    $profile = Profile::factory()->create();

    livewire(EditProfile::class, ['record' => $profile->getKey()])
        ->fillForm(['awardee_ids' => [$awardee->getKey()]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($awardee->fresh()->profile?->is($otherProfile))->toBeTrue()
        ->and($profile->awardees()->count())->toBe(0);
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
    $awardee = Awardee::factory()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'full_name_nominative' => 'Іваненко Іван Іванович',
    ]);

    fakeWikipediaArticle('Іваненко Іван Іванович', 'Іваненко Іван Іванович — український футболіст.');
    ArticleAbstractWriter::fake([['abstract' => 'Іван Іваненко — український футболіст.']]);
    ArticleIdentityClassifier::fake([['matches' => false, 'reason' => 'Інша сфера діяльності.']]);

    livewire(CreateProfile::class)
        ->fillForm(['awardee_ids' => [$awardee->getKey()]])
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

<?php

use App\Ai\Agents\ArticleAbstractWriter;
use App\Ai\Agents\ArticleIdentityClassifier;
use App\Contracts\WikipediaProfileGenerator;
use App\Jobs\CreateProfilesFromWikipediaJob;
use App\Models\Awardee;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

it('creates profiles from Wikipedia and links them to the awardees', function () {
    fakeWikipediaArticle(
        'Білецький Андрій Євгенійович',
        'Білецький Андрій Євгенійович — український військовий, Герой України.',
        'https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg',
    );
    ArticleAbstractWriter::fake([['abstract' => 'Андрій Білецький — український військовий, Герой України.']]);
    ArticleIdentityClassifier::fake([['matches' => true, 'reason' => 'Збігається посада.']]);

    $awardee = Awardee::factory()->create([
        'full_name' => 'Білецького Андрія Євгенійовича',
        'full_name_nominative' => 'Білецький Андрій Євгенійович',
    ]);

    (new CreateProfilesFromWikipediaJob([(int) $awardee->getKey()]))
        ->handle(app(WikipediaProfileGenerator::class));

    $profile = Profile::query()->sole();

    expect($profile->title)->toBe('Білецький Андрій Євгенійович')
        ->and($profile->bio)->toBe('Андрій Білецький — український військовий, Герой України.')
        ->and($profile->photo)->toBe('https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg')
        ->and($profile->wikipedia_url)->toBe('https://uk.wikipedia.org/wiki/'.rawurlencode('Білецький_Андрій_Євгенійович'))
        ->and($profile->is_ai_generated)->toBeTrue()
        ->and($awardee->fresh()->profile?->is($profile))->toBeTrue();
});

it('creates a profile from the explicit Wikipedia article title', function () {
    fakeWikipediaArticle(
        'Іваненко Іван Іванович (військовик)',
        'Іваненко Іван Іванович — український військовий.',
    );
    ArticleAbstractWriter::fake([['abstract' => 'Іван Іваненко — український військовий.']]);
    ArticleIdentityClassifier::fake([['matches' => true, 'reason' => 'Збігається ПІБ.']]);

    $awardee = Awardee::factory()->create([
        'full_name' => 'Іваненка Івана Івановича',
        'full_name_nominative' => 'Іваненко Іван Іванович',
    ]);

    (new CreateProfilesFromWikipediaJob(
        [(int) $awardee->getKey()],
        articleTitles: [(int) $awardee->getKey() => 'Іваненко Іван Іванович (військовик)'],
    ))->handle(app(WikipediaProfileGenerator::class));

    $profile = Profile::query()->sole();

    expect($profile->title)->toBe('Іваненко Іван Іванович')
        ->and($profile->wikipedia_url)->toBe('https://uk.wikipedia.org/wiki/'.rawurlencode('Іваненко_Іван_Іванович_(військовик)'))
        ->and($awardee->fresh()->profile?->is($profile))->toBeTrue();

    ArticleAbstractWriter::assertPrompted(fn ($prompt): bool => $prompt->contains('Іваненко Іван Іванович (військовик)'));
});

it('reuses the profile the awardee already has', function () {
    Http::fake();
    ArticleAbstractWriter::fake()->preventStrayPrompts();

    $profile = Profile::factory()->create(['title' => 'Білецький Андрій Євгенійович']);
    $awardee = Awardee::factory()->create([
        'full_name' => 'Білецького Андрія Євгенійовича',
        'full_name_nominative' => 'Білецький Андрій Євгенійович',
    ]);

    $awardee->profileLink()->create(['profile_id' => $profile->getKey()]);

    (new CreateProfilesFromWikipediaJob([(int) $awardee->getKey()]))
        ->handle(app(WikipediaProfileGenerator::class));

    expect(Profile::query()->count())->toBe(1)
        ->and($awardee->fresh()->profile?->is($profile))->toBeTrue();

    Http::assertNothingSent();
});

it('reuses the profile of another award record of the same person', function () {
    Http::fake();
    ArticleAbstractWriter::fake()->preventStrayPrompts();

    $profile = Profile::factory()->create(['title' => 'Коцюбайло Дмитро Іванович']);
    $heroRecord = Awardee::factory()->create([
        'full_name' => 'Коцюбайла Дмитра Івановича',
        'full_name_nominative' => 'Коцюбайло Дмитро Іванович',
    ]);
    $orderRecord = Awardee::factory()->create([
        'full_name' => 'Коцюбайлу Дмитру Івановичу',
        'full_name_nominative' => 'Коцюбайло Дмитро Іванович',
    ]);

    $heroRecord->profileLink()->create(['profile_id' => $profile->getKey()]);

    (new CreateProfilesFromWikipediaJob([(int) $orderRecord->getKey()]))
        ->handle(app(WikipediaProfileGenerator::class));

    expect(Profile::query()->count())->toBe(1)
        ->and($orderRecord->fresh()->profile?->is($profile))->toBeTrue()
        ->and($profile->awardees()->count())->toBe(2);

    Http::assertNothingSent();
});

it('creates one profile for the award records of the same person within one job', function () {
    fakeWikipediaArticle('Коцюбайло Дмитро Іванович', 'Коцюбайло Дмитро Іванович — український військовий.');
    ArticleAbstractWriter::fake([['abstract' => 'Дмитро Коцюбайло — український військовий.']]);
    ArticleIdentityClassifier::fake([['matches' => true, 'reason' => 'Збігається ПІБ.']]);

    $first = Awardee::factory()->create([
        'full_name' => 'Коцюбайла Дмитра Івановича',
        'full_name_nominative' => 'Коцюбайло Дмитро Іванович',
    ]);
    $second = Awardee::factory()->create([
        'full_name' => 'Коцюбайлу Дмитру Івановичу',
        'full_name_nominative' => 'Коцюбайло Дмитро Іванович',
    ]);

    (new CreateProfilesFromWikipediaJob([(int) $first->getKey(), (int) $second->getKey()]))
        ->handle(app(WikipediaProfileGenerator::class));

    $profile = Profile::query()->sole();

    expect($first->fresh()->profile?->is($profile))->toBeTrue()
        ->and($second->fresh()->profile?->is($profile))->toBeTrue();

    ArticleAbstractWriter::assertPromptedTimes(1);
});

it('reports an awardee whose Wikipedia article was not found', function () {
    fakeWikipediaPage(['pageid' => 0, 'title' => 'Невідома особа', 'missing' => true]);

    $user = User::factory()->create();
    $awardee = Awardee::factory()->create([
        'full_name' => 'Невідома Особа',
        'full_name_nominative' => 'Невідома Особа',
    ]);

    (new CreateProfilesFromWikipediaJob([(int) $awardee->getKey()], (int) $user->getKey()))
        ->handle(app(WikipediaProfileGenerator::class));

    expect(Profile::query()->count())->toBe(0)
        ->and($awardee->fresh()->profile)->toBeNull();

    $data = json_decode((string) DB::table('notifications')
        ->where('notifiable_id', $user->getKey())
        ->value('data'), true);

    $body = (string) ($data['body'] ?? '');

    expect($body)->toContain('Невідома Особа')
        ->and($body)->toContain('Не знайдено статей у Вікіпедії: 1');
});

it('reports an awardee whose article describes another person', function () {
    fakeWikipediaArticle('Іваненко Іван Іванович', 'Іваненко Іван Іванович — український футболіст.');
    ArticleAbstractWriter::fake([['abstract' => 'Іван Іваненко — український футболіст.']]);
    ArticleIdentityClassifier::fake([['matches' => false, 'reason' => 'Інша сфера діяльності.']]);

    $user = User::factory()->create();
    $awardee = Awardee::factory()->create([
        'full_name' => 'Іваненко Іван Іванович',
        'full_name_nominative' => 'Іваненко Іван Іванович',
    ]);

    (new CreateProfilesFromWikipediaJob([(int) $awardee->getKey()], (int) $user->getKey()))
        ->handle(app(WikipediaProfileGenerator::class));

    expect(Profile::query()->count())->toBe(0);

    $data = json_decode((string) DB::table('notifications')
        ->where('notifiable_id', $user->getKey())
        ->value('data'), true);

    $body = (string) ($data['body'] ?? '');

    expect($body)->toContain('Інша сфера діяльності')
        ->and($body)->toContain('Не підтверджено відповідність статті: 1');
});

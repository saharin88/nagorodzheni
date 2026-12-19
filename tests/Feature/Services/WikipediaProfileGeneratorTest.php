<?php

use App\Ai\Agents\ArticleAbstractWriter;
use App\Ai\Agents\ArticleIdentityClassifier;
use App\Exceptions\ProfileGenerationException;
use App\Exceptions\ProfileIdentityMismatchException;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use App\Services\AiWikipediaProfileGenerator;

function createAwardeeForProfileGeneration(): Awardee
{
    $award = Award::factory()->create(['name' => 'звання Герой України']);
    $decree = Decree::factory()->create(['number' => '875/2026', 'date' => '2025-11-14']);

    return Awardee::factory()->for($award, 'award')->for($decree, 'decree')->create([
        'full_name' => 'Білецького Андрія Євгенійовича',
        'full_name_nominative' => 'Білецький Андрій Євгенійович',
        'rank' => 'командир Добровольчого українського корпусу',
    ]);
}

it('writes a biography from the article text', function () {
    fakeWikipediaArticle(
        'Білецький Андрій Євгенійович',
        'Білецький Андрій Євгенійович — український військовий, Герой України.',
        'https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg',
    );
    ArticleAbstractWriter::fake([['abstract' => 'Андрій Білецький — український військовий, Герой України.']]);

    $draft = app(AiWikipediaProfileGenerator::class)->draft('Білецький Андрій Євгенійович');

    expect($draft->articleTitle)->toBe('Білецький Андрій Євгенійович')
        ->and($draft->bio)->toBe('Андрій Білецький — український військовий, Герой України.')
        ->and($draft->photoUrl)->toBe('https://upload.wikimedia.org/wikipedia/commons/thumb/example.jpg')
        ->and($draft->wikipediaUrl)->toBe('https://uk.wikipedia.org/wiki/'.rawurlencode('Білецький_Андрій_Євгенійович'));

    ArticleAbstractWriter::assertPrompted(fn ($prompt): bool => $prompt->contains('український військовий'));
});

it('generates a profile for the awardee when the classifier confirms the identity', function () {
    fakeWikipediaArticle('Білецький Андрій Євгенійович', 'Білецький Андрій Євгенійович — український військовий.');
    ArticleAbstractWriter::fake([['abstract' => 'Андрій Білецький — український військовий, Герой України.']]);
    ArticleIdentityClassifier::fake([['matches' => true, 'reason' => 'Збігається посада та нагорода.']]);

    $awardee = createAwardeeForProfileGeneration();

    $draft = app(AiWikipediaProfileGenerator::class)->generateForAwardee($awardee, 'Білецький Андрій Євгенійович');

    expect($draft->bio)->toBe('Андрій Білецький — український військовий, Герой України.');

    ArticleIdentityClassifier::assertPrompted(fn ($prompt): bool => $prompt->contains('командир Добровольчого українського корпусу')
        && $prompt->contains('звання Герой України')
        && $prompt->contains('14.11.2025'));
});

it('rejects the article when the classifier says it describes another person', function () {
    fakeWikipediaArticle('Білецький Андрій Євгенійович', 'Білецький Андрій Євгенійович — український футболіст.');
    ArticleAbstractWriter::fake([['abstract' => 'Андрій Білецький — український футболіст.']]);
    ArticleIdentityClassifier::fake([['matches' => false, 'reason' => 'У статті йдеться про іншу людину з таким самим ПІБ.']]);

    $awardee = createAwardeeForProfileGeneration();

    expect(fn () => app(AiWikipediaProfileGenerator::class)->generateForAwardee($awardee, 'Білецький Андрій Євгенійович'))
        ->toThrow(ProfileIdentityMismatchException::class, 'У статті йдеться про іншу людину з таким самим ПІБ.');
});

it('throws when the abstract agent returns no text', function () {
    fakeWikipediaArticle('Білецький Андрій Євгенійович', 'Білецький Андрій Євгенійович — український військовий.');
    ArticleAbstractWriter::fake([['abstract' => '   ']]);

    expect(fn () => app(AiWikipediaProfileGenerator::class)->draft('Білецький Андрій Євгенійович'))
        ->toThrow(ProfileGenerationException::class, __('Unable to generate the biography: the agent returned no text.'));
});

it('throws when the classifier returns an unexpected answer', function () {
    fakeWikipediaArticle('Білецький Андрій Євгенійович', 'Білецький Андрій Євгенійович — український військовий.');
    ArticleAbstractWriter::fake([['abstract' => 'Андрій Білецький — український військовий.']]);
    ArticleIdentityClassifier::fake([['matches' => 'yes', 'reason' => '']]);

    $awardee = createAwardeeForProfileGeneration();

    expect(fn () => app(AiWikipediaProfileGenerator::class)->generateForAwardee($awardee, 'Білецький Андрій Євгенійович'))
        ->toThrow(
            ProfileGenerationException::class,
            __('Unable to verify the awardee identity: the agent returned an unexpected answer.'),
        );
});

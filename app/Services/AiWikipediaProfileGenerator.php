<?php

namespace App\Services;

use App\Ai\Agents\ArticleAbstractWriter;
use App\Ai\Agents\ArticleIdentityClassifier;
use App\Contracts\WikipediaArticleFetcher as WikipediaArticleFetcherContract;
use App\Contracts\WikipediaProfileGenerator as WikipediaProfileGeneratorContract;
use App\Data\ProfileDraft;
use App\Data\WikipediaArticleData;
use App\Exceptions\ProfileGenerationException;
use App\Exceptions\ProfileIdentityMismatchException;
use App\Models\Awardee;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StructuredAgentResponse;

/**
 * Generates a profile from a Wikipedia article: the article text becomes a concise
 * biography, and the biography is compared with the awardee record before it is used.
 */
class AiWikipediaProfileGenerator implements WikipediaProfileGeneratorContract
{
    public function __construct(
        private readonly WikipediaArticleFetcherContract $fetcher,
        private readonly ArticleAbstractWriter $abstractWriter,
        private readonly ArticleIdentityClassifier $classifier,
    ) {}

    public function draft(string $articleTitle): ProfileDraft
    {
        $article = $this->fetcher->fetch($articleTitle);
        $abstract = $this->writeAbstract($article);

        return new ProfileDraft($article->title, $abstract, $article->photoUrl, $article->url);
    }

    public function generateForAwardee(Awardee $awardee, string $articleTitle): ProfileDraft
    {
        $article = $this->fetcher->fetch($articleTitle);
        $abstract = $this->writeAbstract($article);

        $reason = $this->mismatchReason($awardee, $abstract);

        if ($reason !== null) {
            throw new ProfileIdentityMismatchException($reason);
        }

        return new ProfileDraft($article->title, $abstract, $article->photoUrl, $article->url);
    }

    public function mismatchReason(Awardee $awardee, string $abstract): ?string
    {
        /** @var StructuredAgentResponse|AgentResponse $response */
        $response = $this->classifier->prompt($this->classifierPrompt($awardee, $abstract));

        $result = $response instanceof StructuredAgentResponse
            ? $response->toArray()
            : null;

        if (! is_array($result) || ! isset($result['matches']) || ! is_bool($result['matches'])) {
            throw new ProfileGenerationException(
                __('Unable to verify the awardee identity: the agent returned an unexpected answer.')
            );
        }

        if ($result['matches']) {
            return null;
        }

        $reason = $result['reason'] ?? null;

        return is_string($reason) && filled($reason)
            ? trim($reason)
            : __('The Wikipedia article does not describe this awardee.');
    }

    private function writeAbstract(WikipediaArticleData $article): string
    {
        /** @var StructuredAgentResponse|AgentResponse $response */
        $response = $this->abstractWriter->prompt($this->abstractPrompt($article));

        $result = $response instanceof StructuredAgentResponse
            ? $response->toArray()
            : null;

        $abstract = is_array($result) ? ($result['abstract'] ?? null) : null;

        if (! is_string($abstract) || blank($abstract)) {
            throw new ProfileGenerationException(
                __('Unable to generate the biography: the agent returned no text.')
            );
        }

        return trim($abstract);
    }

    private function abstractPrompt(WikipediaArticleData $article): string
    {
        return 'Назва статті: '.$article->title.PHP_EOL
            .PHP_EOL
            .'Текст статті:'.PHP_EOL
            .$article->text;
    }

    private function classifierPrompt(Awardee $awardee, string $abstract): string
    {
        $awardee->loadMissing(['award', 'decree']);

        return implode(PHP_EOL, [
            'Абстракт статті:',
            $abstract,
            '',
            'Дані нагородженого:',
            'ПІБ: '.($awardee->full_name_nominative ?: $awardee->full_name),
            'Посада/звання: '.$awardee->rank,
            'Нагорода: '.$awardee->award->name,
            'Дата указу: '.$awardee->decree->date->format('d.m.Y'),
        ]);
    }
}

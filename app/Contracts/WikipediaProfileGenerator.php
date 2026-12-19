<?php

namespace App\Contracts;

use App\Data\ProfileDraft;
use App\Exceptions\ProfileGenerationException;
use App\Exceptions\ProfileIdentityMismatchException;
use App\Exceptions\WikipediaArticleFetchException;
use App\Models\Awardee;
use App\Services\AiWikipediaProfileGenerator;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(AiWikipediaProfileGenerator::class)]
#[Singleton]
interface WikipediaProfileGenerator
{
    /**
     * Load the Wikipedia article and write a concise biography from its text.
     *
     * @throws WikipediaArticleFetchException when the article cannot be loaded
     * @throws ProfileGenerationException when the agent returns no usable biography
     */
    public function draft(string $articleTitle): ProfileDraft;

    /**
     * Generate the profile for the awardee after confirming the article describes them.
     *
     * @throws WikipediaArticleFetchException when the article cannot be loaded
     * @throws ProfileIdentityMismatchException when the article describes another person
     * @throws ProfileGenerationException when the agent returns no usable biography
     */
    public function generateForAwardee(Awardee $awardee, string $articleTitle): ProfileDraft;

    /**
     * Get the reason the article abstract does not describe the awardee, or null when it does.
     *
     * @throws ProfileGenerationException when the classifier returns an unusable answer
     */
    public function mismatchReason(Awardee $awardee, string $abstract): ?string;
}

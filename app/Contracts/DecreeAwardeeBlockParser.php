<?php

namespace App\Contracts;

use App\Services\PresidentDecreeParser;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(PresidentDecreeParser::class)]
#[Singleton]
interface DecreeAwardeeBlockParser
{
    /**
     * Read the awardees of the normalised text blocks of a decree.
     *
     * @param  list<string>  $blocks
     * @return list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>
     */
    public function getAwardeesFromBlocks(
        array $blocks,
        string $decreeUrl,
        ?string $prizeAwardName = null,
        ?CarbonImmutable $decreeDate = null,
    ): array;
}

<?php

namespace App\Contracts;

use App\Services\SourceAwareDecreeParser;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(SourceAwareDecreeParser::class)]
#[Singleton]
interface DecreeMetaParser
{
    public function getDecreeNumber(string $decreeUrl): string;

    public function getDecreeDate(string $decreeUrl): CarbonImmutable;

    public function isHeroDecree(string $decreeUrl): bool;

    /**
     * Tell whether the decree amends other decrees instead of awarding anybody.
     *
     * The decrees that correct the registry are published under a description of their
     * own ("Про внесення змін до деяких указів Президента України") and carry no awardee
     * of their own, so they are stored apart from the awarding decrees.
     */
    public function isAmendmentDecree(string $decreeUrl): bool;
}

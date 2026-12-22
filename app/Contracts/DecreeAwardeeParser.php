<?php

namespace App\Contracts;

use App\Services\SourceAwareDecreeParser;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(SourceAwareDecreeParser::class)]
#[Singleton]
interface DecreeAwardeeParser
{
    /**
     * Get every awardee mentioned in the decree.
     *
     * @return list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>
     */
    public function getAwardees(string $decreeUrl): array;
}

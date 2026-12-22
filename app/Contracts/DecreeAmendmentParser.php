<?php

namespace App\Contracts;

use App\Services\SourceAwareDecreeParser;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(SourceAwareDecreeParser::class)]
#[Singleton]
interface DecreeAmendmentParser
{
    /**
     * Get the decrees the given amending decree changes.
     *
     * Every entry carries the number and the date the amending decree writes, and the
     * number of the positions it rewrites in that decree. The target decree may be
     * missing from the registry, because the registry does not cover the years before
     * 2019, so the number and the date are returned even when the target is not stored.
     *
     * @return list<array{number: string, date: string, positions_count: int}>
     */
    public function getAmendedDecrees(string $decreeUrl): array;
}

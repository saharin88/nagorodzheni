<?php

namespace App\Contracts;

use App\Services\PresidentAwardDecreeListParser;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(PresidentAwardDecreeListParser::class)]
#[Singleton]
interface AwardDecreeListParser
{
    /**
     * Get the decrees about state awards listed on the search page of the President's site.
     *
     * The list is served newest first, and a search that finds more decrees than a page
     * holds spreads them over several pages. Every page is read, because a search that
     * is narrowed to the recent decrees alone would silently lose the older ones that a
     * broader search brings in.
     *
     * @return list<array{number: string, url: string, date?: string}> the decrees of every page, newest first
     */
    public function getDecrees(string $listUrl): array;
}

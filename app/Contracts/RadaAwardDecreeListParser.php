<?php

namespace App\Contracts;

use App\Services\RadaAwardDecreeListParser as RadaAwardDecreeListParserService;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(RadaAwardDecreeListParserService::class)]
#[Singleton]
interface RadaAwardDecreeListParser
{
    /**
     * Get the documents listed by the classification pages of the Verkhovna Rada site.
     *
     * @return list<array{number: string, url: string, date: string, title: string, type: string, has_text: bool}>
     */
    public function getDecrees(string $listUrl): array;
}

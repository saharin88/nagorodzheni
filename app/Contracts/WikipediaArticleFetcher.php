<?php

namespace App\Contracts;

use App\Data\WikipediaArticleData;
use App\Exceptions\WikipediaArticleFetchException;
use App\Services\WikipediaArticleFetcher as WikipediaArticleFetcherService;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(WikipediaArticleFetcherService::class)]
#[Singleton]
interface WikipediaArticleFetcher
{
    /**
     * Load the full text and the lead image of a Wikipedia article by its title.
     *
     * @throws WikipediaArticleFetchException when the article is missing, disambiguation, empty or unreachable
     */
    public function fetch(string $title): WikipediaArticleData;
}

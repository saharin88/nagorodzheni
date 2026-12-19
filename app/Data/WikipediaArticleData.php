<?php

namespace App\Data;

/**
 * The text, the lead image and the address of a Wikipedia article.
 */
final readonly class WikipediaArticleData
{
    public function __construct(
        public string $title,
        public string $text,
        public ?string $photoUrl = null,
        public ?string $url = null,
    ) {}
}

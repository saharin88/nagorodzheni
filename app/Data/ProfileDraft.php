<?php

namespace App\Data;

/**
 * The profile content generated from a Wikipedia article before it is saved.
 */
final readonly class ProfileDraft
{
    public function __construct(
        public string $articleTitle,
        public string $bio,
        public ?string $photoUrl = null,
        public ?string $wikipediaUrl = null,
    ) {}
}

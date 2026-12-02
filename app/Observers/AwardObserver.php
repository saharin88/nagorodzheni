<?php

namespace App\Observers;

use App\Contracts\AwardSlugGenerator;
use App\Models\Award;

class AwardObserver
{
    public function __construct(
        private readonly AwardSlugGenerator $slugGenerator,
    ) {}

    public function saving(Award $award): void
    {
        if (filled($award->slug)) {
            return;
        }

        $award->slug = $this->slugGenerator->uniqueSlug($award->name, $award);
    }
}

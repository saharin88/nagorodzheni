<?php

namespace App\Observers;

use App\Contracts\AwardSlugGenerator;
use App\Models\Award;

class AwardObserver
{
    public function __construct(
        private readonly AwardSlugGenerator $slugGenerator,
    ) {}

    public function creating(Award $award): void
    {
        if ($award->isDirty('sort')) {
            return;
        }

        $award->sort = (int) Award::query()->max('sort') + 1;
    }

    public function saving(Award $award): void
    {
        if (filled($award->slug)) {
            return;
        }

        $award->slug = $this->slugGenerator->uniqueSlug($award->name, $award);
    }

    /**
     * Remove the replaced or dropped legislative document from the disk.
     *
     * Filament keeps the previous path as the original value of the record, so the
     * document that the award no longer points to is deleted here.
     */
    public function updated(Award $award): void
    {
        if (! $award->wasChanged('legislation_path')) {
            return;
        }

        $previousPath = $award->getOriginal('legislation_path');

        if (is_string($previousPath)) {
            Award::deleteLegislationFiles([$previousPath]);
        }
    }

    /**
     * Remove the legislative document of a deleted award from the disk.
     */
    public function deleted(Award $award): void
    {
        Award::deleteLegislationFiles([$award->legislation_path]);
    }
}

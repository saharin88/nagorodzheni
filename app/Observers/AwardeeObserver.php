<?php

namespace App\Observers;

use App\Contracts\AwardeeSlugGenerator;
use App\Models\Awardee;

class AwardeeObserver
{
    public function __construct(
        private readonly AwardeeSlugGenerator $slugGenerator,
    ) {}

    /**
     * Give a new award record its URL segment.
     *
     * The slug is generated once and then kept: an existing address must not break
     * when the record is updated, and the inflection job, which fills the nominative
     * name long after the import, is an update as well. Clearing the column asks for
     * a new slug on purpose.
     */
    public function saving(Awardee $awardee): void
    {
        if (filled($awardee->slug)) {
            return;
        }

        $awardee->slug = $this->slugGenerator->uniqueSlug($awardee->full_name, $awardee);
    }
}

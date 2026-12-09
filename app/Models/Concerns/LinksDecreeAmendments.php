<?php

namespace App\Models\Concerns;

use App\Models\Decree;
use App\Models\DecreeAmendment;

/**
 * Attach the amendment links that point at a decree once the decree is stored.
 *
 * A decree that amends an awarding decree can name a decree the registry does not
 * have yet, because the registry does not cover the years before 2019. The link
 * keeps the number and the date of such a target, and is attached to the decree as
 * soon as it is stored.
 */
trait LinksDecreeAmendments
{
    protected static function bootLinksDecreeAmendments(): void
    {
        static::created(function (Decree $decree): void {
            DecreeAmendment::query()
                ->whereNull('amended_decree_id')
                ->where('amended_number', $decree->number)
                ->update(['amended_decree_id' => $decree->getKey()]);
        });
    }
}

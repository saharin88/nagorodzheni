<?php

namespace App\Services;

use App\Contracts\AwardSlugGenerator as AwardSlugGeneratorContract;
use App\Models\Award;

/**
 * Slug generator of the awards.
 *
 * Only the configuration lives here: the awards are translated with the fallback
 * "award" when a name has nothing to transliterate. The policy itself is shared
 * through the AbstractSlugGenerator.
 */
final class AwardSlugGenerator extends AbstractSlugGenerator implements AwardSlugGeneratorContract
{
    protected function modelClass(): string
    {
        return Award::class;
    }

    protected function fallback(): string
    {
        return 'award';
    }
}

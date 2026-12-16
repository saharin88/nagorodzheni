<?php

namespace App\Contracts;

use App\Exceptions\DecreeParseException;
use App\Services\AwardDecreeSynchronizer as AwardDecreeSynchronizerService;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(AwardDecreeSynchronizerService::class)]
#[Singleton]
interface AwardDecreeSynchronizer
{
    /**
     * Store the decrees about state awards that the President's site published since the last run,
     * together with the awardees they mention.
     *
     * A date range narrows the searches to the given period, so the decrees of an older
     * period can be retried, while the decrees already stored are left untouched. The dates
     * are given in the Y-m-d format; a missing end date means today.
     *
     * A search that matches no decree is a normal outcome rather than a failure, and a search
     * whose list cannot be read only raises the failed search counter, so that the rest of the
     * decrees are still imported.
     *
     * @return array{added: int, awardees: int, amendments: int, skipped: int, failedSearches: int}
     *
     * @throws DecreeParseException when no decree search can be read
     */
    public function sync(?string $dateFrom = null, ?string $dateTo = null): array;
}

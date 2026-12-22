<?php

namespace App\Contracts;

use App\Exceptions\DecreeParseException;
use App\Services\RadaAwardDecreeSynchronizer as RadaAwardDecreeSynchronizerService;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(RadaAwardDecreeSynchronizerService::class)]
#[Singleton]
interface RadaAwardDecreeSynchronizer
{
    /**
     * Import the award decrees of the given years from the Verkhovna Rada site.
     *
     * @return array{
     *     added: int,
     *     awardees: int,
     *     skipped: int,
     *     noText: int,
     *     failedLists: int,
     *     failedDownloads: int,
     *     zeroAwardees: int
     * }
     *
     * @throws DecreeParseException when none of the classification lists can be read
     */
    public function sync(int $fromYear = 1991, int $toYear = 1999): array;
}

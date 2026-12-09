<?php

namespace App\Contracts;

use App\Models\Decree;
use App\Services\DecreeAmendmentImporter as DecreeAmendmentImporterService;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(DecreeAmendmentImporterService::class)]
#[Singleton]
interface DecreeAmendmentImporter
{
    /**
     * Store the links between the amending decree and the decrees it changes.
     *
     * The links are stored idempotently, so a repeated import keeps the existing mark
     * of the applied corrections. A target the registry does not have yet is linked by
     * its number and is attached to the decree when that decree is stored later.
     *
     * @return int the number of the linked target decrees
     */
    public function import(Decree $amendingDecree): int;
}

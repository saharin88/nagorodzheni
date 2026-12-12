<?php

namespace App\Contracts;

use App\Models\Awardee;
use App\Services\AwardeeSlugGenerator as AwardeeSlugGeneratorService;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

/**
 * Slug generator of the awardees.
 *
 * The marker keeps the dependency of the awardees explicit: any other entity gets its
 * own marker over the same generic contract, so the container never has to guess which
 * model a SlugGenerator works with. The implementation is a thin configuration over the
 * shared AbstractSlugGenerator policy, which transliterates per постанова КМУ № 55.
 *
 * @extends SlugGenerator<Awardee>
 */
#[Bind(AwardeeSlugGeneratorService::class)]
#[Singleton]
interface AwardeeSlugGenerator extends SlugGenerator {}

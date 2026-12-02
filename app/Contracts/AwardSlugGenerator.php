<?php

namespace App\Contracts;

use App\Models\Award;
use App\Services\AwardSlugGenerator as AwardSlugGeneratorService;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

/**
 * Slug generator of the awards.
 *
 * The marker keeps the dependency of the awards explicit: any other entity gets its own
 * marker over the same generic contract, so the container never has to guess which model
 * a SlugGenerator works with. The implementation is a thin configuration over the shared
 * AbstractSlugGenerator policy.
 *
 * @extends SlugGenerator<Award>
 */
#[Bind(AwardSlugGeneratorService::class)]
#[Singleton]
interface AwardSlugGenerator extends SlugGenerator {}

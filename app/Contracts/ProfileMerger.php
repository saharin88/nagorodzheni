<?php

namespace App\Contracts;

use App\Models\Profile;
use App\Services\ProfileMerger as ProfileMergerService;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use InvalidArgumentException;

#[Bind(ProfileMergerService::class)]
#[Singleton]
interface ProfileMerger
{
    /**
     * Merge the given profiles into the one that has the most award records.
     *
     * @param  Collection<int, Profile>  $profiles
     *
     * @throws InvalidArgumentException when fewer than two profiles are given
     */
    public function merge(Collection $profiles): Profile;

    /**
     * Get the profile that should receive the links from the duplicate profiles.
     *
     * @param  Collection<int, Profile>  $profiles
     *
     * @throws InvalidArgumentException when fewer than two profiles are given
     */
    public function getPrimaryProfile(Collection $profiles): Profile;
}

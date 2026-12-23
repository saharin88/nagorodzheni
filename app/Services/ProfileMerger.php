<?php

namespace App\Services;

use App\Contracts\ProfileMerger as ProfileMergerContract;
use App\Models\AwardeeProfile;
use App\Models\Profile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ProfileMerger implements ProfileMergerContract
{
    /**
     * @param  Collection<int, Profile>  $profiles
     */
    public function merge(Collection $profiles): Profile
    {
        $primaryProfile = $this->getPrimaryProfile($profiles);
        $duplicateProfileIds = array_values(array_diff(
            $profiles->pluck('id')->all(),
            [$primaryProfile->getKey()],
        ));

        $photoPaths = Profile::query()
            ->whereKey($duplicateProfileIds)
            ->whereNotNull('photo')
            ->pluck('photo')
            ->filter(fn (mixed $photo): bool => is_string($photo)
                && filled(trim($photo))
                && ! Str::startsWith(trim($photo), ['http://', 'https://']))
            ->map(fn (string $photo): string => trim($photo))
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use ($primaryProfile, $duplicateProfileIds): void {
            AwardeeProfile::query()
                ->whereIn('profile_id', $duplicateProfileIds)
                ->update(['profile_id' => $primaryProfile->getKey()]);

            Profile::query()
                ->whereKey($duplicateProfileIds)
                ->delete();
        });

        if ($photoPaths !== []) {
            $unusedPhotoPaths = array_values(array_filter(
                $photoPaths,
                fn (string $photoPath): bool => ! Profile::query()
                    ->where('photo', $photoPath)
                    ->exists(),
            ));

            if ($unusedPhotoPaths !== []) {
                Storage::disk('public')->delete($unusedPhotoPaths);
            }
        }

        return $primaryProfile;
    }

    /**
     * @param  Collection<int, Profile>  $profiles
     */
    public function getPrimaryProfile(Collection $profiles): Profile
    {
        if ($profiles->count() < 2) {
            throw new InvalidArgumentException(__('Select at least two profiles to merge.'));
        }

        return Profile::query()
            ->whereKey($profiles->pluck('id')->all())
            ->withCount('awardees')
            ->orderByDesc('awardees_count')
            ->orderBy('id')
            ->firstOrFail();
    }
}

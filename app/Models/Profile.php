<?php

namespace App\Models;

use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $title
 * @property string|null $bio
 * @property string|null $photo
 * @property string|null $wikipedia_url
 * @property bool $is_published
 * @property bool $is_ai_generated
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Awardee> $awardees
 */
#[Fillable(['title', 'bio', 'photo', 'wikipedia_url', 'is_published', 'is_ai_generated'])]
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    /**
     * The award records of the person the profile describes.
     *
     * One person may hold several awards, so every award record points at the same
     * profile through the awardee_profile pivot, while an award record references at
     * most one profile.
     *
     * @return BelongsToMany<Awardee, $this>
     */
    public function awardees(): BelongsToMany
    {
        return $this->belongsToMany(Awardee::class, 'awardee_profile');
    }

    /**
     * Whether the photo is a link to an external resource rather than a stored file.
     */
    public function hasExternalPhoto(): bool
    {
        return $this->isExternalPhoto($this->photo);
    }

    /**
     * Get the URL the photo is rendered from.
     *
     * The photo column holds either an external URL or a path on the public disk,
     * so the source is determined by the value itself: a stored file is resolved
     * through the disk, while an external link is used as is.
     */
    public function photoUrl(): ?string
    {
        $photo = trim((string) $this->photo);

        if ($photo === '') {
            return null;
        }

        if ($this->isExternalPhoto($photo)) {
            return $photo;
        }

        return Storage::disk('public')->url($photo);
    }

    /**
     * Match the profile by its title, ignoring the Cyrillic case.
     *
     * SQLite folds only ASCII letters in LIKE, so the Ukrainian-aware lowercasing
     * function of the connection is used there; the other drivers lower the letters
     * themselves. The apostrophes are dropped on both sides, as the query does.
     *
     * @param  Builder<Profile>  $query
     */
    #[Scope]
    protected function searchByTitle(Builder $query, string $search): void
    {
        $needle = mb_strtolower($search, 'UTF-8');
        $needle = str_replace(['’', 'ʼ', '`', '‘', "'"], '', $needle);
        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $needle).'%';

        if (DB::connection()->getDriverName() === 'sqlite') {
            $query->whereRaw("ukrainian_search(title) LIKE ? ESCAPE '\\'", [$pattern]);

            return;
        }

        $query->where('title', 'like', $pattern);
    }

    private function isExternalPhoto(?string $photo): bool
    {
        $photo = trim((string) $photo);

        if (! Str::startsWith($photo, ['http://', 'https://'])) {
            return false;
        }

        return filter_var($photo, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'is_ai_generated' => 'boolean',
        ];
    }
}

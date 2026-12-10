<?php

namespace App\Models;

use App\Models\Concerns\FlushesAwardsCache;
use App\Observers\AwardObserver;
use Database\Factories\AwardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property Carbon|null $established_date
 * @property int $sort
 * @property string|null $image_path
 * @property string|null $legislation_path
 * @property string|null $legislation_url
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $awardees_count
 * @property-read int|null $posthumous_awardees_count
 */
#[Fillable(['name', 'slug', 'description', 'established_date', 'sort', 'image_path', 'legislation_path', 'legislation_url'])]
#[ObservedBy(AwardObserver::class)]
class Award extends Model
{
    /** @use HasFactory<AwardFactory> */
    use FlushesAwardsCache,  HasFactory;

    /**
     * The single award every honorary title of the registry is recorded under.
     *
     * A decree confers the titles themselves — "Заслужений лікар України", "Народний
     * артист України" and so on — and the registry keeps every one of them under this
     * award, so that no title ever becomes an award of its own.
     */
    public const string HONORARY_TITLE_NAME = 'почесне звання України';

    /**
     * The single award every state prize of the registry is recorded under.
     *
     * The law lists several state prizes — the national prizes, the prizes of the
     * President, the state prizes in science, education and so on — and the registry
     * keeps every one of them under this award, the way it keeps every honorary title
     * under the honorary title award.
     */
    public const string STATE_PRIZE_NAME = 'Державна премія України';

    /**
     * The single award the Hero of Ukraine title is recorded under.
     *
     * A decree confers the title itself — with the order "Золота Зірка" or with the
     * order of the State — and the registry keeps every one of those wordings under
     * this award, so the title never becomes an award of its own.
     */
    public const string HERO_OF_UKRAINE_NAME = 'звання Герой України';

    /**
     * The disk the legislative documents of the awards are stored on.
     */
    public const string LEGISLATION_DISK = 'public';

    /**
     * The directory of the legislative documents on the disk.
     */
    public const string LEGISLATION_DIRECTORY = 'awards/legislation';

    /**
     * Awards are addressed by their slug instead of the identifier.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'established_date' => 'immutable_date',
        ];
    }

    /**
     * @return HasMany<Awardee, $this>
     */
    public function awardees(): HasMany
    {
        return $this->hasMany(Awardee::class);
    }

    /**
     * Tell whether the award is the one every honorary title is recorded under.
     */
    public function isHonoraryTitle(): bool
    {
        return $this->name === self::HONORARY_TITLE_NAME;
    }

    /**
     * Tell whether the award is the one every state prize is recorded under.
     */
    public function isStatePrize(): bool
    {
        return $this->name === self::STATE_PRIZE_NAME;
    }

    /**
     * Tell whether the award is the Hero of Ukraine title.
     */
    public function isHeroOfUkraine(): bool
    {
        return $this->name === self::HERO_OF_UKRAINE_NAME;
    }

    /**
     * Tell whether the award is an order (орден).
     *
     * Orders are identified by the "орденом" prefix in their names.
     */
    public function isOrder(): bool
    {
        return str_starts_with(strtolower($this->name), 'орденом');
    }

    /**
     * Tell whether the award has a legislative basis to show.
     *
     * Either a local document, an official external link, or both may be given.
     */
    public function hasLegislation(): bool
    {
        return filled($this->legislation_path) || filled($this->legislation_url);
    }

    /**
     * Get the public URL of the local legislative document, if one is stored.
     */
    public function legislationPdfUrl(): ?string
    {
        if (blank($this->legislation_path)) {
            return null;
        }

        return Storage::disk(self::LEGISLATION_DISK)->url($this->legislation_path);
    }

    /**
     * Delete the given legislative documents from the disk.
     *
     * Blank paths are skipped, so an award without a document needs no guard before
     * the call. Records removed with a mass delete fire no model events, so their
     * documents have to be passed here by the caller.
     *
     * @param  array<int, string|null>  $paths
     */
    public static function deleteLegislationFiles(array $paths): void
    {
        $paths = array_values(array_filter($paths, filled(...)));

        if ($paths === []) {
            return;
        }

        Storage::disk(self::LEGISLATION_DISK)->delete($paths);
    }
}

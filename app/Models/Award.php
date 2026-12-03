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

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property Carbon|null $established_date
 * @property int $sort
 * @property string|null $image_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $awardees_count
 * @property-read int|null $posthumous_awardees_count
 */
#[Fillable(['name', 'slug', 'description', 'established_date', 'sort', 'image_path'])]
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
}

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
}

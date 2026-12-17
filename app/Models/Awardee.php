<?php

namespace App\Models;

use App\Models\Concerns\FlushesAwardsCache;
use App\Observers\AwardeeObserver;
use Database\Factories\AwardeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $decree_id
 * @property int $award_id
 * @property string $slug
 * @property string $full_name
 * @property string|null $full_name_nominative
 * @property string $rank
 * @property bool $is_posthumous
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Decree $decree
 * @property-read Award $award
 * @property-read WikipediaProfile|null $wikipediaProfile
 */
#[Fillable(['decree_id', 'award_id', 'full_name', 'full_name_nominative', 'rank', 'is_posthumous'])]
#[ObservedBy(AwardeeObserver::class)]
class Awardee extends Model
{
    /** @use HasFactory<AwardeeFactory> */
    use FlushesAwardsCache, HasFactory;

    /**
     * Awardees are addressed by the slug instead of the sequential identifier.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsTo<Decree, $this>
     */
    public function decree(): BelongsTo
    {
        return $this->belongsTo(Decree::class);
    }

    /**
     * @return BelongsTo<Award, $this>
     */
    public function award(): BelongsTo
    {
        return $this->belongsTo(Award::class);
    }

    /**
     * The cached lead and image of the person's Wikipedia article.
     *
     * @return HasOne<WikipediaProfile, $this>
     */
    public function wikipediaProfile(): HasOne
    {
        return $this->hasOne(WikipediaProfile::class);
    }

    /**
     * Get the other award records that carry the same name.
     *
     * The names are compared by the form restored to the nominative case, because
     * the decree that confers the title of Hero of Ukraine words the same person in
     * another form than the rest of the list. The inflection job may not have filled
     * that form yet, and then the name as the decree writes it identifies the record.
     *
     * The record of the model itself is left out: the relation answers what else
     * was awarded under the same name, not which records carry it.
     *
     * @return HasMany<Awardee, $this>
     */
    public function namesakes(): HasMany
    {
        $name = blank($this->full_name_nominative) ? 'full_name' : 'full_name_nominative';

        return $this->hasMany(self::class, $name, $name)
            ->whereKeyNot($this->getKey());
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_posthumous' => 'boolean',
        ];
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\FlushesAwardsCache;
use App\Observers\AwardeeObserver;
use Database\Factories\AwardeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Query\Builder as QueryBuilder;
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
 * @property bool $is_deprived
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Decree $decree
 * @property-read Award $award
 * @property-read Profile|null $profile
 * @property-read AwardeeProfile|null $profileLink
 */
#[Fillable(['decree_id', 'award_id', 'full_name', 'full_name_nominative', 'rank', 'is_posthumous', 'is_deprived'])]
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
     * The biographical profile of the person.
     *
     * One award record references at most one profile. The profile describes a
     * person, who may be awarded several times, so it is shared through the
     * awardee_profile pivot: every record of the person points at the same profile.
     *
     * @return HasOneThrough<Profile, AwardeeProfile, $this>
     */
    public function profile(): HasOneThrough
    {
        return $this->hasOneThrough(
            Profile::class,
            AwardeeProfile::class,
            'awardee_id',
            'id',
            'id',
            'profile_id',
        );
    }

    /**
     * The single pivot link of the record, used to write the profile reference.
     *
     * @return HasOne<AwardeeProfile, $this>
     */
    public function profileLink(): HasOne
    {
        return $this->hasOne(AwardeeProfile::class, 'awardee_id');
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
     * Narrow the awardees to the given awards together with their historical predecessors.
     *
     * The predecessors are resolved by a subquery, so the constraint costs no separate
     * database query when the builder is constructed or reused.
     *
     * @param  Builder<Awardee>  $query
     * @param  array<int|string>  $awardIds
     */
    #[Scope]
    protected function ofAwards(Builder $query, array $awardIds): void
    {
        $awardIds = array_values(array_unique(array_filter(
            array_map(static fn (int|string $id): int => (int) $id, $awardIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($awardIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $query) use ($awardIds): void {
            $query
                ->whereIn('awardees.award_id', $awardIds)
                ->orWhereIn('awardees.award_id', static function (QueryBuilder $predecessors) use ($awardIds): void {
                    $predecessors
                        ->select('id')
                        ->from('awards')
                        ->whereIn('successor_id', $awardIds);
                });
        });
    }

    /**
     * Order the awardees by the date of the decree that conferred the award.
     *
     * The awardees whose decrees were signed on the same day are ordered by the
     * number of the decree in the same direction: the newest date keeps the numbers
     * from the largest to the smallest, and the oldest date from the smallest to the
     * largest. The stored number is a string ("1131/2026"), so its ordinal part is
     * compared as an integer, which keeps "1000/2026" after "997/2026".
     *
     * The date and the ordinal are selected under the names the order uses: the
     * cursor pagination turns every order into a comparison on the column, and the
     * query maps an alias back to the expression it stands for. The identifier keeps
     * the order unique, because a decree confers several awards on the same day and
     * the cursor must not skip or repeat a record between the pages.
     *
     * @param  Builder<Awardee>  $query
     */
    #[Scope]
    protected function orderByDecreeDate(Builder $query, string $direction = 'desc'): void
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        $query
            ->join('decrees', 'decrees.id', '=', 'awardees.decree_id')
            // The select names the awardees explicitly, so the identifier and the
            // timestamps of the joined decree do not replace the columns of the model.
            ->addSelect('awardees.*')
            // @phpstan-ignore argument.type (the expression is composed per driver, while Larastan insists on a literal string)
            ->selectRaw(Decree::dateOnlyExpression('decrees.date').' as decree_date')
            // @phpstan-ignore argument.type (the expression is composed per driver, while Larastan insists on a literal string)
            ->selectRaw(Decree::numberOrdinalExpression('decrees.number').' as decree_number_ordinal')
            ->orderBy('decree_date', $direction)
            ->orderBy('decree_number_ordinal', $direction)
            ->orderBy('awardees.id', $direction);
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
            'is_deprived' => 'boolean',
        ];
    }
}

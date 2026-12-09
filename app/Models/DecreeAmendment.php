<?php

namespace App\Models;

use Database\Factories\DecreeAmendmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The link between a decree that amends other decrees and one decree it amends.
 *
 * The link is stored apart from the awardees: the awardees table stays the only
 * source of the award records, while this table records which decree introduced
 * the correction and when the correction reached the registry.
 *
 * @property int $id
 * @property int $amending_decree_id
 * @property int|null $amended_decree_id
 * @property string $amended_number
 * @property Carbon $amended_date
 * @property int $positions_count
 * @property Carbon|null $applied_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Decree $amendingDecree
 * @property-read Decree|null $amendedDecree
 */
#[Fillable([
    'amending_decree_id',
    'amended_decree_id',
    'amended_number',
    'amended_date',
    'positions_count',
    'applied_at',
])]
class DecreeAmendment extends Model
{
    /** @use HasFactory<DecreeAmendmentFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Decree, $this>
     */
    public function amendingDecree(): BelongsTo
    {
        return $this->belongsTo(Decree::class, 'amending_decree_id');
    }

    /**
     * @return BelongsTo<Decree, $this>
     */
    public function amendedDecree(): BelongsTo
    {
        return $this->belongsTo(Decree::class, 'amended_decree_id');
    }

    /**
     * Tell whether the correction has already reached the registry.
     *
     * The note on the amended decree is shown from the applied links only, so that
     * a stored decree never claims a correction it does not carry.
     */
    public function isApplied(): bool
    {
        return $this->applied_at !== null;
    }

    /**
     * Keep the links whose correction has already reached the registry.
     *
     * @param  Builder<DecreeAmendment>  $query
     */
    #[Scope]
    protected function applied(Builder $query): void
    {
        $query->whereNotNull('applied_at');
    }

    /**
     * Keep the links whose correction is still to be made.
     *
     * @param  Builder<DecreeAmendment>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('applied_at');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amended_date' => 'date',
            'applied_at' => 'datetime',
        ];
    }
}

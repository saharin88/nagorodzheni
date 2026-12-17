<?php

namespace App\Models;

use App\Models\Concerns\LinksDecreeAmendments;
use Database\Factories\DecreeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $number
 * @property Carbon $date
 * @property string $url
 * @property bool $is_hero
 * @property bool $is_amendment
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $awardees_count
 * @property-read int|null $posthumous_awardees_count
 * @property-read string $date_only
 * @property-read int $number_ordinal
 * @property-read string $rada_url
 * @property-read string|null $amendment_note
 * @property-read bool|null $has_amendments
 * @property-read bool|null $has_pending_amendments
 * @property-read bool|null $has_applied_amendments
 */
#[Fillable(['number', 'date', 'url', 'is_hero', 'is_amendment'])]
class Decree extends Model
{
    /** @use HasFactory<DecreeFactory> */
    use HasFactory, LinksDecreeAmendments;

    /**
     * @return HasMany<Awardee, $this>
     */
    public function awardees(): HasMany
    {
        return $this->hasMany(Awardee::class);
    }

    /**
     * Get the links to the decrees this decree amends.
     *
     * @return HasMany<DecreeAmendment, $this>
     */
    public function amendmentLinks(): HasMany
    {
        return $this->hasMany(DecreeAmendment::class, 'amending_decree_id');
    }

    /**
     * Get the links of the decrees that amend this decree.
     *
     * @return HasMany<DecreeAmendment, $this>
     */
    public function amendmentReferences(): HasMany
    {
        return $this->hasMany(DecreeAmendment::class, 'amended_decree_id');
    }

    /**
     * Decrees are addressed by their number ("1131/2026") instead of the identifier.
     */
    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /**
     * Get the route key in the form that is safe to use as a URL segment.
     *
     * The number contains a slash, which would split the URL segment, so the slash is
     * replaced with a dash: "1131/2026" becomes "1131-2026".
     */
    public function getRouteKey(): string
    {
        return static::numberToSlug($this->number);
    }

    /**
     * Resolve the URL segment ("1131-2026") back to the stored number ("1131/2026").
     */
    public function resolveRouteBindingQuery(mixed $query, mixed $value, mixed $field = null): mixed
    {
        $targetField = $field ?? $this->getRouteKeyName();

        if ($targetField === $this->getRouteKeyName() && is_string($value)) {
            $value = static::slugToNumber($value);
        }

        return parent::resolveRouteBindingQuery($query, $value, $targetField);
    }

    /**
     * Build the URL segment for a decree number.
     */
    public static function numberToSlug(string $number): string
    {
        return str_replace('/', '-', $number);
    }

    /**
     * Restore the decree number from its URL segment.
     *
     * Only the canonical "<ordinal>-<year>" shape is converted, so anything else is
     * passed through untouched and simply does not match a record.
     */
    public static function slugToNumber(string $slug): string
    {
        return preg_replace('/^(\d+)-(\d{4})$/', '$1/$2', $slug) ?? $slug;
    }

    /**
     * The decree date without the time part.
     *
     * The date column keeps the date both with and without the time part, so the orders
     * that normalise it in SQL expose it under this name, and the cursor pagination reads
     * the value back from here to compare the pages.
     *
     * @return Attribute<string, never>
     */
    protected function dateOnly(): Attribute
    {
        return Attribute::get(fn (): string => $this->date->toDateString());
    }

    /**
     * The ordinal part of the decree number, without the year.
     *
     * The number keeps the year ("1131/2026"), and a string order would place
     * "1000/2026" before "997/2026", so the orders that read the ordinal in SQL expose
     * it under this name, and the cursor pagination reads the value back from here to
     * compare the pages.
     *
     * @return Attribute<int, never>
     */
    protected function numberOrdinal(): Attribute
    {
        return Attribute::get(fn (): int => (int) explode('/', $this->number, 2)[0]);
    }

    /**
     * The address of the decree in the archive of the Verkhovna Rada of Ukraine.
     *
     * The `url` column keeps the president.gov.ua page, whose address ends with a hash
     * that cannot be derived, so it is used as is. The parliament archive addresses a
     * document by the number alone, so this address is built from the number: the decree
     * "460/2008" resolves to https://zakon.rada.gov.ua/laws/show/460/2008.
     *
     * @return Attribute<non-falsy-string, never>
     */
    protected function radaUrl(): Attribute
    {
        return Attribute::get(fn (): string => sprintf(
            '%s/%s',
            rtrim((string) config('services.rada.documents_url'), '/'),
            $this->number,
        ));
    }

    /**
     * Order the decrees by the year and the ordinal encoded in the number column.
     *
     * The column is a string ("997/2026"), so a plain `orderBy` sorts it lexicographically
     * and places "1000/2026" after "997/2026". The year is compared first, because decree
     * numbering restarts every year.
     *
     * @param  Builder<Decree>  $query
     */
    #[Scope]
    protected function orderByNumber(Builder $query, string $direction = 'desc'): void
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        // @phpstan-ignore argument.type (the expression is composed per driver, while Larastan insists on a literal string)
        $query->orderByRaw(sprintf(
            '%s %s, %s %s',
            static::numberYearExpression($query->qualifyColumn('number')),
            $direction,
            static::numberOrdinalExpression($query->qualifyColumn('number')),
            $direction,
        ));
    }

    /**
     * Build the SQL expression that reads the date part out of the date column.
     *
     * The date column keeps the date both with and without the time part, so the
     * orders that compare the calendar days normalise it with this expression.
     */
    public static function dateOnlyExpression(string $column = 'date'): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql' => "CAST({$column} AS DATE)",
            default => "DATE({$column})",
        };
    }

    /**
     * Build the SQL expression that reads the year out of the date column.
     */
    public static function dateYearExpression(string $column = 'date'): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y', {$column})",
            'pgsql' => "to_char({$column}, 'YYYY')",
            default => "YEAR({$column})",
        };
    }

    /**
     * Build the SQL expression that reads the year out of the number column.
     *
     * The column is a string ("997/2026"), so the parts are only comparable numerically
     * after they are read out of it and cast to integers.
     */
    public static function numberYearExpression(string $column = 'number'): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "CAST(substr({$column}, instr({$column} || '/', '/') + 1) AS INTEGER)",
            'pgsql' => "CAST(NULLIF(split_part({$column}, '/', 2), '') AS INTEGER)",
            default => "CAST(SUBSTRING_INDEX({$column}, '/', -1) AS UNSIGNED)",
        };
    }

    /**
     * Build the SQL expression that reads the ordinal out of the number column.
     */
    public static function numberOrdinalExpression(string $column = 'number'): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "CAST(substr({$column}, 1, instr({$column} || '/', '/') - 1) AS INTEGER)",
            'pgsql' => "CAST(NULLIF(split_part({$column}, '/', 1), '') AS INTEGER)",
            default => "CAST(SUBSTRING_INDEX({$column}, '/', 1) AS UNSIGNED)",
        };
    }

    /**
     * Build the note that tells the visitors which decree amended this one.
     *
     * The decrees that correct the registry are stored apart from the awardees they
     * correct, so the note is generated from the links of the decrees that amend this
     * one. Only the applied links are shown: a stored link means the correction is
     * known, while the applied mark means it has reached the registry.
     *
     * @return Attribute<string|null, never>
     */
    protected function amendmentNote(): Attribute
    {
        return Attribute::get(function (): ?string {
            $this->loadMissing('amendmentReferences.amendingDecree');

            $applied = $this->amendmentReferences
                ->filter(fn (DecreeAmendment $link): bool => $link->isApplied())
                ->sortBy(fn (DecreeAmendment $link): string => sprintf(
                    '%s-%010d',
                    $link->amendingDecree->date->toDateString(),
                    $link->amendingDecree->getKey(),
                ));

            if ($applied->isEmpty()) {
                return null;
            }

            return $applied
                ->map(fn (DecreeAmendment $link): string => __(
                    'Is amended by the Decree of the President of Ukraine of :date No. :number',
                    [
                        'date' => $link->amendingDecree->date->format('d.m.Y'),
                        'number' => $link->amendingDecree->number,
                    ],
                ))
                ->implode("\n");
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'is_hero' => 'boolean',
            'is_amendment' => 'boolean',
        ];
    }
}

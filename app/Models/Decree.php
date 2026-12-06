<?php

namespace App\Models;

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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $awardees_count
 * @property-read int|null $posthumous_awardees_count
 * @property-read string $rada_url
 */
#[Fillable(['number', 'date', 'url', 'is_hero'])]
class Decree extends Model
{
    /** @use HasFactory<DecreeFactory> */
    use HasFactory;

    /**
     * @return HasMany<Awardee, $this>
     */
    public function awardees(): HasMany
    {
        return $this->hasMany(Awardee::class);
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

        [$yearExpression, $ordinalExpression] = match (DB::connection()->getDriverName()) {
            'sqlite' => [
                "CAST(substr(number, instr(number || '/', '/') + 1) AS INTEGER)",
                "CAST(substr(number, 1, instr(number || '/', '/') - 1) AS INTEGER)",
            ],
            'pgsql' => [
                "CAST(NULLIF(split_part(number, '/', 2), '') AS INTEGER)",
                "CAST(NULLIF(split_part(number, '/', 1), '') AS INTEGER)",
            ],
            default => [
                "CAST(SUBSTRING_INDEX(number, '/', -1) AS UNSIGNED)",
                "CAST(SUBSTRING_INDEX(number, '/', 1) AS UNSIGNED)",
            ],
        };

        $query->orderByRaw("{$yearExpression} {$direction}, {$ordinalExpression} {$direction}");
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
        ];
    }
}

<?php

namespace App\Models;

use App\Enums\AwardType;
use App\Models\Concerns\FlushesAwardsCache;
use App\Observers\AwardObserver;
use Database\Factories\AwardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property AwardType $type
 * @property string|null $description
 * @property Carbon|null $established_date
 * @property int|null $successor_id
 * @property int $sort
 * @property string|null $image_path
 * @property string|null $legislation_path
 * @property string|null $legislation_url
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $awardees_count
 * @property-read int|null $posthumous_awardees_count
 * @property-read Award|null $successor
 */
#[Fillable(['name', 'slug', 'type', 'description', 'established_date', 'successor_id', 'sort', 'image_path', 'legislation_path', 'legislation_url'])]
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
            'type' => AwardType::class,
            'established_date' => 'immutable_date',
        ];
    }

    /**
     * Determine the state award type from the wording of the award name.
     *
     * The decrees name every award the registry does not group under a single
     * record, so a newly imported award takes its type from its name.
     */
    public static function typeFromName(string $name): ?AwardType
    {
        $normalized = mb_strtolower(trim($name));

        return match (true) {
            str_starts_with($normalized, 'орден') => AwardType::Order,
            str_starts_with($normalized, 'медал') => AwardType::Medal,
            str_contains($normalized, 'іменна вогнепальна зброя') => AwardType::NamedFirearm,
            str_starts_with($normalized, 'відзнак') && str_contains($normalized, 'президента україни') => AwardType::PresidentialDistinction,
            str_starts_with($normalized, 'звання герой україни'),
            str_starts_with($normalized, 'герой україни') => AwardType::HeroOfUkraine,
            str_starts_with($normalized, 'почесне звання'),
            $normalized === 'мати-героїня',
            str_starts_with($normalized, 'заслужений '),
            str_starts_with($normalized, 'народний ') => AwardType::HonoraryTitle,
            str_starts_with($normalized, 'державна премія'),
            str_starts_with($normalized, 'національна премія') => AwardType::StatePrize,
            default => null,
        };
    }

    /**
     * @return HasMany<Awardee, $this>
     */
    public function awardees(): HasMany
    {
        return $this->hasMany(Awardee::class);
    }

    /**
     * @return BelongsTo<Award, $this>
     */
    public function successor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'successor_id');
    }

    /**
     * @return HasMany<Award, $this>
     */
    public function predecessors(): HasMany
    {
        return $this->hasMany(self::class, 'successor_id');
    }

    /**
     * @param  Builder<Award>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->whereNull('successor_id');
    }

    /**
     * Expand selected award IDs with their historical predecessors.
     *
     * The expansion is directional: a historical predecessor is counted under its
     * current successor, while the historical award itself keeps only its own records.
     *
     * @param  list<int>  $awardIds
     * @return list<int>
     */
    public static function expandFilterAwardIds(array $awardIds): array
    {
        $awardIds = array_values(array_unique(array_filter(
            array_map(static fn (int|string $id): int => (int) $id, $awardIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($awardIds === []) {
            return [];
        }

        $predecessorIds = self::query()
            ->whereIn('successor_id', $awardIds)
            ->pluck('id')
            ->map(static fn (int|string $id): int => (int) $id)
            ->all();

        return array_values(array_unique([...$awardIds, ...$predecessorIds]));
    }

    /**
     * Query the awardees of the award together with its historical predecessors.
     *
     * @return Builder<Awardee>
     */
    public function awardeesQuery(): Builder
    {
        return Awardee::query()->ofAwards([(int) $this->getKey()]);
    }

    /**
     * Select the effective awardee counts of every award.
     *
     * A current award counts the awardees of its historical predecessors as well,
     * while a historical award counts only the records conferred by itself.
     *
     * @param  Builder<Award>  $query
     */
    #[Scope]
    protected function withAwardeeCounts(Builder $query): void
    {
        $effectiveCount = static function (bool $posthumousOnly = false): Builder {
            return Awardee::query()
                ->selectRaw('COUNT(*)')
                ->when(
                    $posthumousOnly,
                    fn (Builder $awardees): Builder => $awardees->where('awardees.is_posthumous', true),
                )
                ->where(function (Builder $awardees): void {
                    $awardees
                        ->whereColumn('awardees.award_id', 'awards.id')
                        ->orWhereIn('awardees.award_id', static function (QueryBuilder $predecessors): void {
                            $predecessors
                                ->select('predecessor_awards.id')
                                ->from('awards as predecessor_awards')
                                ->whereColumn('predecessor_awards.successor_id', 'awards.id');
                        });
                });
        };

        $query
            ->addSelect('awards.*')
            ->selectSub($effectiveCount(), 'awardees_count')
            ->selectSub($effectiveCount(true), 'posthumous_awardees_count');
    }

    /**
     * Tell whether the award is the one every honorary title is recorded under.
     */
    public function isHonoraryTitle(): bool
    {
        return $this->type === AwardType::HonoraryTitle;
    }

    /**
     * Tell whether the award is the one every state prize is recorded under.
     */
    public function isStatePrize(): bool
    {
        return $this->type === AwardType::StatePrize;
    }

    /**
     * Tell whether the award is the Hero of Ukraine title.
     */
    public function isHeroOfUkraine(): bool
    {
        return $this->type === AwardType::HeroOfUkraine;
    }

    /**
     * Tell whether the award is an order (орден).
     */
    public function isOrder(): bool
    {
        return $this->type === AwardType::Order;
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

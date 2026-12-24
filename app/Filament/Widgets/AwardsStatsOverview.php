<?php

namespace App\Filament\Widgets;

use App\Enums\AwardType;
use App\Models\Award;
use App\Models\Awardee;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AwardsStatsOverview extends StatsOverviewWidget
{
    public const string CACHE_KEY = 'filament.awards.stats-overview.v5';

    /**
     * The award types the overview shows as a single aggregated card.
     *
     * The honorary titles and state prizes are separate awards in the registry, so
     * they can be listed, filtered and ranked one by one, while the overview keeps
     * one stat per kind of the state award. The image of each aggregated card is the
     * emblem of the generalized award the registry used to keep them under.
     *
     * @var array<string, array{label: string, image_path: string}>
     */
    private const array AGGREGATED_TYPES = [
        AwardType::HonoraryTitle->value => [
            'label' => 'Honorary titles of Ukraine',
            'image_path' => 'award-images/award-29.webp',
        ],
        AwardType::StatePrize->value => [
            'label' => 'State prizes of Ukraine',
            'image_path' => 'award-images/award-278.webp',
        ],
    ];

    protected static ?bool $isLazyLoaded = false;

    protected ?string $pollingInterval = null;

    protected function getColumns(): array
    {
        return [
            '@xl' => 3,
            '!@lg' => 3,
        ];
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $stats = [];

        foreach ($this->getAwardsWithAwardeeCounts() as $award) {
            $imageUrl = $this->getImageUrl($award['image_path']);

            $stat = Stat::make(Str::ucfirst($award['name']), (int) $award['awardees_count'])
                ->view('filament.widgets.awards-stats-overview-stat', [
                    'awardImageUrl' => $imageUrl ? $imageUrl.'?v='.$award['updated_at'] : null,
                ])
                ->url($this->getAwardUrl($award));

            if ($award['posthumous_awardees_count'] > 0) {
                $stat->description(__('(:count posthumous)', ['count' => $award['posthumous_awardees_count']]));
            }

            $stats[] = $stat;
        }

        return $stats;
    }

    protected function getImageUrl(?string $imagePath): ?string
    {
        if (blank($imagePath)) {
            return null;
        }

        $disk = Storage::disk('public');

        return $disk->exists($imagePath)
            ? $disk->url($imagePath)
            : null;
    }

    /**
     * @return array<int, array{id: int|null, name: string, slug: string|null, award_type: string|null, image_path: string|null, awardees_count: int, posthumous_awardees_count: int, updated_at: int}>
     */
    protected function getAwardsWithAwardeeCounts(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(5), function (): array {
            $awardeeCounts = Awardee::query()
                ->join('awards as awarded_awards', 'awarded_awards.id', '=', 'awardees.award_id')
                ->selectRaw('COALESCE(awarded_awards.successor_id, awarded_awards.id) AS effective_award_id')
                ->selectRaw('COUNT(*) AS awardees_count')
                ->selectRaw('SUM(CASE WHEN awardees.is_posthumous THEN 1 ELSE 0 END) AS posthumous_awardees_count')
                ->groupBy('effective_award_id');

            $awards = Award::query()
                ->current()
                ->joinSub($awardeeCounts, 'awardee_counts', 'awards.id', '=', 'awardee_counts.effective_award_id')
                ->select([
                    'awards.id',
                    'awards.name',
                    'awards.slug',
                    'awards.type',
                    'awards.image_path',
                    'awards.updated_at',
                ])
                ->selectRaw('COALESCE(awardee_counts.awardees_count, 0) AS awardees_count')
                ->selectRaw('COALESCE(awardee_counts.posthumous_awardees_count, 0) AS posthumous_awardees_count')
                ->withCasts([
                    'updated_at' => 'timestamp',
                ])
                ->orderBy('awards.sort')
                ->orderBy('awards.name')
                ->get();

            $totals = [];

            foreach ($awards as $award) {
                $type = $award->type->value;

                if (! array_key_exists($type, self::AGGREGATED_TYPES)) {
                    continue;
                }

                $total = $totals[$type] ?? [
                    'awardees_count' => 0,
                    'posthumous_awardees_count' => 0,
                    'updated_at' => 0,
                ];

                $awardeesCount = (int) $award->awardees_count;
                $posthumousAwardeesCount = (int) $award->posthumous_awardees_count;
                $updatedAt = $award->updated_at;
                $updatedAtTimestamp = $updatedAt instanceof \DateTimeInterface
                    ? $updatedAt->getTimestamp()
                    : (int) $updatedAt;

                $total['awardees_count'] += $awardeesCount;
                $total['posthumous_awardees_count'] += $posthumousAwardeesCount;
                $total['updated_at'] = max($total['updated_at'], $updatedAtTimestamp);
                $totals[$type] = $total;
            }

            $rows = [];
            $emittedTypes = [];

            foreach ($awards as $award) {
                $type = $award->type->value;

                if (array_key_exists($type, self::AGGREGATED_TYPES)) {
                    if (isset($emittedTypes[$type])) {
                        continue;
                    }

                    $emittedTypes[$type] = true;
                    $total = $totals[$type] ?? [
                        'awardees_count' => 0,
                        'posthumous_awardees_count' => 0,
                        'updated_at' => 0,
                    ];

                    $rows[] = [
                        'id' => null,
                        'name' => __(self::AGGREGATED_TYPES[$type]['label']),
                        'slug' => null,
                        'award_type' => $type,
                        'image_path' => self::AGGREGATED_TYPES[$type]['image_path'],
                        'awardees_count' => $total['awardees_count'],
                        'posthumous_awardees_count' => $total['posthumous_awardees_count'],
                        'updated_at' => $total['updated_at'],
                    ];

                    continue;
                }

                $updatedAt = $award->updated_at;

                $rows[] = [
                    'id' => (int) $award->getKey(),
                    'name' => (string) $award->name,
                    'slug' => (string) $award->slug,
                    'award_type' => null,
                    'image_path' => $award->image_path,
                    'awardees_count' => (int) $award->awardees_count,
                    'posthumous_awardees_count' => (int) $award->posthumous_awardees_count,
                    'updated_at' => $updatedAt instanceof \DateTimeInterface ? $updatedAt->getTimestamp() : (int) $updatedAt,
                ];
            }

            return $rows;
        });
    }

    /**
     * Link the stat to the award page of the panel in use, so the widget is not tied to one panel.
     *
     * Panels without an award view page (the admin panel) keep linking to the awardees list
     * filtered by the award, which is the only award-scoped page they have. The aggregated
     * cards of the honorary titles and state prizes have no award page of their own, so
     * they link to the awardees list filtered by the award type.
     *
     * @param  array{id: int|null, slug: string|null, award_type: string|null}  $award
     */
    protected function getAwardUrl(array $award): ?string
    {
        if ($award['award_type'] !== null) {
            return $this->getAwardeesUrlByType($award['award_type']);
        }

        $panel = Filament::getCurrentPanel();

        if ($panel === null || $award['slug'] === null) {
            return null;
        }

        $awardResource = $panel->getModelResource(Award::class);

        if (is_subclass_of($awardResource, Resource::class) && $awardResource::hasPage('view')) {
            return $awardResource::getUrl('view', ['record' => $award['slug']]);
        }

        return $award['id'] === null ? null : $this->getAwardeesUrl($award['id']);
    }

    /**
     * Resolve the awardee list of the panel in use, so the widget is not tied to one panel.
     */
    protected function getAwardeesUrl(int $awardId): ?string
    {
        $panel = Filament::getCurrentPanel();

        if ($panel === null || $panel->getModelResource(Awardee::class) === null) {
            return null;
        }

        return $panel->getResourceUrl(Awardee::class, 'index', [
            'filters' => [
                'award' => [
                    'values' => [$awardId],
                ],
            ],
        ]);
    }

    /**
     * Resolve the awardee list of the panel filtered by the type of the state award.
     */
    protected function getAwardeesUrlByType(string $awardType): ?string
    {
        $panel = Filament::getCurrentPanel();

        if ($panel === null || $panel->getModelResource(Awardee::class) === null) {
            return null;
        }

        return $panel->getResourceUrl(Awardee::class, 'index', [
            'filters' => [
                'award_type' => [
                    'values' => [$awardType],
                ],
            ],
        ]);
    }
}

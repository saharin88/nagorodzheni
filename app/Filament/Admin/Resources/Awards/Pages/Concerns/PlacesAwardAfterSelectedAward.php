<?php

namespace App\Filament\Admin\Resources\Awards\Pages\Concerns;

use App\Contracts\AwardSorter;
use App\Models\Award;

/**
 * Applies the "Place after" form field once the award is stored.
 *
 * The field is not a column of the award: it only carries the award that the
 * administrator selected as the position anchor, so it is removed from the data
 * before the record is saved and the sorting is changed afterwards.
 */
trait PlacesAwardAfterSelectedAward
{
    private ?int $placeAfterAnchorId = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function capturePlaceAfterAnchor(array $data): array
    {
        $anchorId = $data['place_after_id'] ?? null;

        $this->placeAfterAnchorId = filled($anchorId) ? (int) $anchorId : null;

        unset($data['place_after_id']);

        return $data;
    }

    protected function placeAwardAfterSelectedAnchor(): void
    {
        $anchorId = $this->placeAfterAnchorId;

        if ($anchorId === null || ! $this->record instanceof Award) {
            return;
        }

        $anchor = Award::query()->find($anchorId);

        if ($anchor instanceof Award) {
            app(AwardSorter::class)->placeAfter($this->record, $anchor);
        }
    }
}

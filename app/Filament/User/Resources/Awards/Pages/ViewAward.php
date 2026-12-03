<?php

namespace App\Filament\User\Resources\Awards\Pages;

use App\Filament\User\Resources\Awards\AwardResource;
use App\Models\Award;
use Filament\Resources\Pages\ViewRecord;

/**
 * @property Award $record
 */
class ViewAward extends ViewRecord
{
    protected static string $resource = AwardResource::class;

    /**
     * Name the page after what was done with the award it shows.
     *
     * An order and a medal are awarded, a state prize is approved and an honorary title
     * is conferred, so the general wording would read wrong for the two awards the
     * registry gathers the prizes and the titles under.
     */
    public function getTitle(): string
    {
        $arguments = ['award' => $this->record->name];

        return match (true) {
            $this->record->isStatePrize() => __('Prize awarded: :award', $arguments),
            $this->record->isHonoraryTitle() => __('Title conferred: :award', $arguments),
            default => __('Awardees :award', $arguments),
        };
    }
}

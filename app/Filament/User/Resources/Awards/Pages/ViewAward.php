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

    public function getTitle(): string
    {
        return __('Awardees :award', ['award' => $this->record->name]);
    }
}

<?php

namespace App\Filament\User\Resources\Decrees\Pages;

use App\Filament\User\Resources\Decrees\DecreeResource;
use App\Models\Decree;
use Filament\Resources\Pages\ViewRecord;

/**
 * @property Decree $record
 */
class ViewDecree extends ViewRecord
{
    protected static string $resource = DecreeResource::class;

    public function getTitle(): string
    {
        return __('Decree #:number', ['number' => $this->record->number]);
    }
}

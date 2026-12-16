<?php

namespace App\Filament\User\Resources\Awards\Pages;

use App\Filament\User\Resources\Awards\AwardResource;
use App\Models\Award;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Illuminate\Support\Str;

/**
 * @property Award $record
 */
class ViewAward extends ViewRecord
{
    use RestrictsFileUploadsToSchemaComponents;

    protected static string $resource = AwardResource::class;

    /**
     * Name the page after the award it shows, capitalized as a heading.
     *
     * Every award name is stored in the nominative case, so the page title is the
     * award name alone.
     */
    public function getTitle(): string
    {
        return Str::ucfirst($this->record->name);
    }
}

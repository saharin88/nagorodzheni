<?php

namespace App\Filament\User\Resources\Awards\Pages;

use App\Filament\User\Resources\Awards\AwardResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;

class ListAwards extends ListRecords
{
    use RestrictsFileUploadsToSchemaComponents;

    protected static string $resource = AwardResource::class;
}

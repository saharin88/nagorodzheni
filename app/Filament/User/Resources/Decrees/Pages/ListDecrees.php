<?php

namespace App\Filament\User\Resources\Decrees\Pages;

use App\Filament\User\Resources\Decrees\DecreeResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;

class ListDecrees extends ListRecords
{
    use RestrictsFileUploadsToSchemaComponents;

    protected static string $resource = DecreeResource::class;
}

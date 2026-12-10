<?php

namespace App\Filament\User\Resources\Awardees\Pages;

use App\Filament\User\Resources\Awardees\AwardeeResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;

class ListAwardees extends ListRecords
{
    use RestrictsFileUploadsToSchemaComponents;

    protected static string $resource = AwardeeResource::class;
}

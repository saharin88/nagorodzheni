<?php

namespace App\Filament\User\Resources\Awardees\Pages;

use App\Filament\Concerns\RecoversFromStaleCursor;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;

class ListAwardees extends ListRecords
{
    use RecoversFromStaleCursor;
    use RestrictsFileUploadsToSchemaComponents;

    protected static string $resource = AwardeeResource::class;

    public function getTitle(): string
    {
        return __('Awardees');
    }

    public function getHeading(): string
    {
        return __('Awarded');
    }
}

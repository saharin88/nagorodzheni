<?php

namespace App\Filament\Admin\Resources\Awardees\Pages;

use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAwardee extends CreateRecord
{
    protected static string $resource = AwardeeResource::class;

    public function getTitle(): string
    {
        return __('Add awardee');
    }

    protected static bool $canCreateAnother = false;
}

<?php

namespace App\Filament\User\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;

class Dashboard extends BaseDashboard
{
    use RestrictsFileUploadsToSchemaComponents;

    public function getTitle(): string
    {
        return '';
    }

    public static function getNavigationIcon(): ?string
    {
        return null;
    }
}

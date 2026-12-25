<?php

namespace App\Filament\Admin\Resources\Awardees\Pages;

use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Concerns\ReadsSingleSelectedTableFilter;
use App\Filament\Concerns\RecoversFromStaleCursor;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAwardees extends ListRecords
{
    use ReadsSingleSelectedTableFilter;
    use RecoversFromStaleCursor;

    protected static string $resource = AwardeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('Add awardee'))
                ->url(fn (): string => AwardeeResource::getUrl('create', $this->getCreateFilterParameters())),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function getCreateFilterParameters(): array
    {
        return array_filter([
            CreateAwardee::DECREE_QUERY_PARAMETER => self::getSingleSelectedFilterId($this, 'decree'),
            CreateAwardee::AWARD_QUERY_PARAMETER => self::getSingleSelectedFilterId($this, 'award'),
        ], static fn (?int $id): bool => $id !== null);
    }
}

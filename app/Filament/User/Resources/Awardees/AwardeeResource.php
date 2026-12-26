<?php

namespace App\Filament\User\Resources\Awardees;

use App\Filament\Traits\HasFilterableUrls;
use App\Filament\Traits\IsReadOnlyResource;
use App\Filament\User\Resources\Awardees\Pages\ListAwardees;
use App\Filament\User\Resources\Awardees\Pages\ViewAwardee;
use App\Filament\User\Resources\Awardees\RelationManagers\NamesakesRelationManager;
use App\Filament\User\Resources\Awardees\Schemas\AwardeeInfolist;
use App\Filament\User\Resources\Awardees\Tables\AwardeesTable;
use App\Models\Awardee;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AwardeeResource extends Resource
{
    use HasFilterableUrls;
    use IsReadOnlyResource;

    protected static ?string $model = Awardee::class;

    protected static ?string $recordTitleAttribute = 'full_name';

    protected static ?string $slug = 'nahorodzheno';

    protected static ?bool $shouldSplitGlobalSearchTerms = false;

    public static function getNavigationLabel(): string
    {
        return __('Awardees');
    }

    public static function getModelLabel(): string
    {
        return __('Awardees');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Awardees');
    }

    public static function table(Table $table): Table
    {
        return AwardeesTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return AwardeeInfolist::configure($schema);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['award.successor', 'decree', 'profile']);
    }

    public static function getRelations(): array
    {
        return [
            NamesakesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAwardees::route('/'),
            'view' => ViewAwardee::route('/{record}'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return [
            'full_name',
            'full_name_nominative',
        ];
    }

    /**
     * @param  Awardee  $record
     */
    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->full_name_nominative ?? $record->full_name;
    }

    /**
     * @param  Awardee  $record
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        // Filament renders a non-associative (list) details array as values only — the
        // global-search view checks Arr::isAssoc() before printing the label. The vendor
        // docblock is narrower than that runtime behaviour, hence the local suppression.
        // @phpstan-ignore return.type (list shape is intentional: only the award name is shown)
        return [
            $record->award->name.trim(
                ($record->is_posthumous ? ' '.__('(posthumous)') : '')
                .($record->is_deprived ? ' '.__('(deprived)') : '')
            ),
        ];
    }

    /**
     * @param  Awardee  $record
     */
    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::getUrl('view', ['record' => $record]);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with(['award.successor']);
    }
}

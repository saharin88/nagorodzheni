<?php

namespace App\Filament\User\Resources\Decrees;

use App\Filament\Traits\HasFilterableUrls;
use App\Filament\Traits\IsReadOnlyResource;
use App\Filament\User\Resources\Decrees\Pages\ListDecrees;
use App\Filament\User\Resources\Decrees\Pages\ViewDecree;
use App\Filament\User\Resources\Decrees\RelationManagers\AwardeesRelationManager;
use App\Filament\User\Resources\Decrees\Schemas\DecreeInfolist;
use App\Filament\User\Resources\Decrees\Tables\DecreesTable;
use App\Models\Decree;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class DecreeResource extends Resource
{
    use HasFilterableUrls;
    use IsReadOnlyResource;

    protected static ?string $model = Decree::class;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $slug = 'ukazy';

    public static function getNavigationLabel(): string
    {
        return __('Decrees');
    }

    public static function getModelLabel(): string
    {
        return __('Decree');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Decrees');
    }

    public static function table(Table $table): Table
    {
        return DecreesTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return DecreeInfolist::configure($schema);
    }

    public static function getRelations(): array
    {
        return [
            AwardeesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDecrees::route('/'),
            'view' => ViewDecree::route('/{record}'),
        ];
    }
}

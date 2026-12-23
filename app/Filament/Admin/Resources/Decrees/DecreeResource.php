<?php

namespace App\Filament\Admin\Resources\Decrees;

use App\Filament\Admin\Resources\Decrees\Pages\ListDecrees;
use App\Filament\Admin\Resources\Decrees\Pages\ViewDecree;
use App\Filament\Admin\Resources\Decrees\RelationManagers\AwardeesRelationManager;
use App\Filament\Admin\Resources\Decrees\Schemas\DecreeForm;
use App\Filament\Admin\Resources\Decrees\Schemas\DecreeInfolist;
use App\Filament\Admin\Resources\Decrees\Tables\DecreesTable;
use App\Filament\Traits\HasFilterableUrls;
use App\Models\Decree;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

class DecreeResource extends Resource
{
    use HasFilterableUrls;

    protected static ?string $model = Decree::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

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

    public static function form(Schema $schema): Schema
    {
        return DecreeForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return DecreeInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DecreesTable::configure($table);
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    /**
     * A decree that still has award records cannot be deleted.
     *
     * The awardees table restricts the decree foreign key on delete, so the panel
     * must not offer an action the database refuses.
     *
     * @param  Decree  $record
     */
    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        if ($record->awardees()->exists()) {
            return Response::deny(__('A decree with awardees cannot be deleted.'));
        }

        return static::getAuthorizationResponse('delete', $record);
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

<?php

namespace App\Filament\Admin\Resources\Awards;

use App\Filament\Admin\Resources\Awards\Pages\CreateAward;
use App\Filament\Admin\Resources\Awards\Pages\EditAward;
use App\Filament\Admin\Resources\Awards\Pages\ListAwards;
use App\Filament\Admin\Resources\Awards\RelationManagers\AwardeesRelationManager;
use App\Filament\Admin\Resources\Awards\Schemas\AwardForm;
use App\Filament\Admin\Resources\Awards\Tables\AwardsTable;
use App\Filament\Traits\HasFilterableUrls;
use App\Models\Award;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

class AwardResource extends Resource
{
    use HasFilterableUrls;

    protected static ?string $model = Award::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    public static function getNavigationLabel(): string
    {
        return __('Awards');
    }

    public static function getModelLabel(): string
    {
        return __('Award');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Awards');
    }

    public static function form(Schema $schema): Schema
    {
        return AwardForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AwardsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            AwardeesRelationManager::class,
        ];
    }

    /**
     * An award that still has award records cannot be deleted.
     *
     * The awardees table restricts the award foreign key on delete, so the panel
     * must not offer an action the database refuses. Awards are merged instead.
     *
     * @param  Award  $record
     */
    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        if ($record->awardees()->exists()) {
            return Response::deny(__('An award with awardees cannot be deleted. Merge it with another award instead.'));
        }

        return static::getAuthorizationResponse('delete', $record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAwards::route('/'),
            'create' => CreateAward::route('/create'),
            'edit' => EditAward::route('/{record}/edit'),
        ];
    }
}

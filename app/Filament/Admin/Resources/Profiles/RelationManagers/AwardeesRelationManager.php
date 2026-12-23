<?php

namespace App\Filament\Admin\Resources\Profiles\RelationManagers;

use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\Concerns\SortsAwardeesByDecreeDate;
use App\Filament\User\Resources\Awardees\AwardeeResource as UserAwardeeResource;
use App\Models\Awardee;
use Filament\Actions\Action;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AwardeesRelationManager extends RelationManager
{
    use SortsAwardeesByDecreeDate;

    protected static string $relationship = 'awardees';

    protected static ?string $inverseRelationship = 'profile';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Awardees');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('full_name')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['award', 'decree']))
            ->recordUrl(fn (Awardee $record): string => AwardeeResource::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('full_name')
                    ->label(__('Awardee full name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('rank')
                    ->label(__('Rank'))
                    ->searchable()
                    ->sortable()
                    ->limit(50)
                    ->tooltip(fn (?string $state): ?string => filled($state) ? $state : null)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('award.name')
                    ->label(__('Award'))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('decree.number')
                    ->label(__('Decree number'))
                    ->alignCenter()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('decree.date')
                    ->label(__('Decree date'))
                    ->alignCenter()
                    ->sortable(query: self::decreeDateSortQuery())
                    ->date()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([
                AttachAction::make('attach')
                    ->multiple()
                    ->attachAnother(false)
                    ->recordTitleAttribute('full_name')
                    ->recordTitle(fn (Awardee $record): string => self::awardeeTitle($record))
                    ->recordSelectSearchColumns(['full_name', 'full_name_nominative'])
                    ->recordSelectOptionsQuery(fn (Builder $query): Builder => $query
                        ->whereDoesntHave('profileLink')
                        ->with(['award', 'decree'])
                        ->orderBy('full_name')),
            ])
            ->recordActions([
                Action::make('viewInUserPanel')
                    ->tooltip(__('View in user panel'))
                    ->hiddenLabel()
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (Awardee $record): string => UserAwardeeResource::getUrl(
                        'view',
                        ['record' => $record],
                        panel: 'user',
                    ), shouldOpenInNewTab: true),
                DetachAction::make()
                    ->tooltip(__('filament-actions::detach.single.label'))
                    ->hiddenLabel(),
            ])
            ->toolbarActions([
                DetachBulkAction::make(),
            ]);
    }

    private static function awardeeTitle(Awardee $awardee): string
    {
        $name = $awardee->full_name_nominative ?: $awardee->full_name;

        return $name.' — '.$awardee->award->name.', '.$awardee->decree->number;
    }
}

<?php

namespace App\Filament\User\Resources\Decrees\RelationManagers;

use App\Filament\User\Resources\Awards\AwardResource;
use App\Models\Awardee;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lists the awardees of a single decree for the visitors of the public panel.
 *
 * The table mirrors the awardee resource; Filament renders it read-only
 * because it is displayed on a view page.
 */
class AwardeesRelationManager extends RelationManager
{
    use RestrictsFileUploadsToSchemaComponents;

    protected static string $relationship = 'awardees';

    public function table(Table $table): Table
    {
        return $table
            ->paginated([5, 10, 20])
            ->defaultPaginationPageOption(10)
            ->paginationMode(PaginationMode::Cursor)
            ->searchDebounce('750ms')
            ->heading(null)
            ->recordTitleAttribute('full_name')
            ->defaultSort('full_name')
            ->defaultPaginationPageOption(25)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('award'))
            ->columns([
                TextColumn::make('rank')
                    ->label(__('Rank'))
                    ->alignCenter()
                    ->limit(length: 30)
                    ->tooltip(fn (?string $state): ?string => mb_strlen($state ?? '') > 30 ? $state : null)
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('full_name')
                    ->label(__('Awardee full name'))
                    ->suffix(fn (Awardee $record): string => $record->is_posthumous ? ' '.__('(posthumous)') : '')
                    ->searchable()
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return match (strtolower($direction)) {
                            'desc' => $query->orderByRaw('full_name COLLATE UKRAINIAN_CI desc'),
                            default => $query->orderByRaw('full_name COLLATE UKRAINIAN_CI asc'),
                        };
                    }),
                TextColumn::make('full_name_nominative')
                    ->label(__('Awardee full name (nominative case)'))
                    ->placeholder('—')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('award.name')
                    ->label(__('Award'))
                    ->url(fn (Awardee $record): string => AwardResource::getUrl('view', ['record' => $record->award]))
                    ->color('primary')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('award')
                    ->label(__('Award'))
                    ->relationship('award', 'name')
                    ->searchable()
                    ->multiple()
                    ->preload(),
                SelectFilter::make('is_posthumous')
                    ->label(__('Posthumous'))
                    ->options([
                        '1' => __('Yes'),
                        '0' => __('No'),
                    ]),
            ]);
    }
}

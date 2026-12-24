<?php

namespace App\Filament\User\Resources\Awards\Tables;

use App\Enums\AwardType;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Awards\AwardResource;
use App\Models\Award;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class AwardsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->lazyLoaded()
            ->paginated([5, 10, 20])
            ->defaultPaginationPageOption(10)
            ->paginationMode(PaginationMode::Cursor)
            ->searchDebounce('750ms')
            ->defaultSort('sort')
            ->recordUrl(fn (Award $record): string => AwardResource::getUrl('view', ['record' => $record]))
            ->columns([
                ViewColumn::make('image_path')
                    ->label('')
                    ->view('filament.tables.columns.award-image')
                    ->extraAttributes(['class' => 'flex w-full justify-center'])
                    ->extraCellAttributes(['class' => 'text-center'])
                    ->toggleable()
                    ->disabledClick(),
                TextColumn::make('name')
                    ->label(__('Award name'))
                    ->formatStateUsing(fn (string $state): string => Str::ucfirst($state))
                    ->description(fn (Award $record): null|string|array => $record->successor_id
                        ? __('Equated to: :name', ['name' => $record->successor->name])
                        : null
                    )
                    ->searchable()
                    ->sortable(),
                TextColumn::make('established_date')
                    ->label(__('Award established date'))
                    ->alignCenter()
                    ->date('d.m.Y')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('awardees_count')
                    ->label(__('Awardees'))
                    ->counts([
                        'awardees',
                        'awardees as posthumous_awardees_count' => fn (Builder $query
                        ): Builder => $query->where('is_posthumous', true),
                    ])
                    ->url(fn ($state, Award $record): ?string => $state > 0 ? AwardeeResource::getFilteredIndexUrl([
                        'award' => [$record->getKey()],
                    ]) : null)
                    ->suffix(fn (Award $record): string => $record->posthumous_awardees_count > 0
                        ? ' '.__('(:count posthumous)', ['count' => $record->posthumous_awardees_count])
                        : '')
                    ->color('primary')
                    ->alignCenter()
                    ->formatStateUsing(fn (int $state) => $state > 0 ? $state : '—')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('Award type'))
                    ->multiple()
                    ->options(AwardType::class)
                    ->native(false),
            ]);
    }
}

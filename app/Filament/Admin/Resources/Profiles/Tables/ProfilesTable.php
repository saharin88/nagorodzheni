<?php

namespace App\Filament\Admin\Resources\Profiles\Tables;

use App\Models\Profile;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProfilesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->paginated([5, 10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->defaultSort('title')
            ->columns([
                ImageColumn::make('photo')
                    ->label(__('Photo'))
                    ->getStateUsing(fn (Profile $record): ?string => $record->photoUrl())
                    ->square()
                    ->alignCenter(),
                TextColumn::make('title')
                    ->label(__('Profile title'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('bio')
                    ->label(__('Biography'))
                    ->limit(100)
                    ->tooltip(fn (?string $state): ?string => filled($state) ? $state : null)
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('awardees_count')
                    ->label(__('Awardees'))
                    ->counts('awardees')
                    ->alignCenter()
                    ->placeholder('—'),
                TextColumn::make('updated_at')
                    ->label(__('Updated at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}

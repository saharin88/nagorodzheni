<?php

namespace App\Filament\User\Resources\Decrees\Schemas;

use App\Models\Decree;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * Read-only presentation of a single decree in the public panel.
 */
class DecreeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->inlineLabel()
                    ->components([
                        TextEntry::make('date')
                            ->label(__('Decree date'))
                            ->date('d.m.Y'),
                        TextEntry::make('url')
                            ->label(__('Decree URL'))
                            ->url(fn (?string $state): ?string => Str::sanitizeUrl($state), shouldOpenInNewTab: true)
                            ->color('primary')
                            ->limit(60)
                            ->tooltip(fn (?string $state): ?string => $state),
                        TextEntry::make('amendment_note')
                            ->hiddenLabel()
                            ->listWithLineBreaks()
                            ->visible(fn (Decree $record): bool => filled($record->amendment_note)),
                    ]),
            ]);
    }
}

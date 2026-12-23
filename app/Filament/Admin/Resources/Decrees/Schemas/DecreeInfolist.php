<?php

namespace App\Filament\Admin\Resources\Decrees\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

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
                        TextEntry::make('number')
                            ->copyable()
                            ->label(__('Decree number')),
                        TextEntry::make('date')
                            ->label(__('Decree date'))
                            ->date('d.m.Y'),
                        TextEntry::make('url')
                            ->label(__('Decree URL'))
                            ->url(fn (mixed $state): ?string => is_string($state) ? $state : null, shouldOpenInNewTab: true),
                        IconEntry::make('is_hero')
                            ->label(__('Hero of Ukraine title'))
                            ->boolean(),
                        IconEntry::make('is_amendment')
                            ->label(__('Decrees with amendments'))
                            ->boolean(),
                    ]),
            ]);
    }
}

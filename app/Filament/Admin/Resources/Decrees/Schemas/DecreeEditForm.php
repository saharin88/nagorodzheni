<?php

namespace App\Filament\Admin\Resources\Decrees\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DecreeEditForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(1)
                    ->components([
                        TextEntry::make('id')
                            ->hiddenLabel()
                            ->copyable(),
                        TextInput::make('number')
                            ->label(__('Decree number'))
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        DatePicker::make('date')
                            ->label(__('Decree date'))
                            ->required()
                            ->displayFormat('d.m.Y')
                            ->closeOnDateSelection(),
                        TextInput::make('url')
                            ->label(__('Decree URL'))
                            ->url()
                            ->required()
                            ->maxLength(255),
                        Toggle::make('is_hero')
                            ->label(__('Hero of Ukraine title'))
                            ->inline(),
                        Toggle::make('is_amendment')
                            ->label(__('Decrees with amendments'))
                            ->inline(),
                    ]),
            ]);
    }
}

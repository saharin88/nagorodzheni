<?php

namespace App\Filament\Admin\Resources\Awardees\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class AwardeeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('full_name')
                    ->label(__('Awardee full name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('full_name_nominative')
                    ->label(__('Awardee full name (nominative case)'))
                    ->maxLength(255),
                Textarea::make('rank')
                    ->label(__('Rank'))
                    ->required()
                    // The column holds a free-form phrase (position, title and
                    // organisation), so the rank is a textarea. The cap matches the
                    // 500-character column instead of keeping a hidden 255 limit.
                    ->maxLength(500)
                    ->rows(2),
                Select::make('decree_id')
                    ->label(__('Decree'))
                    ->relationship('decree', 'number')
                    ->searchable()
                    ->preload()
                    ->disabled(fn (string $context) => $context === 'edit')
                    ->required(),
                Select::make('award_id')
                    ->label(__('Award'))
                    ->relationship('award', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Toggle::make('is_posthumous')
                    ->label(__('Is posthumous'))
                    ->inline()
                    ->default(0),
            ])
            ->columns(1);
    }
}

<?php

namespace App\Filament\Admin\Resources\Awards\Schemas;

use App\Contracts\AwardSlugGenerator;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class AwardForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->label(__('Award name'))
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, AwardSlugGenerator $slugGenerator, ?string $state): void {
                        if (blank($get('slug'))) {
                            $set('slug', $slugGenerator->uniqueSlug((string) $state));
                        }
                    }),
                TextInput::make('slug')
                    ->label(__('Award slug'))
                    ->maxLength(255)
                    ->alphaDash()
                    ->unique(ignoreRecord: true)
                    ->helperText(__('The award page address. Generated from the name when left empty; change it only when the old link may be dropped.'))
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null),
                Textarea::make('description')
                    ->label(__('Award description'))
                    ->maxLength(2000)
                    ->rows(4),
                DatePicker::make('established_date')
                    ->label(__('Award established date'))
                    ->displayFormat('d.m.Y')
                    ->maxDate(now())
                    ->closeOnDateSelection(),
                FileUpload::make('image_path')
                    ->label(__('Award image'))
                    ->disk('public')
                    ->directory('award-images')
                    ->visibility('public')
                    ->acceptedFileTypes([
                        'image/jpeg',
                        'image/png',
                        'image/webp',
                        'image/svg+xml',
                    ])
                    ->maxSize(1024)
                    ->imagePreviewHeight('160')
                    ->imageEditor()
                    ->imageEditorAspectRatioOptions(['1:1'])
                    ->automaticallyResizeImagesMode('cover')
                    ->automaticallyResizeImagesToWidth('512')
                    ->automaticallyResizeImagesToHeight('512')
                    ->automaticallyUpscaleImagesWhenResizing(false)
                    ->preventFilePathTampering()
                    ->openable(),
            ]);
    }
}

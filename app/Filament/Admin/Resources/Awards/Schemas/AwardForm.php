<?php

namespace App\Filament\Admin\Resources\Awards\Schemas;

use App\Contracts\AwardSlugGenerator;
use App\Enums\AwardType;
use App\Models\Award;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class AwardForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(1)
                    ->components([
                        TextInput::make('name')
                            ->afterLabel(fn (?Award $record) => $record
                                ? Text::make((string) $record->id)
                                    ->copyable()
                                    ->color('primary')
                                : null
                            )
                            ->label(__('Award name'))
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (
                                Get $get,
                                Set $set,
                                AwardSlugGenerator $slugGenerator,
                                ?string $state
                            ): void {
                                if (blank($get('slug'))) {
                                    $set('slug', $slugGenerator->uniqueSlug((string) $state));
                                }
                            }),
                        Select::make('type')
                            ->label(__('Award type'))
                            ->options(AwardType::class)
                            ->required()
                            ->native(false),
                        TextInput::make('slug')
                            ->label(__('Award slug'))
                            ->maxLength(255)
                            ->alphaDash()
                            ->unique(ignoreRecord: true)
                            ->helperText(__('The award page address. Generated from the name when left empty; change it only when the old link may be dropped.'))
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null),
                        Textarea::make('description')
                            ->label(__('Award description'))
                            ->rows(10),
                        DatePicker::make('established_date')
                            ->label(__('Award established date'))
                            ->displayFormat('d.m.Y')
                            ->maxDate(now())
                            ->closeOnDateSelection(),
                        Select::make('successor_id')
                            ->label(__('Successor award'))
                            ->helperText(__('Leave empty for active awards. Set a successor only for historical awards.'))
                            ->relationship(
                                name: 'successor',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query
                                    ->whereNull('successor_id')
                                    ->orderBy('sort')
                                    ->orderBy('name'),
                                ignoreRecord: true,
                            )
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->native(false),
                        Select::make('place_after_id')
                            ->label(__('Place after'))
                            ->helperText(__('The award is placed right after the selected award in the sorting.'))
                            ->options(fn (?Award $record): array => Award::query()
                                ->when($record, fn (Builder $query): Builder => $query->whereKeyNot($record->getKey()))
                                ->orderBy('sort')
                                ->orderBy('id')
                                ->pluck('name', 'id')
                                ->map(fn (string $name): string => Str::ucfirst($name))
                                ->all()
                            )
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->native(false),
                        FileUpload::make('image_path')
                            ->label(__('Award image'))
                            ->disk('public')
                            ->directory('award-images')
                            ->visibility('public')
                            ->acceptedFileTypes([
                                'image/jpeg',
                                'image/png',
                                'image/webp',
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
                        Section::make(__('Regulatory framework'))
                            ->contained(false)
                            ->columns(1)
                            ->components([
                                FileUpload::make('legislation_path')
                                    ->label(__('Award legislation PDF'))
                                    ->helperText(__('Upload the legislative basis of the award as a single PDF file of up to 10 MB. The file is published on the public disk.'))
                                    ->disk(Award::LEGISLATION_DISK)
                                    ->directory(Award::LEGISLATION_DIRECTORY)
                                    ->visibility('public')
                                    ->acceptedFileTypes(['application/pdf'])
                                    ->maxSize(10240)
                                    ->previewable(false)
                                    ->downloadable()
                                    ->openable()
                                    ->preventFilePathTampering(),
                                TextInput::make('legislation_url')
                                    ->label(__('Award legislation URL'))
                                    ->url()
                                    ->maxLength(500)
                                    ->placeholder('https://zakon.rada.gov.ua/laws/show/...')
                                    ->helperText(__('A link to the official document, for example on the Verkhovna Rada website.')),
                            ]),
                    ]),
            ])
            ->columns(1);
    }
}

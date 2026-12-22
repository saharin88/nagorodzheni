<?php

namespace App\Filament\Admin\Resources\Profiles\Schemas;

use App\Models\Profile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('profile_tabs')
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make(__('Main information'))
                            ->columns(12)
                            ->schema([
                                TextInput::make('title')
                                    ->label(__('Profile title'))
                                    ->required()
                                    ->maxLength(255)
                                    ->columnSpan(9),
                                Toggle::make('is_published')
                                    ->label(__('Published'))
                                    ->helperText(__('Published profiles are displayed in the user panel.'))
                                    ->default(false)
                                    ->inline()
                                    ->columnSpan(3),
                                Textarea::make('bio')
                                    ->label(__('Biography'))
                                    ->rows(10)
                                    ->columnSpanFull()
                                    ->helperText(__('The biography is shown on the public awardee page. It can be generated from a Wikipedia article with the action in the top right corner.')),
                                TextEntry::make('wikipedia_url')
                                    ->label(__('Wikipedia article URL'))
                                    ->columnSpanFull()
                                    ->visible(fn (?Profile $record): bool => filled($record?->wikipedia_url))
                                    ->limit()
                                    ->url(fn (?string $state): ?string => $state ? Str::sanitizeUrl($state) : null, shouldOpenInNewTab: true),
                                Hidden::make('wikipedia_url'),
                            ]),
                        Tab::make(__('Photo'))
                            ->columns(12)
                            ->schema([
                                ToggleButtons::make('photo_mode')
                                    ->label(__('Photo source'))
                                    ->options([
                                        'url' => __('Link'),
                                        'upload' => __('Upload'),
                                    ])
                                    ->default('url')
                                    ->required()
                                    ->inline()
                                    ->live()
                                    ->columnSpanFull(),
                                TextInput::make('photo_url')
                                    ->label(__('Photo URL'))
                                    ->url()
                                    ->live(onBlur: true)
                                    ->maxLength(2048)
                                    ->visible(fn (Get $get): bool => $get('photo_mode') !== 'upload')
                                    ->helperText(__('A link to an image on an external website. Use the upload field to store the image locally.'))
                                    ->columnSpan(8),
                                Image::make(
                                    fn (Get $get): string => self::validPhotoUrl($get('photo_url')) ?? '',
                                    fn (Get $get): string => trim((string) ($get('title') ?: __('Profile photo'))),
                                )
                                    ->imageHeight('160px')
                                    ->imageWidth('100%')
                                    ->extraAttributes([
                                        'onerror' => 'this.style.display="none"',
                                        'style' => 'object-fit: contain;',
                                    ])
                                    ->visible(fn (Get $get): bool => $get('photo_mode') !== 'upload'
                                        && self::validPhotoUrl($get('photo_url')) !== null)
                                    ->columnSpan(4),
                                FileUpload::make('photo_file')
                                    ->label(__('Profile photo'))
                                    ->disk('public')
                                    ->directory('profile-photos')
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
                                    ->preventFilePathTampering(
                                        allowFilePathUsing: fn (string $file, ?Profile $record): bool => $record instanceof Profile && $record->photo === $file,
                                    )
                                    ->openable()
                                    ->visible(fn (Get $get): bool => $get('photo_mode') === 'upload')
                                    ->columnSpanFull(),
                            ]),
                    ])
                    ->columnSpanFull(),
            ])
            ->columns(1);
    }

    /**
     * Put the photo column into the form state of the edit page.
     *
     * The column holds either an external URL or a path on the public disk, so the
     * matching source mode is selected and the value goes into the corresponding field.
     *
     * @return array{photo_mode: string, photo_url: string|null, photo_file: string|null}
     */
    public static function photoFormState(Profile $record): array
    {
        $photo = trim((string) $record->photo);

        if ($photo === '') {
            return ['photo_mode' => 'url', 'photo_url' => null, 'photo_file' => null];
        }

        if ($record->hasExternalPhoto()) {
            return ['photo_mode' => 'url', 'photo_url' => $photo, 'photo_file' => null];
        }

        return ['photo_mode' => 'upload', 'photo_url' => null, 'photo_file' => $photo];
    }

    /**
     * Merge the two photo inputs into the single photo column of the profile.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $formState
     * @return array<string, mixed>
     */
    public static function mergePhoto(array $data, array $formState, ?Profile $record = null): array
    {
        $mode = $formState['photo_mode'] ?? 'url';

        if ($mode === 'upload') {
            $photo = self::normalizePath($formState['photo_file'] ?? null);

            if ($photo === null && $record?->hasExternalPhoto()) {
                $photo = $record->photo;
            }
        } else {
            $photo = self::normalizeValue($formState['photo_url'] ?? null);

            if ($photo === null && $record !== null && ! $record->hasExternalPhoto()) {
                $photo = $record->photo;
            }
        }

        $data['photo'] = $photo;

        unset($data['photo_mode'], $data['photo_file'], $data['photo_url']);

        return $data;
    }

    private static function normalizePath(mixed $state): ?string
    {
        if (is_array($state)) {
            $state = reset($state);
        }

        return self::normalizeValue($state);
    }

    private static function normalizeValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }

    private static function validPhotoUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return str_starts_with($value, 'https://') || str_starts_with($value, 'http://')
            ? $value
            : null;
    }
}

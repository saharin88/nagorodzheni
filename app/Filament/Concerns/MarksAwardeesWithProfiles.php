<?php

namespace App\Filament\Concerns;

use App\Models\Awardee;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

trait MarksAwardeesWithProfiles
{
    public static function markWithProfile(TextColumn $column, bool $showUnpublishedProfiles = false): TextColumn
    {
        return $column
            ->icon(fn (Awardee $record): ?Heroicon => ($record->profile !== null
                && ($showUnpublishedProfiles || $record->profile->is_published))
                ? Heroicon::OutlinedUser
                : null)
            ->iconColor('primary')
            ->iconPosition(IconPosition::Before)
            ->tooltip(fn (Awardee $record): ?string => ($record->profile !== null
                && ($showUnpublishedProfiles || $record->profile->is_published))
                ? $record->profile->title
                : null);
    }
}

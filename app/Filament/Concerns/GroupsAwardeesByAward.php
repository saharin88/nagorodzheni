<?php

namespace App\Filament\Concerns;

use App\Models\Award;
use App\Models\Awardee;
use Filament\Resources\Resource;
use Filament\Tables\Grouping\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

trait GroupsAwardeesByAward
{
    /**
     * @param  class-string<resource>  $awardResource
     */
    protected static function awardGroup(
        string $awardResource,
        ?string $panel = null,
        bool $shouldOpenInNewTab = false,
    ): Group {
        return Group::make('award.name')
            ->label(__('Award'))
            ->titlePrefixedWithLabel(false)
            ->getTitleFromRecordUsing(function (Awardee $record) use ($awardResource, $panel, $shouldOpenInNewTab): HtmlString {
                $url = $awardResource::getUrl(
                    'view',
                    ['record' => $record->award],
                    panel: $panel,
                );

                return new HtmlString(sprintf(
                    '<a href="%s"%s class="underline">%s</a>',
                    e($url),
                    $shouldOpenInNewTab ? ' target="_blank" rel="noopener noreferrer"' : '',
                    e(Str::ucfirst($record->award->name)),
                ));
            })
            ->orderQueryUsing(function (Builder $query, string $direction): Builder {
                /** @var Builder<Awardee> $query */
                $awardeeAwardColumn = $query->getModel()->qualifyColumn('award_id');
                $sortDirection = $direction === 'desc' ? 'desc' : 'asc';

                return $query
                    ->addSelect([
                        'award_group_sort' => Award::query()
                            ->select('sort')
                            ->whereColumn('awards.id', $awardeeAwardColumn),
                    ])
                    ->addSelect([
                        'award_group_name' => Award::query()
                            ->select('name')
                            ->whereColumn('awards.id', $awardeeAwardColumn),
                    ])
                    ->orderBy('award_group_sort', $sortDirection)
                    ->orderBy('award_group_name', $sortDirection);
            });
    }
}

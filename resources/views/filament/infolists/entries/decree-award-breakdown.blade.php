@php
    $breakdown = $getState();
    $rows = $breakdown['rows'] ?? [];
    $formatNumber = fn (int $value): string => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
    $hasPosthumous = collect($rows)->contains(fn (array $row): bool => $row['posthumous_awardees_count'] > 0);
@endphp

<x-filament-infolists::entry-wrapper :entry="$entry" class="min-w-0">
    <div class="fi-in-text mt-1 w-fit max-w-full overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
        <table class="min-w-max divide-y divide-gray-200 text-sm dark:divide-white/10">
            <caption class="fi-sr-only">{{ $entry->getLabel() }}</caption>

            <tbody class="divide-y divide-gray-100 bg-white dark:divide-white/5 dark:bg-gray-900/50">
            @foreach ($rows as $row)
                <tr class="transition hover:bg-gray-50 dark:hover:bg-white/[0.02]">
                    <td class="whitespace-nowrap py-2 ps-3.5 pe-6 align-middle">
                        <x-filament::link :href="$row['award_url']" class="font-normal">
                            {{ $row['name'] }}
                        </x-filament::link>
                    </td>

                    <td @class([
                            'whitespace-nowrap py-2 ps-2 text-right align-middle font-medium tabular-nums text-gray-950 dark:text-white',
                            'pe-2' => $hasPosthumous,
                            'pe-3.5' => ! $hasPosthumous,
                        ])>
                        {{ $formatNumber($row['awardees_count']) }}
                    </td>

                    @if ($hasPosthumous)
                        <td class="whitespace-nowrap py-2 pe-3.5 text-left align-middle">
                            @if ($row['posthumous_awardees_count'] > 0)
                                <x-filament::badge color="gray" size="sm" class="shrink-0">
                                    {{ $row['posthumous_awardees_count'] < $row['awardees_count']
                                        ? __(':count posthumous', ['count' => $formatNumber($row['posthumous_awardees_count'])])
                                        : __('posthumous') }}
                                </x-filament::badge>
                            @endif
                        </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-filament-infolists::entry-wrapper>

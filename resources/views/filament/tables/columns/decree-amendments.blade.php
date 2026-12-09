@php
    /** @var \App\Models\Decree $decree */
    $decree->loadMissing('amendmentLinks.amendedDecree');

    $links = $decree->amendmentLinks
        ->sortBy(fn (\App\Models\DecreeAmendment $link): string => $link->amended_date->toDateString().'-'.$link->amended_number);
@endphp

<div class="flex flex-col gap-3">
    {{-- An amending decree can change a hundred of decrees, so the list scrolls inside
         the modal instead of stretching the modal past the viewport. --}}
    <div class="-me-2 max-h-[60vh] overflow-y-auto overscroll-contain pe-2">
        @foreach ($links as $link)
            <div class="flex flex-wrap items-start justify-between gap-2 py-1 text-sm">
                <div class="flex flex-col gap-1">
                    @if ($link->amendedDecree)
                        <x-filament::link
                            target="_blank"
                            :href="\App\Filament\Admin\Resources\Decrees\DecreeResource::getFilteredIndexUrl(
                                search: $link->amended_number,
                            )"
                        >
                            {{ __('Decree #:number', ['number' => $link->amended_number]) }}
                        </x-filament::link>
                    @else
                        <span class="font-medium">
                            {{ __('Decree #:number', ['number' => $link->amended_number]) }}
                        </span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('The decree is not in the registry') }}
                        </span>
                    @endif

                    <span class="text-gray-500 dark:text-gray-400">
                        {{ $link->amended_date->format('d.m.Y') }}
                    </span>
                </div>

                <div class="flex items-center gap-2">
                    <span class="text-gray-500 dark:text-gray-400">
                        {{ __('Positions: :count', ['count' => $link->positions_count]) }}
                    </span>

                    <x-filament::badge :color="$link->isApplied() ? 'success' : 'warning'">
                        {{ $link->isApplied() ? __('Applied') : __('Pending') }}
                    </x-filament::badge>
                </div>
            </div>
        @endforeach
    </div>
</div>


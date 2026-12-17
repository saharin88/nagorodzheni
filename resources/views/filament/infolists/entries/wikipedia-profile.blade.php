@php
    $profile = $getState();
    $extract = is_array($profile) ? ($profile['extract'] ?? null) : null;
    $thumbnailUrl = is_array($profile) ? ($profile['thumbnail_url'] ?? null) : null;
    $title = is_array($profile) ? ($profile['title'] ?? null) : null;
    $pageUrl = is_array($profile) ? ($profile['page_url'] ?? null) : null;
@endphp

@if (filled($extract) && filled($pageUrl))
    <x-filament-infolists::entry-wrapper :entry="$entry" class="min-w-0">
        <div class="grid gap-4 rounded-lg border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900/50 md:grid-cols-[176px_minmax(0,1fr)]">
            @if (filled($thumbnailUrl))
                <div class="mx-auto w-full max-w-44">
                    <img
                        src="{{ $thumbnailUrl }}"
                        alt="{{ $title ?: __('Wikipedia article image') }}"
                        loading="lazy"
                        referrerpolicy="no-referrer"
                        class="h-auto w-full rounded-md border border-gray-200 object-cover dark:border-white/10"
                    >
                </div>
            @endif

            <div class="space-y-3">
                <p class="fi-in-text text-sm leading-6 text-gray-700 dark:text-gray-200">
                    {{ $extract }}
                </p>

                <x-filament::link :href="$pageUrl" icon="heroicon-o-arrow-top-right-on-square" target="_blank" class="inline-flex">
                    {{ __('Read full article on Wikipedia') }}
                </x-filament::link>
            </div>
        </div>
    </x-filament-infolists::entry-wrapper>
@endif


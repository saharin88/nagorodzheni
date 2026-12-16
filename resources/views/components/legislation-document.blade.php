@props([
    'pdfUrl' => null,
    'officialUrl' => null,
    'pdfTitle' => __('Award legislation PDF'),
])

@php
    $pdfUrl = filled($pdfUrl) ? $pdfUrl : null;
    $officialUrl = \Illuminate\Support\Str::sanitizeUrl($officialUrl);

    $hasPdf = filled($pdfUrl);
    $hasOfficialUrl = filled($officialUrl);
@endphp

<div class="flex flex-col gap-6">
    @if ($hasPdf || $hasOfficialUrl)
        <div
            @class([
                'flex flex-col items-start gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-x-6',
                'sm:justify-between' => $hasPdf && $hasOfficialUrl,
            ])
        >
            @if ($hasPdf)
                <x-filament::link
                    :href="$pdfUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowDownTray"
                >
                    {{ __('Open the PDF in a new tab or download it') }}
                </x-filament::link>
            @endif

            @if ($hasOfficialUrl)
                <x-filament::link
                    :href="$officialUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowTopRightOnSquare"
                >
                    {{ __('Document text on the Verkhovna Rada website') }}
                </x-filament::link>
            @endif
        </div>
    @endif

    @if ($hasPdf)
        <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-white/10">
            <iframe
                src="{{ $pdfUrl }}"
                title="{{ $pdfTitle }}"
                class="h-[600px] w-full md:h-[800px]"
                loading="lazy"
            ></iframe>
        </div>
    @endif
</div>


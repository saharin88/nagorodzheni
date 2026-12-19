@php
    $profile = $getState();
    $bio = is_array($profile) ? ($profile['bio'] ?? null) : null;
    $photoUrl = is_array($profile) ? ($profile['photo_url'] ?? null) : null;
    $title = is_array($profile) ? ($profile['title'] ?? null) : null;
    $wikipediaUrl = is_array($profile) ? ($profile['wikipedia_url'] ?? null) : null;
    $hasPhoto = filled($photoUrl);

    // The biography keeps its paragraphs apart with blank lines. Rendering the
    // text through nl2br() turns each blank line into two line breaks, which is
    // far wider than the spacing between paragraphs, so every paragraph becomes
    // its own <p> and the gap between them is set by the container instead.
    $paragraphs = is_string($bio) && filled($bio)
        ? array_values(array_filter(
            array_map(
                static fn (string $paragraph): string => trim($paragraph),
                preg_split('/\R{2,}/u', trim($bio)) ?: [],
            ),
            static fn (string $paragraph): bool => $paragraph !== '',
        ))
        : [];

    $hasBio = $paragraphs !== [];
    $hasLink = filled($wikipediaUrl);
@endphp

@if ($hasBio || $hasLink || $hasPhoto)
    <x-filament-infolists::entry-wrapper :entry="$entry" class="min-w-0">
        {{-- The card is a flow context so the floated photo is contained: the text
             wraps beside it while the photo is taller and runs under it once the
             photo ends. --}}
        <div class="flow-root rounded-lg border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900/50">
            {{-- The photo precedes the text in the markup: a float only wraps the
                 content that follows it in the document. On narrow screens the photo
                 is stacked above the text: a float next to it would squeeze the
                 biography into a column of a few words per line. --}}
            @if ($hasPhoto)
                <img
                    src="{{ $photoUrl }}"
                    alt="{{ $title ?: __('Profile photo') }}"
                    loading="lazy"
                    referrerpolicy="no-referrer"
                    class="mx-auto mb-4 block h-auto w-40 max-w-full rounded-md border border-gray-200 object-cover sm:float-left sm:mx-0 sm:mr-4 sm:mb-3 sm:w-44 dark:border-white/10"
                >
            @endif

            @if ($hasBio || $hasLink)
                <div class="fi-in-text space-y-3 text-sm leading-6 text-gray-700 dark:text-gray-200">
                    @foreach ($paragraphs as $paragraph)
                        <p>{!! nl2br(e($paragraph)) !!}</p>
                    @endforeach

                    @if ($hasLink)
                        <p>
                            <x-filament::link :href="$wikipediaUrl" icon="heroicon-o-arrow-top-right-on-square" target="_blank" rel="noopener noreferrer">
                                {{ __('Read full article on Wikipedia') }}
                            </x-filament::link>
                        </p>
                    @endif
                </div>
            @endif
        </div>
    </x-filament-infolists::entry-wrapper>
@endif

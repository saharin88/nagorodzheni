@php
    $contactEmail = $this->getContactEmail();
    $contactEmailCharacterCodes = $this->getContactEmailCharacterCodes();
    $mcpEndpointUrl = $this->getMcpEndpointUrl();
    $mcpClientConfiguration = $this->getMcpClientConfiguration();
    $mcpPromptName = $this->getMcpPromptName();
    $examplePrompt = __('Find all the awards of Vasyl Ivanovych Petrenko with the decree numbers; if the registry has several namesakes, show each of them separately.');
    $lawHeading = __('Law of Ukraine "On State Awards of Ukraine"');
@endphp

<x-filament-panels::page>
    {{--
        The page shares one Alpine scope for the copy buttons of the MCP block.
        The contact address is rendered only after the reveal request, and only
        as character codes, so no response body of this page carries it as a
        string a harvester can match.
    --}}
    <div
        x-data="{
            values: {
                endpoint: @js($mcpEndpointUrl),
                configuration: @js($mcpClientConfiguration),
                prompt: @js($examplePrompt),
            },
            copied: null,
            async copy(key) {
                try {
                    await navigator.clipboard.writeText(this.values[key]);
                    this.copied = key;
                    window.setTimeout(() => this.copied = null, 2000);
                } catch {
                    this.copied = null;
                }
            },
        }"
        class="space-y-6"
    >
        <x-filament::section
            :heading="__('Contact')"
            collapsible
            collapsed
        >
            <div class="max-w-3xl space-y-3 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                <p>{{ __('Write to the address below about a data error, a missing person or decree, a wrong award, a technical problem, a suggestion or a cooperation offer.') }}</p>
                <p>{{ __('When you report a data error, add the page address and the decree number — this makes the check much faster.') }}</p>
            </div>

            @if ($contactEmail !== null)
                <div class="mt-4">
                    @if (! $this->isContactEmailRevealed)
                        <x-filament::button
                            type="button"
                            size="sm"
                            :icon="\Filament\Support\Icons\Heroicon::OutlinedEnvelope"
                            wire:click="revealContactEmail"
                            wire:loading.attr="disabled"
                            wire:target="revealContactEmail"
                        >
                            {{ __('Show contact email') }}
                        </x-filament::button>

                        <noscript>
                            <p class="mt-3 max-w-3xl text-xs text-gray-500 dark:text-gray-400">
                                {{ __('Enable JavaScript to see the contact email address.') }}
                            </p>
                        </noscript>
                    @else
                        <div
                            x-data="{
                                value: String.fromCharCode(...@js($contactEmailCharacterCodes)),
                                copied: false,
                                async copy() {
                                    try {
                                        await navigator.clipboard.writeText(this.value);
                                        this.copied = true;
                                        window.setTimeout(() => this.copied = false, 2000);
                                    } catch {
                                        this.copied = false;
                                    }
                                },
                            }"
                            class="flex flex-wrap items-center gap-3"
                        >
                            <span class="sr-only">{{ __('Contact email') }}</span>

                            <span class="select-all font-mono text-base font-medium text-gray-950 dark:text-white" x-text="value"></span>

                            <x-filament::button
                                type="button"
                                size="xs"
                                color="gray"
                                :icon="\Filament\Support\Icons\Heroicon::OutlinedClipboardDocument"
                                x-on:click="copy()"
                            >
                                {{ __('Copy') }}
                            </x-filament::button>

                            <span
                                role="status"
                                style="display: none"
                                x-show="copied"
                                class="text-xs font-medium text-success-600 dark:text-success-400"
                            >
                                {{ __('Copied') }}
                            </span>
                        </div>
                    @endif
                </div>
            @endif

            <p class="mt-4 max-w-3xl text-xs text-gray-500 dark:text-gray-400">
                {{ __('The project aggregates open data only and is not an official register: every record links to the decree it can be checked against.') }}
            </p>
        </x-filament::section>

        <x-filament::section
            :heading="$lawHeading"
            :description="__('The full text of the law on state awards: the list of awards, their status and the procedure for awarding.')"
            :icon="\Filament\Support\Icons\Heroicon::OutlinedDocumentText"
            collapsible
            collapsed
        >
            <x-legislation-document
                :pdf-url="$this->getLawPdfUrl()"
                :official-url="$this->getLawOfficialUrl()"
            />
        </x-filament::section>

        <x-filament::section
            :heading="__('MCP server')"
            collapsible
            collapsed
        >
            <div class="max-w-3xl space-y-3 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                <p>{{ __('The registry data is also available to artificial intelligence clients through the Model Context Protocol (MCP). The server is public and read-only: neither a key nor registration is needed.') }}</p>
            </div>

            <dl class="mt-4 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                <dt class="font-medium text-gray-950 dark:text-white">{{ __('Address') }}</dt>
                <dd class="flex flex-wrap items-center gap-2">
                    <code class="rounded-md bg-gray-50 px-2 py-1 font-mono text-xs break-all text-gray-950 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-white dark:ring-white/10">{{ $mcpEndpointUrl }}</code>

                    <x-filament::button
                        type="button"
                        size="xs"
                        color="gray"
                        :icon="\Filament\Support\Icons\Heroicon::OutlinedClipboardDocument"
                        x-on:click="copy('endpoint')"
                    >
                        {{ __('Copy') }}
                    </x-filament::button>

                    <span
                        role="status"
                        style="display: none"
                        x-show="copied === 'endpoint'"
                        class="text-xs font-medium text-success-600 dark:text-success-400"
                    >
                        {{ __('Copied') }}
                    </span>
                </dd>

                <dt class="font-medium text-gray-950 dark:text-white">{{ __('Transport') }}</dt>
                <dd class="text-gray-600 dark:text-gray-300">{{ __('Streamable HTTP (POST requests)') }}</dd>

                <dt class="font-medium text-gray-950 dark:text-white">{{ __('Authentication') }}</dt>
                <dd class="text-gray-600 dark:text-gray-300">{{ __('Not required') }}</dd>

                <dt class="font-medium text-gray-950 dark:text-white">{{ __('Access') }}</dt>
                <dd class="text-gray-600 dark:text-gray-300">{{ __('Read-only') }}</dd>

                <dt class="font-medium text-gray-950 dark:text-white">{{ __('Rate limit') }}</dt>
                <dd class="text-gray-600 dark:text-gray-300">
                    {{ __('Up to :requests requests and :calls tool calls per minute from one client address.', ['requests' => $this->getMcpRequestRateLimit(), 'calls' => $this->getMcpToolCallRateLimit()]) }}
                </dd>
            </dl>

            <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Client configuration') }}</h3>

                <div class="flex items-center gap-3">
                    <x-filament::button
                        type="button"
                        size="xs"
                        color="gray"
                        :icon="\Filament\Support\Icons\Heroicon::OutlinedClipboardDocument"
                        x-on:click="copy('configuration')"
                    >
                        {{ __('Copy') }}
                    </x-filament::button>

                    <span
                        role="status"
                        style="display: none"
                        x-show="copied === 'configuration'"
                        class="text-xs font-medium text-success-600 dark:text-success-400"
                    >
                        {{ __('Copied') }}
                    </span>
                </div>
            </div>

            <p class="mt-1 max-w-3xl text-sm text-gray-600 dark:text-gray-300">
                {{ __('Paste this fragment into the MCP configuration of your client:') }}
            </p>

            <pre class="mt-2 overflow-x-auto rounded-lg bg-gray-950 p-4 text-xs leading-relaxed text-gray-100"><code>{{ $mcpClientConfiguration }}</code></pre>

            <h3 class="mt-6 text-sm font-semibold text-gray-950 dark:text-white">{{ __('Available tools') }}</h3>

            <div class="mt-2 overflow-hidden rounded-lg ring-1 ring-gray-950/5 dark:ring-white/10">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            <th scope="col" class="px-4 py-2 font-medium text-gray-600 dark:text-gray-400">{{ __('Tool') }}</th>
                            <th scope="col" class="px-4 py-2 font-medium text-gray-600 dark:text-gray-400">{{ __('What it does') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-950/5 dark:divide-white/10">
                        @foreach ($this->getMcpTools() as $toolName => $toolDescription)
                            <tr>
                                <th scope="row" class="px-4 py-2 align-top font-mono text-xs font-normal whitespace-nowrap text-gray-950 dark:text-white">{{ $toolName }}</th>
                                <td class="px-4 py-2 text-gray-600 dark:text-gray-300">{{ $toolDescription }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <h3 class="mt-6 text-sm font-semibold text-gray-950 dark:text-white">{{ __('Reusable prompt') }}</h3>

            <div class="mt-2 max-w-3xl space-y-3 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                <p>
                    {{ __('The server also has a ready-made prompt :name: pass a surname or a full name, and the client checks the whole registry on its own and answers with the awards and the decree numbers.', ['name' => $mcpPromptName]) }}
                </p>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                <h4 class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Example request') }}</h4>

                <div class="flex items-center gap-3">
                    <x-filament::button
                        type="button"
                        size="xs"
                        color="gray"
                        :icon="\Filament\Support\Icons\Heroicon::OutlinedClipboardDocument"
                        x-on:click="copy('prompt')"
                    >
                        {{ __('Copy') }}
                    </x-filament::button>

                    <span
                        role="status"
                        style="display: none"
                        x-show="copied === 'prompt'"
                        class="text-xs font-medium text-success-600 dark:text-success-400"
                    >
                        {{ __('Copied') }}
                    </span>
                </div>
            </div>

            <blockquote class="mt-2 max-w-3xl rounded-lg border-s-4 border-primary-500 bg-gray-50 p-4 text-sm leading-relaxed text-gray-700 dark:bg-white/5 dark:text-gray-200">
                {{ $examplePrompt }}
            </blockquote>
        </x-filament::section>
    </div>
</x-filament-panels::page>

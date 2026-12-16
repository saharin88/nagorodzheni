<?php

namespace App\Filament\User\Pages;

use App\Models\Award;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Illuminate\Support\Facades\Storage;

/**
 * Static information page of the public panel.
 *
 * It publishes the contact address for corrections and suggestions, the law on
 * state awards, and it documents the public MCP server: endpoint, tools,
 * reusable prompt and a ready client configuration.
 *
 * The contact address is not part of the page source: the panel is a Livewire
 * component, so the address is rendered only after the visitor presses the
 * reveal button, and even then it reaches the browser as character codes that
 * are assembled into a string client-side. A harvester that reads HTML — and a
 * crawler that does not click — finds neither the address nor the codes.
 */
class Information extends Page
{
    use RestrictsFileUploadsToSchemaComponents;

    protected string $view = 'filament.pages.information';

    protected static ?int $navigationSort = 100;

    protected static ?string $slug = 'informatsiia';

    /**
     * The file name of the law on state awards on the legislation disk.
     *
     * The name follows the format Filament gives an uploaded file, so the law
     * lives next to the statutes and regulations of the awards.
     */
    public const string LAW_PDF_FILENAME = 'FnuH9UL9YMbAVOqxH88lqBOuA5JMhf9QPhF0z0li.pdf';

    /**
     * The address of the law on the Verkhovna Rada website.
     */
    public const string LAW_OFFICIAL_URL = 'https://zakon.rada.gov.ua/laws/show/1549-14';

    /**
     * Whether the visitor has asked to see the contact address.
     *
     * Deliberately not locked: the address is public, so this is a barrier
     * against harvesting, not an authorization boundary. Tampering with the flag
     * on the client only reproduces what a click already does.
     */
    public bool $isContactEmailRevealed = false;

    public static function getNavigationLabel(): string
    {
        return __('Information');
    }

    public function getTitle(): string
    {
        return __('Information');
    }

    public function getSubheading(): ?string
    {
        return __('The contact address for corrections and suggestions, the text of the law on state awards, and access for AI clients through MCP.');
    }

    public function revealContactEmail(): void
    {
        $this->isContactEmailRevealed = true;
    }

    /**
     * The public contact address, or null when it is not configured properly.
     */
    public function getContactEmail(): ?string
    {
        $email = trim((string) config('contact.email'));

        return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $email;
    }

    /**
     * The contact address split into character codes, once it is revealed.
     *
     * The codes are what the browser turns back into the address, so no response
     * body ever contains the address as a string a regular expression can match.
     *
     * @return array<int, int>
     */
    public function getContactEmailCharacterCodes(): array
    {
        $email = $this->getContactEmail();

        if (! $this->isContactEmailRevealed || $email === null) {
            return [];
        }

        $characterCodes = [];

        foreach (mb_str_split($email, 1, 'UTF-8') ?: [] as $character) {
            $characterCodes[] = (int) mb_ord($character, 'UTF-8');
        }

        return $characterCodes;
    }

    /**
     * The public URL of the local PDF of the law on state awards.
     */
    public function getLawPdfUrl(): string
    {
        return Storage::disk(Award::LEGISLATION_DISK)
            ->url(Award::LEGISLATION_DIRECTORY.'/'.self::LAW_PDF_FILENAME);
    }

    /**
     * The official address of the law on the Verkhovna Rada website.
     */
    public function getLawOfficialUrl(): string
    {
        return self::LAW_OFFICIAL_URL;
    }

    /**
     * The absolute address of the public MCP endpoint.
     *
     * The path comes from the same configuration value that routes/ai.php
     * registers, so the published address cannot drift from the real one.
     */
    public function getMcpEndpointUrl(): string
    {
        return url((string) config('mcp.web_path', '/mcp/awarded'));
    }

    /**
     * A ready-to-paste MCP client configuration for the endpoint.
     */
    public function getMcpClientConfiguration(): string
    {
        return (string) json_encode(
            [
                'mcpServers' => [
                    'awarded' => [
                        'type' => 'http',
                        'url' => $this->getMcpEndpointUrl(),
                    ],
                ],
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * The name of the reusable prompt of the MCP server.
     */
    public function getMcpPromptName(): string
    {
        return 'check_awardee';
    }

    /**
     * The tools of the MCP server, keyed by the names the server exposes.
     *
     * @return array<string, string>
     */
    public function getMcpTools(): array
    {
        return [
            'search_awardees' => __('Finds awardees by surname or full name, award and posthumous status.'),
            'list_decree_awardees' => __('Lists the people awarded by one decree, or every award of that decree with its awardee counts.'),
            'list_awards' => __('Lists the awards of the registry with the number of awardees, including the posthumous part.'),
        ];
    }

    /**
     * The number of MCP requests one address may make per minute.
     */
    public function getMcpRequestRateLimit(): int
    {
        return (int) config('mcp.rate_limit', 120);
    }

    /**
     * The number of MCP tool calls one address may make per minute.
     */
    public function getMcpToolCallRateLimit(): int
    {
        return (int) config('mcp.tool_call_rate_limit', 60);
    }
}

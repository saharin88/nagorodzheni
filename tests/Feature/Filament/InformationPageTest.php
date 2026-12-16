<?php

use App\Filament\User\Pages\Information;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

it('renders the information page of the public panel', function () {
    $this->get(Information::getUrl())
        ->assertOk()
        ->assertSee(__('Information'))
        ->assertSee(__('Contact'))
        ->assertSee(__('Law of Ukraine "On State Awards of Ukraine"'))
        ->assertSee(__('MCP server'))
        ->assertSee((string) config('mcp.web_path'), false)
        ->assertSee('search_awardees')
        ->assertSee('check_awardee');
});
it('puts the contact block before the MCP block', function () {
    $html = $this->get(Information::getUrl())->assertOk()->getContent();
    expect(strpos($html, e(__('Contact'))))
        ->not->toBeFalse()
        ->toBeLessThan((int) strpos($html, e(__('MCP server'))));
});
it('asks for the address before it sends any part of it', function () {
    config(['contact.email' => 'reports@example.com']);
    $this->get(Information::getUrl())
        ->assertOk()
        ->assertSee(__('Show contact email'))
        // ні адреси, ні посилання на неї, ні кодів символів, з яких її можна
        // відновити без запиту до сервера
        ->assertDontSee('reports@example.com', false)
        ->assertDontSee('mailto:', false)
        ->assertDontSee('String.fromCharCode', false)
        ->assertDontSee('114,101,112,111,114,116,115,64', false);
});
it('reveals the address as character codes, never as a string', function () {
    config(['contact.email' => 'reports@example.com']);
    livewire(Information::class)
        ->assertSet('isContactEmailRevealed', false)
        ->call('revealContactEmail')
        ->assertSet('isContactEmailRevealed', true)
        ->assertSee(__('Contact email'))
        ->assertDontSee('reports@example.com', false)
        ->assertDontSee('mailto:', false)
        ->assertSee('String.fromCharCode(...', false)
        // "reports@example.com" починається з "r", "e", "p", "o", "r", "t", "s", "@"
        ->assertSee('[114,101,112,111,114,116,115,64', false);
});
it('hides the reveal button when the contact address is not configured', function () {
    config(['contact.email' => 'not-an-address']);
    $this->get(Information::getUrl())
        ->assertOk()
        ->assertDontSee(__('Show contact email'))
        ->assertDontSee('not-an-address', false);
});
it('shows the law PDF and its official address in a collapsed section', function () {
    $html = $this->get(Information::getUrl())->assertOk()->getContent();

    expect($html)
        ->toContain(Information::LAW_OFFICIAL_URL)
        ->toContain(Storage::disk('public')->url('awards/legislation/'.Information::LAW_PDF_FILENAME))
        ->toContain('fi-collapsible')
        ->toContain('x-cloak');
});
it('starts with every section collapsed', function () {
    $html = $this->get(Information::getUrl())->assertOk()->getContent();
    preg_match_all('/<section[^>]*\bfi-collapsible\b/', $html, $collapsibleSections);

    expect($collapsibleSections[0])->toHaveCount(3);
    expect(substr_count($html, 'aria-expanded="false"'))->toBeGreaterThanOrEqual(3);
});

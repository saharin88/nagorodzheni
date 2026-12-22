<?php

use App\Contracts\DecreeHtmlFetcher;
use App\Exceptions\DecreeParseException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Storage::fake('local');
    Sleep::fake();
});

it('fetches the Rada decree html and caches it under the rada file name', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/1317/98';
    $html = decreeFixture('rada_1317_98.html');
    Http::preventStrayRequests();
    Http::fake([$url => Http::response($html, 200)]);

    expect(app(DecreeHtmlFetcher::class)->fetchHtml($url))->toBe($html);

    Storage::disk('local')->assertExists('decrees/1998/1317_98.html');
    expect(Storage::disk('local')->get('decrees/1998/1317_98.html'))->toBe($html);

    Http::assertSent(fn ($request): bool => $request->url() === $url
        && $request->hasHeader('User-Agent')
        && $request->hasHeader('Accept-Language')
        && $request->hasHeader('Sec-Fetch-Mode'));
    Http::assertSentCount(1);
});

it('serves the cached Rada decree without asking the site again', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/1193/2008';
    $html = decreeFixture('rada_1193_2008.html');
    Storage::disk('local')->put('decrees/2008/1193_2008.html', $html);
    Http::preventStrayRequests();
    Http::fake();

    expect(app(DecreeHtmlFetcher::class)->fetchHtml($url))->toBe($html);

    Http::assertNothingSent();
});

it('keeps the Rada decree html out of the cache when it is fetched fresh', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/499/2025';
    Http::preventStrayRequests();
    Http::fake([$url => Http::response(decreeFixture('rada_499_2025.html'), 200)]);

    expect(app(DecreeHtmlFetcher::class)->fetchFreshHtml($url))->toBe(decreeFixture('rada_499_2025.html'));

    Storage::disk('local')->assertMissing('decrees/2025/499_2025.html');
});

it('retries the Rada page when the WAF challenge interrupts the request', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/1317/98';
    $html = decreeFixture('rada_1317_98.html');
    Http::preventStrayRequests();
    Http::fake([
        $url => Http::sequence()
            ->push('<html><body><div id="challenge-container"></div></body></html>', 202, ['x-amzn-waf-action' => 'challenge'])
            ->push($html, 200),
    ]);

    expect(app(DecreeHtmlFetcher::class)->fetchHtml($url))->toBe($html);

    Storage::disk('local')->assertExists('decrees/1998/1317_98.html');
    Http::assertSentCount(2);
});

it('does not cache the page when the WAF keeps requiring a captcha', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/18/91';
    Http::preventStrayRequests();
    Http::fake([
        $url => Http::response('<html><body><div id="captcha-container"></div><h1>Human Verification</h1></body></html>', 405, [
            'x-amzn-waf-action' => 'captcha',
        ]),
    ]);

    expect(fn () => app(DecreeHtmlFetcher::class)->fetchHtml($url))
        ->toThrow(DecreeParseException::class, __('The site protection answered instead of the decree page [:url].', ['url' => $url]));

    Storage::disk('local')->assertMissing('decrees/1991/18_91.html');
    Http::assertSentCount(3);
});

it('sends the configured WAF token cookie with the request', function () {
    $url = 'https://zakon.rada.gov.ua/laws/show/499/2025';
    config(['services.rada.waf_token' => 'test-waf-token']);
    Http::preventStrayRequests();
    Http::fake([$url => Http::response(decreeFixture('rada_499_2025.html'), 200)]);

    app(DecreeHtmlFetcher::class)->fetchHtml($url);

    Http::assertSent(fn ($request): bool => str_contains(implode('; ', $request->header('Cookie')), 'aws-waf-token=test-waf-token'));
});

it('rejects a Rada decree URL of a foreign host', function () {
    expect(fn () => app(DecreeHtmlFetcher::class)->fetchHtml('https://example.com/laws/show/1317/98'))
        ->toThrow(InvalidArgumentException::class, __('Invalid decree URL host: :url', ['url' => 'https://example.com/laws/show/1317/98']));
});

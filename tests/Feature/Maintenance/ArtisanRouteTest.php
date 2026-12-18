<?php

beforeEach(function (): void {
    config()->set('maintenance.artisan_route.enabled', true);
    config()->set('maintenance.artisan_route.token', 'test-token');
});

it('answers 404 when the maintenance route is disabled', function (): void {
    config()->set('maintenance.artisan_route.enabled', false);

    $this->get('/_maintenance/artisan?token=test-token')->assertNotFound();
});

it('rejects a request with a wrong or a missing token', function (string $query): void {
    $this->get('/_maintenance/artisan'.$query)->assertForbidden();
})->with([
    'missing token' => [''],
    'wrong token' => ['?token=wrong'],
]);

it('rejects every request when no token is configured', function (): void {
    config()->set('maintenance.artisan_route.token', '');

    $this->get('/_maintenance/artisan?token=')->assertForbidden();
});

it('runs the configured commands and reports each result', function (): void {
    config()->set('maintenance.artisan_route.commands', ['inspire']);

    $this->getJson('/_maintenance/artisan?token=test-token')
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('results.0.command', 'inspire')
        ->assertJsonPath('results.0.exit_code', 0);
});

it('skips configured commands that are not registered', function (): void {
    config()->set('maintenance.artisan_route.commands', [
        'not-a-command',
        'inspire',
    ]);

    $this->getJson('/_maintenance/artisan?token=test-token')
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.command', 'inspire');
});

it('clears the caches first and warms them afterwards', function (): void {
    expect(config('maintenance.artisan_route.commands'))->toBe([
        'filament:clear-cached-components',
        'optimize:clear',
        'filament:cache-components',
        'optimize',
    ]);
});

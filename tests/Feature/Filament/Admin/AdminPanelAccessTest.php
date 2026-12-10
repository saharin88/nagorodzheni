<?php

use App\Filament\AdminPanelAvailability;
use App\Models\User;
use Filament\Facades\Filament;

it('has the admin panel while the suite runs', function () {
    expect(AdminPanelAvailability::isEnabled())->toBeTrue()
        ->and(Filament::getPanel('admin'))->not->toBeNull();
});

it('has no admin panel outside local and the test suite', function (string $environment) {
    $this->app['env'] = $environment;

    expect(AdminPanelAvailability::isEnabled())->toBeFalse();
})->with([
    'production',
    'staging',
]);

it('opens the admin panel to an authenticated account locally', function () {
    $this->app['env'] = 'local';

    expect(User::factory()->make()->canAccessPanel(Filament::getPanel('admin')))->toBeTrue();

    $this->actingAs(User::factory()->create());

    $this->get('/admin')->assertOk();
});

it('closes the admin panel to every account outside local', function () {
    $this->actingAs(User::factory()->create());

    $this->app['env'] = 'production';

    expect(User::factory()->make()->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();

    $this->get('/admin')->assertForbidden();
});

it('answers the panel access question only for the admin panel', function () {
    $this->app['env'] = 'local';

    expect(User::factory()->make()->canAccessPanel(Filament::getPanel('user')))->toBeFalse();
});

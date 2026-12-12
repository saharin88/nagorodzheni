<?php

use App\Filament\Admin\Resources\Awards\AwardResource as AdminAwardResource;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Awardees\Pages\ListAwardees;
use App\Filament\User\Resources\Awards\AwardResource;
use App\Filament\User\Resources\Awards\Pages\ListAwards;
use App\Filament\User\Resources\Decrees\DecreeResource;
use App\Filament\User\Resources\Decrees\Pages\ListDecrees;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('user');
});

it('serves the user panel dashboard from the project root', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(AwardResource::getUrl('index'));
});

it('opens every list page without authentication', function () {
    $this->get(AwardResource::getUrl('index'))->assertOk()->assertSeeLivewire(ListAwards::class);
    $this->get(DecreeResource::getUrl('index'))->assertOk()->assertSeeLivewire(ListDecrees::class);
    $this->get(AwardeeResource::getUrl('index'))->assertOk()->assertSeeLivewire(ListAwardees::class);
});

it('defers the table loading on every list page', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);
    $decree = Decree::factory()->create(['number' => '875/2026']);
    $awardee = Awardee::factory()->for($decree, 'decree')->for($award, 'award')->create();

    $this->get(AwardResource::getUrl('index'))->assertDontSee($award->name);
    $this->get(DecreeResource::getUrl('index'))->assertDontSee($decree->number);
    $this->get(AwardeeResource::getUrl('index'))->assertDontSee($awardee->full_name);
});

it('shows the records of every list page once the table is loaded', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);
    $decree = Decree::factory()->create(['number' => '875/2026']);
    $awardee = Awardee::factory()->for($decree, 'decree')->for($award, 'award')->create();

    livewire(ListAwards::class)->loadTable()->assertSee('Герой України');
    livewire(ListDecrees::class)->loadTable()->assertSee('875/2026');
    livewire(ListAwardees::class)->loadTable()->assertSee($awardee->full_name);
});

it('registers no login, registration, password reset, email verification or profile pages', function () {
    $panel = Filament::getPanel('user');

    expect($panel->hasLogin())->toBeFalse()
        ->and($panel->hasRegistration())->toBeFalse()
        ->and($panel->hasPasswordReset())->toBeFalse()
        ->and($panel->hasEmailVerification())->toBeFalse()
        ->and($panel->hasProfile())->toBeFalse();

    $authRoutes = Collection::make(Route::getRoutes()->getRoutesByMethod()['GET'] ?? [])
        ->map(fn (IlluminateRoute $route): ?string => $route->getName())
        ->filter(fn (?string $name): bool => str_starts_with($name ?? '', 'filament.user.auth.'))
        ->values();

    expect($authRoutes->all())->toBe([]);
});

it('serves every resource registered in the public panel read-only', function () {
    $records = [
        Award::class => Award::factory()->create(),
        Awardee::class => Awardee::factory()->create(),
        Decree::class => Decree::factory()->create(),
    ];

    $resources = Filament::getPanel('user')->getResources();

    expect($resources)->not->toBeEmpty();

    foreach ($resources as $resource) {
        $model = $resource::getModel();
        $modelClass = $model instanceof Model ? $model::class : $model;

        // A resource that is not listed above would be checked against no record at all,
        // so the test fails instead of silently skipping it: add its factory here.
        expect($records)->toHaveKey($modelClass);

        $record = $records[$modelClass];

        expect($resource::canCreate())->toBeFalse()
            ->and($resource::canEdit($record))->toBeFalse()
            ->and($resource::canDelete($record))->toBeFalse()
            ->and($resource::canDeleteAny())->toBeFalse()
            ->and($resource::canViewAny())->toBeTrue()
            ->and($resource::canView($record))->toBeTrue();
    }
});

it('keeps the admin panel behind authentication', function () {
    $admin = Filament::getPanel('admin');

    $this->get(AdminAwardResource::getUrl('index', panel: 'admin'))
        ->assertRedirect((string) $admin->getLoginUrl());
});

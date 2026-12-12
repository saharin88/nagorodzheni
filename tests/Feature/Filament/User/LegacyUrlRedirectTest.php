<?php

use App\Filament\User\Pages\Information;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Awards\AwardResource;
use App\Filament\User\Resources\Awards\Pages\ListAwards;
use App\Filament\User\Resources\Decrees\DecreeResource;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\Decree;
use Filament\Facades\Filament;

beforeEach(function () {
    Filament::setCurrentPanel('user');
});

it('redirects the old list address of a resource permanently', function (string $legacySegment, string $resource): void {
    $this->get('/'.$legacySegment)
        ->assertStatus(301)
        ->assertRedirect('/'.$resource::getSlug());
})->with([
    'awards' => ['awards', AwardResource::class],
    'awardees' => ['awardees', AwardeeResource::class],
    'decrees' => ['decrees', DecreeResource::class],
]);

it('redirects the old record address of a resource permanently', function (string $legacySegment, string $resource, string $model): void {
    $record = $model::factory()->create();

    $this->get('/'.$legacySegment.'/'.$record->getRouteKey())
        ->assertStatus(301)
        ->assertRedirect('/'.$resource::getSlug().'/'.$record->getRouteKey());
})->with([
    'award' => ['awards', AwardResource::class, Award::class],
    'awardee' => ['awardees', AwardeeResource::class, Awardee::class],
    'decree' => ['decrees', DecreeResource::class, Decree::class],
]);

it('redirects the old information page address permanently', function (): void {
    $this->get('/information')
        ->assertStatus(301)
        ->assertRedirect(Information::getUrl());
});

it('carries the query string of an old address over to the new one', function (): void {
    $response = $this->get('/awardees?filters[award][values][0]=7');

    $response->assertStatus(301);

    expect(urldecode((string) $response->headers->get('Location')))
        ->toBe(url('/'.AwardeeResource::getSlug().'?filters[award][values][0]=7'));
});

it('answers the redirected address with the page itself', function (): void {
    $this->followingRedirects()
        ->get('/awards')
        ->assertOk()
        ->assertSeeLivewire(ListAwards::class);
});

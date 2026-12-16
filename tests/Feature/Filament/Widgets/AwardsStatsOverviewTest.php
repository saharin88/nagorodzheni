<?php

use App\Enums\AwardType;
use App\Filament\Admin\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Awardees\AwardeeResource as UserAwardeeResource;
use App\Filament\User\Resources\Awards\AwardResource as UserAwardResource;
use App\Filament\Widgets\AwardsStatsOverview;
use App\Models\Award;
use App\Models\Awardee;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create());
});

it('counts the awardees of every award and the posthumous ones among them', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);
    Awardee::factory()->count(2)->for($award, 'award')->create();
    Awardee::factory()->for($award, 'award')->create(['is_posthumous' => true]);

    $awardWithoutAwardees = Award::factory()->create(['name' => 'Орден Богдана Хмельницького']);

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSeeInOrder(['Герой України', '3', '(1 посмертно)'])
        ->assertDontSee($awardWithoutAwardees->name);
});

it('does not render an award that nobody has received', function () {
    Award::factory()->create(['name' => 'Герой України']);

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertDontSee('Герой України')
        ->assertDontSeeHtml('fi-wi-stats-overview-stat-value');
});

it('renders the uploaded image for an award', function () {
    Storage::fake('public');
    Storage::disk('public')->put('award-images/medal.png', 'image');

    $award = Award::factory()->create([
        'name' => 'Орден За мужність',
        'image_path' => 'award-images/medal.png',
    ]);
    Awardee::factory()->for($award, 'award')->create();

    $expectedUrl = Storage::disk('public')->url($award->image_path).'?v='.$award->updated_at->timestamp;

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSeeHtml('src="'.e($expectedUrl).'"')
        ->assertSeeHtml('class="size-20 object-contain"')
        ->assertSeeHtml('$refs.awardImageDialog.showModal()');
});

it('renders a fallback trophy icon when an award image is missing', function () {
    $award = Award::factory()->create([
        'name' => 'Орден За мужність',
        'image_path' => null,
    ]);
    Awardee::factory()->for($award, 'award')->create();

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertDontSeeHtml('<img')
        ->assertSeeHtml('size-12');
});

it('caches award statistics as plain arrays instead of serialized models', function () {
    $award = Award::factory()->create(['name' => 'Герой України']);
    Awardee::factory()->for($award, 'award')->create();

    livewire(AwardsStatsOverview::class)
        ->assertOk();

    expect(Cache::get(AwardsStatsOverview::CACHE_KEY))->toBeArray();

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSee('Герой України')
        ->assertSee('1');
});

it('orders the awards by their sort position', function () {
    $lastAward = Award::factory()->create(['name' => 'Герой України', 'sort' => 3]);
    $firstAward = Award::factory()->create(['name' => 'Орден Богдана Хмельницького', 'sort' => 1]);
    $middleAward = Award::factory()->create(['name' => 'Хрест бойових заслуг', 'sort' => 2]);

    Awardee::factory()->count(5)->for($lastAward, 'award')->create();
    Awardee::factory()->for($firstAward, 'award')->create();
    Awardee::factory()->for($middleAward, 'award')->create();

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSeeInOrder(['Орден Богдана Хмельницького', 'Хрест бойових заслуг', 'Герой України']);
});

it('links every award to the awardees of that award', function () {
    $award = Award::factory()->create();
    Awardee::factory()->for($award, 'award')->create();

    $url = AwardeeResource::getFilteredIndexUrl(['award' => [$award->getKey()]]);

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSeeHtml('href="'.e($url).'"');
});

it('renders without links in a panel that has no awardee resource', function () {
    Filament::registerPanel(Panel::make()->id('guest')->path('guest'));
    Filament::setCurrentPanel('guest');

    $award = Award::factory()->create(['name' => 'Герой України']);
    Awardee::factory()->for($award, 'award')->create();

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSee('Герой України')
        ->assertDontSeeHtml('href=');
});

it('is registered on the dashboard of the panel', function () {
    expect(Filament::getWidgets())->toContain(AwardsStatsOverview::class);
});

it('links every award to its own page in a panel that has one', function () {
    Filament::setCurrentPanel('user');

    $award = Award::factory()->create(['name' => 'Герой України']);
    Awardee::factory()->for($award, 'award')->create();

    $awardUrl = UserAwardResource::getUrl('view', ['record' => $award]);
    $awardeesUrl = UserAwardeeResource::getFilteredIndexUrl(['award' => [$award->getKey()]]);

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSeeHtml('href="'.e($awardUrl).'"')
        ->assertDontSeeHtml('href="'.e($awardeesUrl).'"');
});

it('aggregates the honorary titles into one stat card', function () {
    $doctor = Award::factory()->create([
        'name' => 'Заслужений лікар України',
        'type' => AwardType::HonoraryTitle,
        'sort' => 1,
    ]);
    $artist = Award::factory()->create([
        'name' => 'Народний артист України',
        'type' => AwardType::HonoraryTitle,
        'sort' => 2,
    ]);

    Awardee::factory()->count(2)->for($doctor, 'award')->create();
    Awardee::factory()->for($artist, 'award')->create(['is_posthumous' => true]);

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSeeInOrder(['Почесні звання України', '3', '(1 посмертно)'])
        ->assertDontSee('Заслужений лікар України')
        ->assertDontSee('Народний артист України');
});

it('aggregates the state prizes into one stat card', function () {
    $shevchenko = Award::factory()->create([
        'name' => 'Національна премія України імені Тараса Шевченка',
        'type' => AwardType::StatePrize,
        'sort' => 1,
    ]);
    $dovzhenko = Award::factory()->create([
        'name' => 'Державна премія України імені Олександра Довженка',
        'type' => AwardType::StatePrize,
        'sort' => 2,
    ]);

    Awardee::factory()->for($shevchenko, 'award')->create();
    Awardee::factory()->for($dovzhenko, 'award')->create(['is_posthumous' => true]);

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSeeInOrder(['Державні премії України', '2', '(1 посмертно)'])
        ->assertDontSee('Національна премія України імені Тараса Шевченка')
        ->assertDontSee('Державна премія України імені Олександра Довженка');
});

it('links the aggregated stat to the awardees filtered by the award type', function () {
    $award = Award::factory()->create([
        'name' => 'Заслужений лікар України',
        'type' => AwardType::HonoraryTitle,
    ]);
    Awardee::factory()->for($award, 'award')->create();

    $url = AwardeeResource::getFilteredIndexUrl([
        'award_type' => [AwardType::HonoraryTitle->value],
    ]);

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSeeHtml('href="'.e($url).'"')
        ->assertDontSeeHtml('href="'.e(AwardeeResource::getFilteredIndexUrl(['award' => [$award->getKey()]])).'"');
});

it('links the aggregated stat of the user panel to the filtered awardees of that panel', function () {
    Filament::setCurrentPanel('user');

    $award = Award::factory()->create([
        'name' => 'Заслужений лікар України',
        'type' => AwardType::HonoraryTitle,
    ]);
    Awardee::factory()->for($award, 'award')->create();

    $url = UserAwardeeResource::getFilteredIndexUrl([
        'award_type' => [AwardType::HonoraryTitle->value],
    ]);

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSeeHtml('href="'.e($url).'"')
        ->assertDontSeeHtml('href="'.e(UserAwardResource::getUrl('view', ['record' => $award])).'"');
});

it('renders the emblem of the generalized award on the aggregated cards', function () {
    Storage::fake('public');
    Storage::disk('public')->put('award-images/award-29.webp', 'image');
    Storage::disk('public')->put('award-images/award-278.webp', 'image');

    $title = Award::factory()->create([
        'name' => 'Заслужений лікар України',
        'type' => AwardType::HonoraryTitle,
    ]);
    $prize = Award::factory()->create([
        'name' => 'Державна премія України в галузі освіти',
        'type' => AwardType::StatePrize,
    ]);

    Awardee::factory()->for($title, 'award')->create();
    Awardee::factory()->for($prize, 'award')->create();

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSeeHtml('src="'.e(Storage::disk('public')->url('award-images/award-29.webp')).'?v=')
        ->assertSeeHtml('src="'.e(Storage::disk('public')->url('award-images/award-278.webp')).'?v=');
});

it('capitalizes the first letter of the award name in the stats', function () {
    $award = Award::factory()->create(['name' => 'орден «За мужність» ІІІ ступеня']);
    Awardee::factory()->for($award, 'award')->create();

    livewire(AwardsStatsOverview::class)
        ->assertOk()
        ->assertSee('Орден «За мужність» ІІІ ступеня')
        ->assertDontSee('орден «За мужність» ІІІ ступеня');
});

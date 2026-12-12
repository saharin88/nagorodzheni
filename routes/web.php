<?php

use App\Filament\User\Pages\Information;
use App\Filament\User\Resources\Awardees\AwardeeResource;
use App\Filament\User\Resources\Awards\AwardResource;
use App\Filament\User\Resources\Decrees\DecreeResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Legacy public addresses
|--------------------------------------------------------------------------
|
| The public panel used to serve its resources and its information page under
| the English segments, and those addresses are already published. Every old
| address therefore answers with a permanent redirect to the current one.
|
| The target is asked from the resource or the page itself, so a later rename
| cannot leave the redirect behind, and the query string is carried over: a
| bookmarked filtered table opens the very same filtered table. The block can
| be dropped once the old addresses stop receiving traffic.
|
*/

$permanentRedirect = static function (Request $request, string $target): RedirectResponse {
    $queryString = $request->getQueryString();

    return redirect()->to($queryString === null ? $target : $target.'?'.$queryString, 301);
};

$legacyResourceSegments = [
    'awards' => AwardResource::class,
    'awardees' => AwardeeResource::class,
    'decrees' => DecreeResource::class,
];

foreach ($legacyResourceSegments as $legacySegment => $resource) {
    Route::get(
        $legacySegment,
        fn (Request $request): RedirectResponse => $permanentRedirect($request, '/'.$resource::getSlug()),
    );

    Route::get(
        $legacySegment.'/{record}',
        fn (Request $request, string $record): RedirectResponse => $permanentRedirect($request, '/'.$resource::getSlug().'/'.$record),
    );
}

Route::get(
    'information',
    fn (Request $request): RedirectResponse => $permanentRedirect($request, Information::getUrl()),
);

Route::get('/_maintenance/artisan', function (Request $request) {
    if (! (bool) config('maintenance.artisan_route.enabled', false)) {
        abort(404);
    }

    $expectedToken = (string) config('maintenance.artisan_route.token', '');
    $providedToken = (string) $request->query('token', '');

    if (($expectedToken === '') || ! hash_equals($expectedToken, $providedToken)) {
        abort(403);
    }

    $availableCommands = Artisan::all();

    $configuredCommands = config('maintenance.artisan_route.commands', []);

    if (! is_array($configuredCommands)) {
        $configuredCommands = [];
    }

    $commands = array_values(array_filter(
        $configuredCommands,
        fn (mixed $command): bool => is_string($command)
            && ($command !== '')
            && array_key_exists($command, $availableCommands),
    ));

    $results = [];

    foreach ($commands as $command) {
        $exitCode = Artisan::call($command);
        $rawOutput = trim(Artisan::output());

        if ($rawOutput === '') {
            $lines = [];
        } else {
            $splitOutput = preg_split('/\r\n|\r|\n/', $rawOutput);

            $lines = $splitOutput === false
                ? []
                : array_values(array_filter(
                    $splitOutput,
                    fn (string $line): bool => trim($line) !== '',
                ));
        }

        $results[] = [
            'command' => $command,
            'exit_code' => $exitCode,
            'output' => $lines,
        ];
    }

    $hasFailedCommand = collect($results)->contains(
        fn (array $result): bool => $result['exit_code'] !== 0,
    );

    return response()->json([
        'ok' => ! $hasFailedCommand,
        'executed_at' => now()->toIso8601String(),
        'results' => $results,
        'note' => 'Temporary maintenance route. Disable and remove after use.',
    ], $hasFailedCommand ? 500 : 200);
})->middleware('throttle:'.config('maintenance.artisan_route.throttle', '6,1'));

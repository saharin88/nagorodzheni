<?php

use App\Models\Decree;

it('restores the decree number from the route slug', function () {
    expect(Decree::slugToNumber('1317-98'))->toBe('1317/98')
        ->and(Decree::slugToNumber('875-2026'))->toBe('875/2026');
});

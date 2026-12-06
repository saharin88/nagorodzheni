<?php

use App\Models\Decree;

it('builds the address of the decree in the Verkhovna Rada archive from its number', function () {
    expect(Decree::factory()->make(['number' => '460/2008'])->rada_url)
        ->toBe('https://zakon.rada.gov.ua/laws/show/460/2008');
});

it('takes the base address of the archive from the configuration', function () {
    config(['services.rada.documents_url' => 'https://example.com/laws/show/']);

    expect(Decree::factory()->make(['number' => '460/2008'])->rada_url)
        ->toBe('https://example.com/laws/show/460/2008');
});

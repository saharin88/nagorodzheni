<?php

it('adds the TDM reservation header to public panel GET responses', function () {
    $this->get('/informatsiia')
        ->assertOk()
        ->assertHeader('tdm-reservation', '1');
});

it('does not reject a GPTBot request', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; GPTBot/1.2)')
        ->get('/informatsiia')
        ->assertOk()
        ->assertHeader('tdm-reservation', '1');
});

it('publishes the TDM reservation as a valid TDMRep JSON array', function () {
    $content = file_get_contents(public_path('.well-known/tdmrep.json'));

    expect($content)->not->toBeFalse();

    $data = json_decode((string) $content, true, 512, JSON_THROW_ON_ERROR);

    expect($data)->toBe([
        [
            'location' => '/',
            'tdm-reservation' => 1,
        ],
    ]);
});

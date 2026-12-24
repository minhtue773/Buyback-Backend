<?php

it('serves the mock PKD catalog without authentication', function () {
    $response = $this->getJson('/api/pkd/catalog');

    $response->assertOk()
        ->assertJsonStructure(['bg' => ['sp', 'tab'], 'anh']);

    expect($response->json('bg.sp'))->toBeArray()->not->toBeEmpty();
});

it('serves the mock PKD trade-in price rules without authentication', function () {
    $response = $this->getJson('/api/pkd/trade-in-rules');

    $response->assertOk()
        ->assertJsonStructure([
            'tc' => [
                'may',
                'ipad' => ['dong'],
                'macbook' => ['dong'],
                'cu' => ['dong'],
                'moi' => ['dong'],
            ],
        ]);

    expect($response->json('tc.may'))->toBeArray()->not->toBeEmpty();
});

it('returns 503 when the mock catalog file is unavailable', function () {
    config(['services.pkd.mock_catalog_path' => storage_path('app/pkd/mock/missing.json')]);

    $this->getJson('/api/pkd/catalog')
        ->assertServiceUnavailable()
        ->assertJsonPath('message', 'Dữ liệu mock PKD hiện không khả dụng hoặc không đúng định dạng.');
});

it('returns 503 when the mock price rules file has an invalid schema', function () {
    config(['services.pkd.mock_trade_in_rules_path' => base_path('composer.json')]);

    $this->getJson('/api/pkd/trade-in-rules')
        ->assertServiceUnavailable()
        ->assertJsonPath('message', 'Dữ liệu mock PKD hiện không khả dụng hoặc không đúng định dạng.');
});

<?php

use App\Support\SecurityConfiguration;

beforeEach(function () {
    config([
        'app.env' => 'production', 'app.debug' => false,
        'app.url' => 'https://erp.example.org', 'app.key' => 'base64:'.base64_encode(str_repeat('s', 32)),
        'frontend.secure_cookie' => true, 'frontend.origins' => ['https://erp.example.org'],
        'cors.allowed_origins' => ['https://erp.example.org'], 'cors.allowed_origins_patterns' => [],
        'cache.limiter' => 'file', 'cache.stores.file.driver' => 'file',
    ]);
});

it('accepts explicit secure production configuration without changing it', function () {
    expect(app(SecurityConfiguration::class)->failures())->toBe([]);
    $this->artisan('security:check')->assertSuccessful();
    expect(config('app.key'))->toBe('base64:'.base64_encode(str_repeat('s', 32)));
});

it('fails the production check on unsafe settings without disclosing their values', function (string $key, mixed $value) {
    config([$key => $value]);
    expect(app(SecurityConfiguration::class)->failures())->not->toBe([]);
    $this->artisan('security:check')->doesntExpectOutputToContain('base64:'.base64_encode(str_repeat('s', 32)))->assertFailed();
})->with([
    ['app.env', 'local'], ['app.debug', true], ['frontend.secure_cookie', false],
    ['app.url', 'http://erp.example.org'], ['app.url', 'https://localhost:3158'],
    ['app.url', 'https://127.0.0.1'], ['app.url', 'https://10.0.0.1'],
    ['app.url', 'https://username:private-password@erp.example.org'],
    ['frontend.origins', ['*']], ['frontend.origins', []],
    ['frontend.origins', ['https://erp.example.org/path']],
    ['cors.allowed_origins', ['*']], ['cors.allowed_origins_patterns', ['.*']],
    ['app.key', 'base64:not-valid!'], ['app.key', 'short'], ['cache.limiter', 'array'], ['cache.limiter', 'null'], ['app.key', ''],
]);

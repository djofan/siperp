<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;

class SecurityConfiguration
{
    /** Return labels only: never include environment values, keys or credentials. */
    public function failures(): array
    {
        $failures = [];
        if (config('app.env') !== 'production') {
            $failures[] = 'APP_ENV harus production pada VPS.';
        }
        if (config('app.debug')) {
            $failures[] = 'APP_DEBUG harus false.';
        }
        if (! config('frontend.secure_cookie')) {
            $failures[] = 'Cookie autentikasi wajib Secure pada HTTPS.';
        }
        if (! $this->publicHttps(config('app.url'))) {
            $failures[] = 'APP_URL harus berupa URL HTTPS publik tanpa kredensial.';
        }
        $origins = config('frontend.origins', []);
        if ($origins === [] || collect($origins)->contains(fn ($origin) => ! $this->publicHttps($origin, true))) {
            $failures[] = 'FRONTEND_ORIGINS harus berisi origin HTTPS publik yang eksplisit.';
        }
        if (collect(config('cors.allowed_origins', []))->contains(fn ($origin) => ! $this->publicHttps($origin, true))
            || config('cors.allowed_origins_patterns', []) !== []) {
            $failures[] = 'CORS harus menggunakan origin HTTPS eksplisit tanpa wildcard/pattern.';
        }
        $limiter = config('cache.limiter') ?: config('cache.default');
        if (! in_array(config('cache.stores.'.$limiter.'.driver'), ['file', 'database', 'redis', 'memcached', 'dynamodb'], true)) {
            $failures[] = 'Cache rate limiter harus persisten antar request.';
        }
        $key = config('app.key');
        $rawKey = is_string($key) && str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if (! is_string($rawKey) || ! Encrypter::supported($rawKey, (string) config('app.cipher'))) {
            $failures[] = 'APP_KEY wajib tersedia; jangan mengganti kunci server yang sudah digunakan.';
        }

        return $failures;
    }

    private function publicHttps(mixed $value, bool $origin = false): bool
    {
        if (! is_string($value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return false;
        }
        $parts = parse_url($value);
        $host = strtolower($parts['host'] ?? '');
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || str_contains($host, '*')
            || $host === 'localhost' || str_ends_with($host, '.localhost') || ! str_contains($host, '.')) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        return ! $origin || ! isset($parts['path']) || in_array($parts['path'], ['', '/'], true);
    }
}

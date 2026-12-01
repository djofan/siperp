<?php

use App\Modules\Keuangan\Services\FinanceTransfer;
use Illuminate\Contracts\Console\Kernel;

// Included in a private SFTP bundle. No route, deployment or application configuration change.
try {
    if (PHP_SAPI !== 'cli' || $argc < 4 || ! in_array($argv[1], ['plan', 'apply', 'verify'], true)) {
        throw new RuntimeException('Usage: transfer-keuangan.php plan|apply|verify API_DIR BUNDLE_DIR [PLAN BACKUP SHA256]');
    }
    $mode = $argv[1];
    $api = realpath($argv[2]);
    $bundle = realpath($argv[3]);
    if (! $api || ! $bundle || ! is_file($api.'/vendor/autoload.php')) {
        throw new RuntimeException('Direktori aplikasi/paket tidak valid.');
    }
    require $api.'/vendor/autoload.php';
    // Load the reviewed bundled implementation, without modifying the active release.
    $implementation = is_file($bundle.'/FinanceTransfer.php') ? $bundle.'/FinanceTransfer.php' : __DIR__.'/../app/Modules/Keuangan/Services/FinanceTransfer.php';
    require_once $implementation;
    $app = require $api.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $transfer = new FinanceTransfer;
    if ($mode === 'plan') {
        $result = $transfer->plan($bundle, 'siperp');
    } elseif ($mode === 'verify') {
        $result = $transfer->verify($bundle, 'siperp');
    } else {
        if ($argc !== 7) {
            throw new RuntimeException('Apply memerlukan plan dan backup terverifikasi.');
        }
        $plan = json_decode(file_get_contents($argv[4]), true, 32, JSON_THROW_ON_ERROR);
        $result = $transfer->apply($bundle, 'siperp', $plan['reviewToken'], $argv[5], $argv[6]);
    }
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
    exit(empty($result['conflicts']) ? 0 : 2);
} catch (Throwable $error) {
    // Never print SQL bindings, password hashes, private recipients, notes or .env contents.
    $reason = get_class($error) === RuntimeException::class ? $error->getMessage() : get_class($error);
    fwrite(STDERR, 'TRANSFER_STOPPED: '.$reason.PHP_EOL);
    exit(1);
}

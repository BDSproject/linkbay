<?php

declare(strict_types=1);

/**
 * CLI entry point for the LinkBay cron (development / local cron).
 *
 * Usage:
 *   docker exec -w /var/www/html linkbay-prestashop-1 php modules/linkbay/cron-cli.php all
 *   docker exec -w /var/www/html linkbay-prestashop-1 php modules/linkbay/cron-cli.php stock
 *   docker exec -w /var/www/html linkbay-prestashop-1 php modules/linkbay/cron-cli.php import
 *   docker exec -w /var/www/html linkbay-prestashop-1 php modules/linkbay/cron-cli.php price
 *   docker exec -w /var/www/html linkbay-prestashop-1 php modules/linkbay/cron-cli.php orders
 *
 * The "type" argument accepts "stock", "import", "price", "orders", "queue",
 * "progress" or "all" (default).
 * This file is not used by the HTTP cron endpoint (controllers/front/cron.php).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$configFile = dirname(__DIR__, 2) . '/config/config.inc.php';

if (!is_file($configFile)) {
    fwrite(STDERR, 'PrestaShop config not found: ' . $configFile . PHP_EOL);
    exit(1);
}

require $configFile;

$composerAutoloader = __DIR__ . '/vendor/autoload.php';
if (is_file($composerAutoloader)) {
    require_once $composerAutoloader;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'LinkBay\\';

        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    });
}

$type = (string) ($argv[1] ?? 'all');
$processor = new \LinkBay\Cron\CronProcessor(\Context::getContext());
$result = $processor->run($type);

echo json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;

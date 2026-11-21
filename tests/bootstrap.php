<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

define('ABSPATH', __DIR__ . '/stubs/');
define('WC_VERSION', '9.0.0-stub');
define('QASIMHA_PG_VERSION', '0.1.0');
define('QASIMHA_PG_FILE', dirname(__DIR__) . '/qasimha-payment-gateway.php');
define('QASIMHA_PG_DIR', dirname(__DIR__) . '/');
define('QASIMHA_PG_URL', 'https://shop.example/wp-content/plugins/qasimha-payment-gateway/');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('WEEK_IN_SECONDS', 604800);

require __DIR__ . '/stubs/wc-classes.php';
require __DIR__ . '/stubs/wp-functions.php';

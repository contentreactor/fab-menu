<?php
declare(strict_types=1);

// The sandbox DDEV serves: a Craft install with the plugin in it, for trying things out in a browser.
// The tests boot the same install through Craft Pest, without going through this file.

define('CRAFT_BASE_PATH', dirname(__DIR__));
define('CRAFT_VENDOR_PATH', dirname(__DIR__, 3) . '/vendor');

require CRAFT_VENDOR_PATH . '/autoload.php';

/** @var craft\web\Application $app */
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/web.php';
$app->run();

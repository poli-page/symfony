<?php

declare(strict_types=1);

// Autoloads the example app and its tests with the bundle's own vendor/, so
// ExampleAppSuiteTest runs them without installing example-app/. The maps are
// read from the app's composer.json, so a wrong one there fails that test.
$loader = require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = dirname(__DIR__, 2).'/example-app/';
$composer = json_decode((string) file_get_contents($app.'composer.json'), true, 512, \JSON_THROW_ON_ERROR);
foreach (['autoload', 'autoload-dev'] as $section) {
    foreach ($composer[$section]['psr-4'] as $prefix => $directory) {
        $loader->addPsr4($prefix, $app.$directory);
    }
}

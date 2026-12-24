<?php

declare(strict_types=1);

// Autoloads the example app and its tests with the bundle's own vendor/, so
// ExampleAppSuiteTest runs them without installing example-app/.
$loader = require dirname(__DIR__, 2).'/vendor/autoload.php';
$loader->addPsr4('App\\Tests\\', dirname(__DIR__, 2).'/example-app/tests/');
$loader->addPsr4('App\\', dirname(__DIR__, 2).'/example-app/src/');

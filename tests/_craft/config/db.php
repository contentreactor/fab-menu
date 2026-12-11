<?php
declare(strict_types=1);

use craft\helpers\App;

// Settings missing from the environment are left out, so Craft's defaults apply, e.g. PostgreSQL's `public` schema
return array_filter([
	'driver' => App::env('CRAFT_DB_DRIVER'),
	'server' => App::env('CRAFT_DB_SERVER'),
	'port' => App::env('CRAFT_DB_PORT'),
	'database' => App::env('CRAFT_DB_DATABASE'),
	'user' => App::env('CRAFT_DB_USER'),
	'password' => App::env('CRAFT_DB_PASSWORD'),
	'schema' => App::env('CRAFT_DB_SCHEMA'),
	'tablePrefix' => App::env('CRAFT_DB_TABLE_PREFIX'),
], fn(mixed $value): bool => $value !== null);

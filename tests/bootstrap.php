<?php

require_once __DIR__.'/Support/TestEnvironmentSafety.php';

use Tests\Support\TestEnvironmentSafety;

TestEnvironmentSafety::assertBootstrapEnvironment();

require dirname(__DIR__).'/vendor/autoload.php';

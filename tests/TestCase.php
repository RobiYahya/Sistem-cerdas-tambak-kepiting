<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $config = $app['config'];

        if (! $app->environment('testing') || $config->get('database.default') !== 'mysql'
            || $config->get('database.connections.mysql.database') !== 'aquacrab_testing') {
            throw new RuntimeException('Tes AquaCrab hanya boleh berjalan pada database MySQL aquacrab_testing.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        config([
            'services.aquacrab.dispatch_enabled' => false,
            'services.aquacrab.mqtt_publish_enabled' => false,
            'services.aquacrab.mqtt_actuation_enabled' => false,
        ]);
        $this->withoutVite();
    }
}

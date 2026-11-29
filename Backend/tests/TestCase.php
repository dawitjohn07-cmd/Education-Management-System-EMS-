<?php

namespace Tests;

use Illuminate\Cache\CacheManager;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public const TEST_APP_KEY = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=';

    protected function setUp(): void
    {
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';
        $_SERVER['APP_ENV'] = 'testing';

        parent::setUp();

        putenv('APP_KEY='.self::TEST_APP_KEY);
        $_ENV['APP_KEY'] = self::TEST_APP_KEY;
        $_SERVER['APP_KEY'] = self::TEST_APP_KEY;
        $this->app['config']->set('app.key', self::TEST_APP_KEY);

        $this->app['config']->set('cache.default', 'array');
        $this->app['config']->set('cache.limiter', 'array');
        $cacheManager = $this->app->make(CacheManager::class);
        $cacheManager->setDefaultDriver('array');
        $cacheManager->forgetDriver('array');
        $this->app->forgetInstance('cache.store');
        $this->app->forgetInstance(RateLimiter::class);
    }
}

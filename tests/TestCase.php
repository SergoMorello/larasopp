<?php

namespace Larasopp\Tests;

use Larasopp\LarasoppServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
	protected function getPackageProviders($app): array
	{
		return [LarasoppServiceProvider::class];
	}

	protected function defineEnvironment($app): void
	{
		$app['config']->set('broadcasting.default', 'larasopp');
		$app['config']->set('broadcasting.connections.larasopp', [
			'driver' => 'larasopp',
			'host' => 'ws://127.0.0.1:3001',
			'key' => 'secret-key',
		]);
		// auth:api: the tests log users in with actingAs(), the driver is never asked.
		$app['config']->set('auth.guards.api', ['driver' => 'session', 'provider' => 'users']);
	}
}

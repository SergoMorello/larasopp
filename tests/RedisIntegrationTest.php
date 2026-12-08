<?php

namespace Larasopp\Tests;

use Illuminate\Support\Facades\Broadcast;

/**
 * Against a real redis-server through phpredis: what larasopp-server must listen to, prefix included.
 * Skipped without the redis extension or redis-server.
 */
class RedisIntegrationTest extends TestCase
{
	/** @var resource|null */
	private static $process;

	private static int $port = 0;

	public static function setUpBeforeClass(): void
	{
		if (! extension_loaded('redis') || ! trim((string) shell_exec('command -v redis-server'))) {
			return;
		}
		$probe = stream_socket_server('tcp://127.0.0.1:0');
		self::$port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
		fclose($probe);

		$null = ['file', '/dev/null', 'w'];
		self::$process = proc_open(['redis-server', '--port', (string) self::$port, '--save', '', '--appendonly', 'no'], [1 => $null, 2 => $null], $pipes);
		for ($i = 0; $i < 100 && ! @fsockopen('127.0.0.1', self::$port); $i++) {
			usleep(20000);
		}
	}

	public static function tearDownAfterClass(): void
	{
		if (self::$process) {
			proc_terminate(self::$process);
			proc_close(self::$process);
		}
	}

	protected function setUp(): void
	{
		parent::setUp();
		if (! self::$process) {
			$this->markTestSkipped('needs the redis extension and redis-server');
		}
		$this->app['config']->set('database.redis.client', 'phpredis');
		$this->app['config']->set('database.redis.options.prefix', 'app_database_');
		$this->app['config']->set('database.redis.default', ['host' => '127.0.0.1', 'port' => self::$port, 'database' => 0]);
	}

	private function raw(): \Redis
	{
		$redis = new \Redis;
		$redis->connect('127.0.0.1', self::$port);

		return $redis;
	}

	public function test_the_stream_key_gets_the_connection_prefix(): void
	{
		$this->app['config']->set('broadcasting.connections.larasopp.transport', 'redis');
		$this->app['config']->set('broadcasting.connections.larasopp.redis', ['mode' => 'stream', 'max_length' => 100]);

		Broadcast::connection('larasopp')->broadcast(['news'], 'Posted', ['id' => 1]);

		$entries = $this->raw()->xRange('app_database_larasopp', '-', '+');
		$this->assertCount(1, $entries);
		$this->assertSame('news', json_decode(array_values($entries)[0]['data'], true)['events'][0]['channel']);
	}

	public function test_the_pubsub_channel_gets_the_connection_prefix(): void
	{
		$this->app['config']->set('broadcasting.connections.larasopp.transport', 'redis');

		// SUBSCRIBE blocks its connection: the subscriber runs apart, as larasopp-server does.
		$subscriber = proc_open(
			['redis-cli', '-p', (string) self::$port, '--no-raw', 'PSUBSCRIBE', '*larasopp'],
			[1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes
		);
		stream_set_blocking($pipes[1], false);
		$output = '';
		$read = function (string $until) use ($pipes, &$output) {
			for ($i = 0; $i < 100 && strpos($output, $until) === false; $i++) {
				$output .= (string) fread($pipes[1], 8192);
				usleep(20000);
			}
		};
		$read('psubscribe');

		Broadcast::connection('larasopp')->broadcast(['news'], 'Posted', ['id' => 1]);
		$read('pmessage');
		proc_terminate($subscriber);
		proc_close($subscriber);

		$this->assertStringContainsString('"app_database_larasopp"', $output);
	}
}

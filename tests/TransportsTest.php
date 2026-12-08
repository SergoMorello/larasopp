<?php

namespace Larasopp\Tests;

use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Http;
use Larasopp\Larasopp;
use Larasopp\Transports\HttpTransport;
use Larasopp\Transports\RedisTransport;
use Larasopp\Transports\TransportFactory;

class TransportsTest extends TestCase
{
	private const EVENTS = [
		['access' => 'public', 'channel' => 'news', 'event' => 'Posted', 'message' => ['id' => 1]],
		['access' => 'private', 'channel' => 'orders.5', 'event' => 'Posted', 'message' => ['id' => 1]],
	];

	private function useTransport(array $config): void
	{
		$this->app['config']->set('broadcasting.connections.larasopp', array_merge([
			'driver' => 'larasopp',
			'host' => 'ws://127.0.0.1:3001',
			'key' => 'secret-key',
		], $config));
	}

	private function broadcastToTwoChannels(): void
	{
		Broadcast::connection('larasopp')->broadcast(['news', 'private-orders.5'], 'Posted', ['id' => 1]);
	}

	public function test_an_unknown_transport_is_refused(): void
	{
		$this->useTransport(['transport' => 'carrier-pigeon']);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('"transport"');

		Broadcast::connection('larasopp');
	}

	public function test_http_posts_every_channel_in_one_request_with_the_key_in_a_header(): void
	{
		Http::fake(['*' => Http::response(['ok' => true])]);
		$this->useTransport(['transport' => 'http', 'host' => 'wss://ws.example.com/']);

		$this->broadcastToTwoChannels();

		Http::assertSentCount(1);
		Http::assertSent(fn (Request $request) => $request->url() === 'https://ws.example.com/events'
			&& $request->method() === 'POST'
			&& $request->header('X-Larasopp-Key') === ['secret-key']
			&& $request->data() === ['events' => self::EVENTS]);
	}

	public function test_http_errors_become_broadcast_exceptions(): void
	{
		Http::fake(['*' => Http::response(['ok' => false, 'error' => 'wrong key'], 401)]);
		$this->useTransport(['transport' => 'http']);

		$this->expectException(BroadcastException::class);

		$this->broadcastToTwoChannels();
	}

	public function test_http_needs_host_and_key(): void
	{
		$this->expectException(BroadcastException::class);

		(new Larasopp([], new HttpTransport(Http::getFacadeRoot(), 'ws://server', '')))->trigger('news', 'Posted', []);
	}

	public function test_redis_pubsub_publishes_every_channel_in_one_message(): void
	{
		$redis = new FakeRedis;
		$this->app->instance('redis', $redis);
		$this->useTransport(['transport' => 'redis', 'redis' => ['connection' => 'broadcasting', 'channel' => 'events']]);

		$this->broadcastToTwoChannels();

		$this->assertCount(1, $redis->commands);
		$this->assertSame('broadcasting', $redis->commands[0]['connection']);
		$this->assertSame('publish', $redis->commands[0]['command']);
		[$channel, $message] = $redis->commands[0]['arguments'];
		$this->assertSame('events', $channel);
		$this->assertSame(['events' => self::EVENTS], json_decode($message, true));
	}

	public function test_redis_defaults_to_pubsub_on_the_default_connection_and_the_larasopp_channel(): void
	{
		$redis = new FakeRedis;
		$this->app->instance('redis', $redis);
		$this->useTransport(['transport' => 'redis']);

		$this->broadcastToTwoChannels();

		$this->assertNull($redis->commands[0]['connection']);
		$this->assertSame('publish', $redis->commands[0]['command']);
		$this->assertSame('larasopp', $redis->commands[0]['arguments'][0]);
	}

	public function test_redis_stream_adds_an_entry_trimmed_to_max_length(): void
	{
		$redis = new FakeRedis;
		$this->app->instance('redis', $redis);
		$this->useTransport(['transport' => 'redis', 'redis' => ['mode' => 'stream', 'channel' => 'events', 'max_length' => 500]]);

		$this->broadcastToTwoChannels();

		$this->assertSame('eval', $redis->commands[0]['command']);
		[$script, $keys, $stream, $maxLength, $message] = $redis->commands[0]['arguments'];
		$this->assertStringContainsString("'XADD'", $script);
		$this->assertSame([1, 'events', 500], [$keys, $stream, $maxLength]);
		$this->assertSame(['events' => self::EVENTS], json_decode($message, true));
	}

	public function test_an_unknown_redis_mode_is_refused(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		new RedisTransport(new FakeRedis, null, 'larasopp', 'queue');
	}

	public function test_redis_errors_become_broadcast_exceptions(): void
	{
		$redis = new FakeRedis;
		$redis->failWith = new \RuntimeException('Connection refused');

		$this->expectException(BroadcastException::class);
		$this->expectExceptionMessage('Connection refused');

		(new Larasopp([], new RedisTransport($redis, null)))->trigger('news', 'Posted', []);
	}

	public function test_the_factory_builds_websocket_by_default(): void
	{
		$this->assertInstanceOf(
			\Larasopp\Transports\WebSocketTransport::class,
			TransportFactory::make(['host' => 'ws://server', 'key' => 'k'], $this->app)
		);
	}
}

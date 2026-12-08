<?php

namespace Larasopp\Tests;

use Illuminate\Broadcasting\BroadcastException;
use Larasopp\Larasopp;

class LarasoppTest extends TestCase
{
	public function test_channel_type_comes_from_the_name_prefix(): void
	{
		$this->assertSame('private', Larasopp::channelType('private-orders.5'));
		$this->assertSame('presence', Larasopp::channelType('presence-room.1'));
		$this->assertSame('public', Larasopp::channelType('news'));
		$this->assertSame('public', Larasopp::channelType('privately-named'));
	}

	public function test_the_full_channel_name_is_sent(): void
	{
		$larasopp = new FakeLarasopp(['host' => 'ws://server', 'key' => 'k']);

		$larasopp->trigger('private-orders.5', 'OrderShipped', ['id' => 5], 'socket-1');

		$this->assertSame([[
			'type' => 'private',
			'channel' => 'private-orders.5',
			'event' => 'OrderShipped',
			'message' => ['id' => 5],
			'socket' => 'socket-1',
		]], $larasopp->sent);
	}

	public function test_no_socket_field_without_to_others(): void
	{
		$larasopp = new FakeLarasopp(['host' => 'ws://server', 'key' => 'k']);

		$larasopp->trigger('news', 'Posted', []);

		$this->assertArrayNotHasKey('socket', $larasopp->sent[0]);
	}

	public function test_missing_host_or_key_is_a_broadcast_exception(): void
	{
		$this->expectException(BroadcastException::class);

		(new FakeLarasopp(['host' => 'ws://server']))->trigger('news', 'Posted', []);
	}

	public function test_connection_errors_become_broadcast_exceptions(): void
	{
		$larasopp = new FakeLarasopp(['host' => 'ws://server', 'key' => 'k']);
		$larasopp->failWith = new \RuntimeException('Connection refused');

		$this->expectException(BroadcastException::class);
		$this->expectExceptionMessage('Connection refused');

		$larasopp->trigger('news', 'Posted', []);
	}

	public function test_an_unreachable_server_is_a_broadcast_exception(): void
	{
		$larasopp = new Larasopp(['host' => 'ws://127.0.0.1:1', 'key' => 'k']);

		$this->expectException(BroadcastException::class);

		$larasopp->trigger('news', 'Posted', []);
	}
}

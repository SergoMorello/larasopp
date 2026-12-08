<?php

namespace Larasopp\Tests;

use Illuminate\Broadcasting\BroadcastException;
use Larasopp\Larasopp;

class LarasoppTest extends TestCase
{
	public function test_the_access_is_taken_from_laravels_channel_prefix(): void
	{
		$this->assertSame(['private', 'orders.5'], Larasopp::parseChannel('private-orders.5'));
		$this->assertSame(['presence', 'room.1'], Larasopp::parseChannel('presence-room.1'));
		$this->assertSame(['public', 'news'], Larasopp::parseChannel('news'));
		$this->assertSame(['public', 'privately-named'], Larasopp::parseChannel('privately-named'));
	}

	public function test_the_name_and_its_access_are_sent_apart(): void
	{
		$larasopp = new FakeLarasopp(['host' => 'ws://server', 'key' => 'k']);

		$larasopp->trigger('private-orders.5', 'OrderShipped', ['id' => 5], 'socket-1');

		$this->assertSame([[
			'access' => 'private',
			'channel' => 'orders.5',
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

		(new Larasopp(['host' => 'ws://server']))->trigger('news', 'Posted', []);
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

<?php

namespace Larasopp\Tests;

use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Larasopp\LarasoppBroadcaster;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class BroadcasterTest extends TestCase
{
	private FakeLarasopp $larasopp;

	private LarasoppBroadcaster $broadcaster;

	protected function setUp(): void
	{
		parent::setUp();

		$this->larasopp = new FakeLarasopp(['host' => 'ws://server', 'key' => 'k']);
		$this->broadcaster = new LarasoppBroadcaster($this->larasopp);

		$this->broadcaster->channel('orders.{id}', fn ($user, $id) => (int) $id === 5);
		$this->broadcaster->channel('room.{id}', fn ($user, $id) => ['id' => $user->id, 'name' => $user->name]);
		$this->broadcaster->channel('model-room', fn ($user) => new User(['id' => $user->id, 'email' => 'x@y']));
	}

	private function request(string $channel, ?object $user = null): Request
	{
		$request = Request::create('/broadcasting/auth', 'POST', ['channel_name' => $channel, 'channel' => $channel]);
		$request->setUserResolver(fn () => $user ?? new GenericUser(['id' => 1, 'name' => 'Ann']));

		return $request;
	}

	public function test_the_driver_is_registered(): void
	{
		$this->assertInstanceOf(LarasoppBroadcaster::class, Broadcast::driver('larasopp'));
	}

	public function test_private_channel_is_matched_without_its_prefix(): void
	{
		$this->assertSame(['success' => true], $this->broadcaster->auth($this->request('private-orders.5')));
	}

	public function test_private_channel_refused_by_its_rule(): void
	{
		$this->expectException(AccessDeniedHttpException::class);

		$this->broadcaster->auth($this->request('private-orders.6'));
	}

	public function test_public_channels_are_never_authorized(): void
	{
		$this->expectException(AccessDeniedHttpException::class);

		$this->broadcaster->auth($this->request('orders.5'));
	}

	public function test_guests_are_refused(): void
	{
		$request = Request::create('/broadcasting/auth', 'POST', ['channel_name' => 'private-orders.5']);
		$request->setUserResolver(fn () => null);

		$this->expectException(AccessDeniedHttpException::class);

		$this->broadcaster->auth($request);
	}

	public function test_presence_returns_what_the_rule_returns(): void
	{
		$this->assertSame([
			'success' => true,
			'channel_data' => [
				'user_id' => 1,
				'user_info' => ['id' => 1, 'name' => 'Ann'],
			],
		], $this->broadcaster->auth($this->request('presence-room.1')));
	}

	public function test_presence_turns_arrayable_into_an_array(): void
	{
		$result = $this->broadcaster->auth($this->request('presence-model-room'));

		$this->assertSame(['id' => 1, 'email' => 'x@y'], $result['channel_data']['user_info']);
	}

	public function test_broadcast_sends_each_channel_and_passes_the_socket_apart(): void
	{
		$this->broadcaster->broadcast(['private-orders.5', '', 'news'], 'OrderShipped', ['id' => 5, 'socket' => 'socket-1']);

		$this->assertCount(2, $this->larasopp->sent);
		$this->assertSame('private-orders.5', $this->larasopp->sent[0]['channel']);
		$this->assertSame('news', $this->larasopp->sent[1]['channel']);
		$this->assertSame(['id' => 5], $this->larasopp->sent[0]['message']);
		$this->assertSame('socket-1', $this->larasopp->sent[0]['socket']);
	}
}

<?php

namespace Larasopp\Tests;

use Larasopp\LarasoppEvent;

class RoutesTest extends TestCase
{
	private function user(): User
	{
		return new User(['id' => 7, 'name' => 'Bob']);
	}

	public function test_connect_returns_the_user_of_the_token(): void
	{
		$this->actingAs($this->user(), 'api')
			->postJson('/broadcasting/connect')
			->assertOk()
			->assertJson(['id' => 7]);
	}

	public function test_connect_refuses_guests(): void
	{
		$this->postJson('/broadcasting/connect')->assertUnauthorized();
	}

	public function test_trigger_requires_the_key(): void
	{
		$this->actingAs($this->user(), 'api')
			->postJson('/broadcasting/trigger', ['channel' => 'chat', 'event' => 'e'])
			->assertForbidden();

		$this->actingAs($this->user(), 'api')
			->postJson('/broadcasting/trigger', ['channel' => 'chat', 'event' => 'e'], ['Controll-Key' => 'wrong'])
			->assertForbidden();
	}

	public function test_trigger_requires_a_user(): void
	{
		$this->postJson('/broadcasting/trigger', ['channel' => 'chat', 'event' => 'e'], ['Controll-Key' => 'secret-key'])
			->assertUnauthorized();
	}

	public function test_an_empty_key_in_the_config_refuses_everything(): void
	{
		config(['broadcasting.connections.larasopp.key' => '']);

		$this->actingAs($this->user(), 'api')
			->postJson('/broadcasting/trigger', ['channel' => 'chat', 'event' => 'e'], ['Controll-Key' => ''])
			->assertForbidden();
	}

	public function test_trigger_reaches_larasopp_event_listeners_with_the_user(): void
	{
		$received = null;
		$user = null;
		LarasoppEvent::listen('private-chat.1', 'App\Events\MessageRead', function ($event) use (&$received, &$user) {
			$received = $event;
			$user = auth()->user();
		});

		$this->actingAs($this->user(), 'api')
			->postJson('/broadcasting/trigger', [
				'channel' => 'private-chat.1',
				'event' => 'App\Events\MessageRead',
				'message' => ['id' => 3],
			], ['Controll-Key' => 'secret-key'])
			->assertOk();

		$this->assertInstanceOf(LarasoppEvent::class, $received);
		$this->assertSame(['id' => 3], $received->message);
		$this->assertSame(7, $user->id);
	}
}

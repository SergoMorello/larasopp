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
		LarasoppEvent::listen('chat.1', 'App\Events\MessageRead', function ($event) use (&$received, &$user) {
			$received = $event;
			$user = auth()->user();
		}, 'private');

		$this->actingAs($this->user(), 'api')
			->postJson('/broadcasting/trigger', [
				'channel' => 'chat.1',
				'access' => 'private',
				'event' => 'App\Events\MessageRead',
				'message' => ['id' => 3],
			], ['Controll-Key' => 'secret-key'])
			->assertOk();

		$this->assertInstanceOf(LarasoppEvent::class, $received);
		$this->assertSame('private', $received->access);
		$this->assertSame(['id' => 3], $received->message);
		$this->assertSame(7, $user->id);
	}

	public function test_listeners_get_only_their_access_and_wildcards_work(): void
	{
		$public = [];
		$private = [];
		LarasoppEvent::listen('chat.1', '*', function ($event) use (&$public) {
			$public[] = $event->event;
		});
		LarasoppEvent::listen('chat.1', '*', function ($event) use (&$private) {
			$private[] = $event->event;
		}, 'private');

		foreach ([['public', 'One'], ['private', 'Two'], ['secret', 'Three']] as [$access, $event]) {
			$this->actingAs($this->user(), 'api')
				->postJson('/broadcasting/trigger', ['channel' => 'chat.1', 'access' => $access, 'event' => $event, 'message' => 1], ['Controll-Key' => 'secret-key'])
				->assertOk();
		}

		$this->assertSame(['One'], $public);
		$this->assertSame(['Two'], $private);
	}
}

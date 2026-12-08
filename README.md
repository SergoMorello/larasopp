# Larasopp

#### Server
```
https://github.com/SergoMorello/larasopp.server
```
#### JS Client
```
npm i larasopp
```

## Websocket event emitter for laravel

### Install

```shell
composer require larasopp/larasopp
```

#### config/broadcasting.php
```php
...
'connections' => [

	'larasopp' => [
		'driver' => 'larasopp',
		'host' => env('LARASOPP_HOST', 'ws://127.0.0.1:3001'),
		'key' => env('LARASOPP_KEY'),
	],
...
```

`key` must match `"key"` in `larasopp-server.json` and must not be empty. Laravel sends it to the server in the
`X-Larasopp-Key` header, never in the URL; the server sends it back in `Controll-Key` when it calls `/broadcasting/*`.

### Channels

The type of a channel comes from its name, as with Pusher and Reverb:

```php
new Channel('news');                 // public: "news"
new PrivateChannel('orders.5');      // "private-orders.5": subscribers authorized by routes/channels.php
new PresenceChannel('room.1');       // "presence-room.1": authorized, with a members list
```

The client subscribes with the same name: `subscribe('private-orders.5')`. In `routes/channels.php` the
prefix is dropped, so one rule guards both private and presence channels:

```php
Broadcast::channel('orders.{id}', fn ($user, $id) => $user->id === Order::find($id)?->user_id);

// Presence: what you return is what the other members see of the user. Return only what they need,
// not the model: it would hand its email and everything else to everybody in the room.
Broadcast::channel('room.{id}', fn ($user, $id) => $user->canJoinRoom($id)
    ? ['id' => $user->id, 'name' => $user->name]
    : false);
```

Use one type per name: `new Channel('orders.5')` and `new PrivateChannel('orders.5')` are two different channels.
The server checks the access when subscribing and again every few minutes, so a revoked access is applied
without waiting for the user to reconnect.

`toOthers()` works: the event is not sent to the socket the request came from (`X-Socket-ID`).

#### app\Providers\EventServiceProvider.php
```php
use Larasopp\LarasoppEvent;

class EventServiceProvider extends ServiceProvider
{
	...
	
	 /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
 		// Events a client sends with trigger(); the channel name keeps its prefix
		LarasoppEvent::listen('private-chat.1', 'App\\Events\\MessageRead', function (LarasoppEvent $event) {
			// $event->message
			// auth()->user() is the user of the socket
		});

		// OR
		LarasoppEvent::listen('chat', '*', function (LarasoppEvent $event) {
			// $event->event
			// $event->message
		});
	}

```
#### config/auth.php
```php
'guards' => [
	'api' => [
		'driver' => 'sanctum',
		'provider' => 'users',
		'hash' => true,
	],
	...
```

#### .env
```conf
BROADCAST_CONNECTION=larasopp
LARASOPP_HOST=ws://127.0.0.1:3001
LARASOPP_KEY=a-long-random-string
```

### Upgrading from 1.x

All three packages share the version: larasopp/larasopp 2.x works with larasopp-server 2.x and the client `larasopp` 2.x.

- Events are sent to the full channel name (`private-orders.5`), with the key in a header.
- A channel is private because of its name, not because Laravel once broadcast to it as private: the clients
  must subscribe to `private-…` / `presence-…`, and a name used both with `Channel` and `PrivateChannel` must pick one.
- Presence members get what the channel callback returns (`channel_data.user_info`), not the model from
  `/broadcasting/connect`.
- Channel names in `LarasoppEvent::listen()` keep their prefix.
- `/broadcasting/trigger` now requires the user's token (`auth:api`) besides the key.

### Testing

```shell
composer install
composer test
```

PHPUnit with Orchestra Testbench: channel authorization, presence data, the routes and their middleware,
and what is sent to larasopp-server.

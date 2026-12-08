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
		'transport' => env('LARASOPP_TRANSPORT', 'ws'), // ws | http | socket | redis
		'host' => env('LARASOPP_HOST', 'ws://127.0.0.1:3001'),
		'key' => env('LARASOPP_KEY'),
		'timeout' => 5,
		// transport "socket"
		'socket' => env('LARASOPP_SOCKET', 'unix:///run/larasopp/larasopp.sock'),
		// transport "redis"
		'redis' => [
			'connection' => env('LARASOPP_REDIS_CONNECTION', 'default'),
			'channel' => env('LARASOPP_REDIS_CHANNEL', 'larasopp'),
			'mode' => env('LARASOPP_REDIS_MODE', 'pubsub'), // pubsub | stream
			'max_length' => 10000, // stream: entries kept, about
		],
	],
...
```

`key` must match `"key"` in `larasopp-server.json` and must not be empty. Laravel sends it to the server in the
`X-Larasopp-Key` header, never in the URL; the server sends it back in `Controll-Key` when it calls `/broadcasting/*`.

### Transports

How Laravel hands events to larasopp-server. Every transport but `ws` sends all the channels of a broadcast at once.

| `transport` | How | Use it when | Server side (`larasopp-server.json`) |
|---|---|---|---|
| `ws` (default) | a WebSocket to `host`, opened and closed per broadcast | few events; works with every larasopp-server 2.x | nothing |
| `http` | `POST {host}/events` (`ws://` → `http://`, `wss://` → `https://`), the server answers once it took the events | no Redis, Laravel and the server on different machines | nothing: same port as the sockets |
| `socket` | one JSON line to a Unix socket or TCP port, the connection kept open between requests by PHP-FPM | Laravel and the server on the same machine: the fastest | `"socket"` |
| `redis` | `PUBLISH` (or `XADD`) on a connection kept open | Redis already there; several larasopp-server instances behind a load balancer: each one gets every event | `"redis"` |

Every transport throws a `BroadcastException` when the event could not be handed over, except `redis`, which knows
only that Redis took it.

#### http

```conf
LARASOPP_TRANSPORT=http
LARASOPP_HOST=ws://127.0.0.1:3001
```

The key goes in the `X-Larasopp-Key` header. Behind a proxy, `POST /events` must reach larasopp-server as the
WebSocket upgrades do.

#### socket

```conf
LARASOPP_TRANSPORT=socket
LARASOPP_SOCKET=unix:///run/larasopp/larasopp.sock   # or tcp://127.0.0.1:3002
```

PHP keeps the connection (`STREAM_CLIENT_PERSISTENT`), one per PHP-FPM worker, and sends again once on a new one
when larasopp-server was restarted meanwhile. The user PHP-FPM runs as must be able to write to the socket file:
set `"mode"` on the server side. Every line carries the key: a TCP port needs no other protection than the key.

#### redis

```conf
LARASOPP_TRANSPORT=redis
LARASOPP_REDIS_CONNECTION=default
LARASOPP_REDIS_CHANNEL=larasopp
LARASOPP_REDIS_MODE=pubsub   # or stream
```

- `pubsub`: `PUBLISH`. Events published while larasopp-server is disconnected from Redis are lost.
- `stream`: `XADD` to a stream trimmed to about `max_length` entries. When larasopp-server loses its connection to
  Redis it catches up on what was added meanwhile once it is back.

Needs Laravel's Redis (phpredis or `predis/predis`). The connection's prefix (`database.redis.options.prefix`, by
default `<app name>_database_`) is put before the channel or stream name: with the default prefix larasopp-server
must listen to `laravel_database_larasopp`. Messages on Redis carry no key, so keep Redis on a private network.

With every transport `key` is still needed: the server sends it back on `/broadcasting/*`. Only the events Laravel
broadcasts take the transport; larasopp-server still asks Laravel over HTTP who a token belongs to and who may join
a channel.

### Channels

A channel has a name and, apart, an access modifier: `public`, `private` or `presence`. In Laravel you choose it
with the class, as usual; larasopp-server and the clients get the name and the access modifier as two fields:

```php
new Channel('news');                 // "news", public: anyone with a valid token
new PrivateChannel('orders.5');      // "orders.5", private: users allowed by routes/channels.php
new PresenceChannel('room.1');       // "room.1", presence: allowed, with a members list
```

The client subscribes with the name and the access modifier: `subscribe('orders.5', 'private')`.
`routes/channels.php` matches the name, so one rule guards both the private and the presence channel of a name:

```php
Broadcast::channel('orders.{id}', fn ($user, $id) => $user->id === Order::find($id)?->user_id);

// Presence: what you return is what the other members see of the user. Return only what they need,
// not the model: it would hand its email and everything else to everybody in the room.
Broadcast::channel('room.{id}', fn ($user, $id) => $user->canJoinRoom($id)
    ? ['id' => $user->id, 'name' => $user->name]
    : false);
```

The same name with two access modifiers is two channels: `new Channel('orders.5')` never reaches the subscribers of
`subscribe('orders.5', 'private')`, nor the other way round.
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
 		// Events a client sends with trigger(): the channel name, the event, the callback and the access modifier
		// of the channel ("public" when left out)
		LarasoppEvent::listen('chat.1', 'App\\Events\\MessageRead', function (LarasoppEvent $event) {
			// $event->message
			// auth()->user() is the user of the socket
		}, 'private');

		// OR
		LarasoppEvent::listen('chat', '*', function (LarasoppEvent $event) {
			// $event->event
			// $event->access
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

### Upgrading from 2.x

The access modifier of a channel is given apart from its name. All three packages must be updated together:
3.x does not understand the names with a prefix of 2.x.

- Clients subscribe with `subscribe('orders.5', 'private')` instead of `subscribe('private-orders.5')`.
- `LarasoppEvent::listen('private-chat.1', ...)` becomes `LarasoppEvent::listen('chat.1', ..., 'private')`.
- Nothing changes in the code that broadcasts (`new PrivateChannel('orders.5')`) nor in `routes/channels.php`.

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

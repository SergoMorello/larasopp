<?php
namespace Larasopp;

use Illuminate\Support\Facades\Event;

/**
 * An event a client sent to Laravel with trigger(): its channel, the channel's access modifier, its name and message.
 */
class LarasoppEvent {

	public $channel;

	/** "public", "private" or "presence" */
	public $access;

	public $event;

	public $message;

	public function __construct(array $data) {
		$this->channel = $data['channel'];
		$this->access = $data['access'] ?? 'public';
		$this->event = $data['event'];
		$this->message = $data['message'];
	}

	/**
	 * The name the event is dispatched under in Laravel's dispatcher.
	 */
	public static function eventName(string $access, string $channel, string $event): string
	{
		return 'larasopp:' . $access . ':' . $channel . ':' . $event;
	}

	/**
	 * Listens to the events clients send on a channel. The same name with another access modifier is another channel;
	 * $event may be "*".
	 */
	public static function listen(string $channel, string $event, \Closure $callback, string $access = 'public') {
		Event::listen(self::eventName($access, $channel, $event), function (...$args) use (&$callback) {
			$data = count($args) > 1 ? (end($args)[0] ?? null) : ($args[0] ?? null);
			$callback($data);
		});
	}

}

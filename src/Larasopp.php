<?php

namespace Larasopp;

use Illuminate\Broadcasting\BroadcastException;
use Larasopp\Transports\Transport;
use Larasopp\Transports\WebSocketTransport;

class Larasopp {
	private Transport $transport;
	public string $channel;
	public string $event;
	public $message;

	/**
	 * @param  \Larasopp\Transports\Transport|null  $transport  the WebSocket to "host" when null
	 */
	public function __construct(array $data, ?Transport $transport = null) {
		$this->transport = $transport ?? new WebSocketTransport((string) ($data['host'] ?? ''), (string) ($data['key'] ?? ''));

		$this->channel = $data['channel'] ?? '';
		$this->event = $data['event'] ?? '';
		$this->message = $data['message'] ?? '';
	}

	public const ACCESS = ['public', 'private', 'presence'];

	/**
	 * Splits a channel as Laravel names it into its access modifier and its name: "private-orders.5" (PrivateChannel)
	 * is ['private', 'orders.5'], "presence-room.1" ['presence', 'room.1'], anything else is public.
	 * larasopp-server and the clients get them apart: the prefix stays in Laravel.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function parseChannel(string $channel): array
	{
		foreach (['private', 'presence'] as $access) {
			if (strpos($channel, $access . '-') === 0) {
				return [$access, substr($channel, strlen($access) + 1)];
			}
		}

		return ['public', $channel];
	}

	/**
	 * Sends the event to larasopp-server.
	 *
	 * @param  string|null  $socket  socket id to leave out, set by toOthers()
	 *
	 * @throws \Illuminate\Broadcasting\BroadcastException
	 */
	public function trigger(string $channel, string $event, $payload, ?string $socket = null) {
		$this->triggerMany([$channel], $event, $payload, $socket);
	}

	/**
	 * Sends the event to every channel at once: in one request or message, except over WebSocket.
	 *
	 * @param  string[]  $channels
	 * @param  string|null  $socket  socket id to leave out, set by toOthers()
	 *
	 * @throws \Illuminate\Broadcasting\BroadcastException
	 */
	public function triggerMany(array $channels, string $event, $payload, ?string $socket = null): void
	{
		$events = [];
		foreach ($channels as $channel) {
			[$access, $name] = self::parseChannel($channel);
			$message = [
				'access' => $access,
				'channel' => $name,
				'event' => $event,
				'message' => $payload,
			];
			if ($socket) {
				$message['socket'] = $socket;
			}
			$events[] = $message;
		}
		if (! $events) {
			return;
		}

		try {
			$this->send($events);
		} catch (\Throwable $e) {
			throw new BroadcastException('Larasopp: ' . $e->getMessage(), 0, $e);
		}
	}

	/**
	 * @param  array<int, array>  $events
	 */
	protected function send(array $events): void
	{
		$this->transport->send($events);
	}
}

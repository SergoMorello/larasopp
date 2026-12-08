<?php

namespace Larasopp;

use Illuminate\Broadcasting\BroadcastException;
use WebSocket\Client;

class Larasopp {
	private string $host;
	private string $key;
	public string $channel;
	public string $event;
	public $message;

	public function __construct(array $data) {
		$this->host = rtrim((string) ($data['host'] ?? ''), '/');
		$this->key = (string) ($data['key'] ?? '');

		$this->channel = $data['channel'] ?? '';
		$this->event = $data['event'] ?? '';
		$this->message = $data['message'] ?? '';
	}

	/**
	 * The channel type comes from its name, as Laravel names them: "private-…", "presence-…", anything else is public.
	 */
	public static function channelType(string $channel): string
	{
		foreach (['private', 'presence'] as $type) {
			if (strpos($channel, $type . '-') === 0) {
				return $type;
			}
		}

		return 'public';
	}

	/**
	 * Sends the event to larasopp-server over a control connection.
	 *
	 * @param  string|null  $socket  socket id to leave out, set by toOthers()
	 *
	 * @throws \Illuminate\Broadcasting\BroadcastException
	 */
	public function trigger(string $channel, string $event, $payload, ?string $socket = null) {
		if ($this->host === '' || $this->key === '') {
			throw new BroadcastException('Larasopp: "host" and "key" must be set in config/broadcasting.php');
		}

		$message = [
			'type' => self::channelType($channel),
			'channel' => $channel,
			'event' => $event,
			'message' => $payload,
		];
		if ($socket) {
			$message['socket'] = $socket;
		}

		try {
			$this->send(json_encode($message, JSON_THROW_ON_ERROR));
		} catch (\Throwable $e) {
			throw new BroadcastException('Larasopp: ' . $e->getMessage(), 0, $e);
		}
	}

	/**
	 * Opens a control connection, sends the message and closes it.
	 * The key goes in a header: URLs end up in proxy logs.
	 */
	protected function send(string $message): void
	{
		$client = new Client($this->host, [
			'timeout' => 5,
			'headers' => ['X-Larasopp-Key' => $this->key],
		]);
		try {
			$client->send($message);
		} finally {
			$client->close();
		}
	}
}

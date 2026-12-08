<?php

namespace Larasopp\Transports;

use InvalidArgumentException;
use WebSocket\Client;

/**
 * Opens a control connection for every broadcast, sends one message per event and closes it.
 * Works with every larasopp-server 2.x, and needs nothing else, but pays a handshake per broadcast.
 */
class WebSocketTransport implements Transport
{
	private string $host;

	private string $key;

	private int $timeout;

	public function __construct(string $host, string $key, int $timeout = 5)
	{
		$this->host = rtrim($host, '/');
		$this->key = $key;
		$this->timeout = $timeout;
	}

	public function send(array $events): void
	{
		if ($this->host === '' || $this->key === '') {
			throw new InvalidArgumentException('"host" and "key" must be set in config/broadcasting.php');
		}

		// The key goes in a header: URLs end up in proxy logs.
		$client = new Client($this->host, [
			'timeout' => $this->timeout,
			'headers' => ['X-Larasopp-Key' => $this->key],
		]);
		try {
			foreach ($events as $event) {
				$client->send(json_encode($event, JSON_THROW_ON_ERROR));
			}
		} finally {
			$client->close();
		}
	}
}

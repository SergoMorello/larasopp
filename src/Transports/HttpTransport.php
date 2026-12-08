<?php

namespace Larasopp\Transports;

use Illuminate\Http\Client\Factory as HttpFactory;
use InvalidArgumentException;

/**
 * POSTs the events of a broadcast to larasopp-server's /events in one request, on the same host and port as the sockets:
 * "ws://…" becomes "http://…", "wss://…" "https://…". The server answers once it took them.
 */
class HttpTransport implements Transport
{
	public const PATH = '/events';

	private HttpFactory $http;

	private string $url;

	private string $key;

	private int $timeout;

	public function __construct(HttpFactory $http, string $host, string $key, int $timeout = 5)
	{
		$this->http = $http;
		$this->url = $host === '' ? '' : preg_replace('~^ws(s?)://~i', 'http$1://', rtrim($host, '/')) . self::PATH;
		$this->key = $key;
		$this->timeout = $timeout;
	}

	public function send(array $events): void
	{
		if ($this->url === '' || $this->key === '') {
			throw new InvalidArgumentException('"host" and "key" must be set in config/broadcasting.php');
		}

		$this->http
			->withHeaders(['X-Larasopp-Key' => $this->key])
			->acceptJson()
			->timeout($this->timeout)
			->post($this->url, ['events' => $events])
			->throw();
	}
}

<?php

namespace Larasopp\Transports;

use InvalidArgumentException;
use RuntimeException;

/**
 * Writes the events of a broadcast as one JSON line to larasopp-server's Unix socket or TCP port and waits for its answer.
 * The connection is persistent: PHP-FPM keeps it open between requests, so a broadcast costs one write and one read.
 */
class SocketTransport implements Transport
{
	private string $address;

	private string $key;

	private float $timeout;

	/**
	 * @param  string  $address  "unix:///run/larasopp/larasopp.sock" or "tcp://127.0.0.1:3002"
	 */
	public function __construct(string $address, string $key, float $timeout = 5)
	{
		$this->address = $address;
		$this->key = $key;
		$this->timeout = $timeout;
	}

	public function send(array $events): void
	{
		if ($this->address === '' || $this->key === '') {
			throw new InvalidArgumentException('"socket" and "key" must be set in config/broadcasting.php');
		}

		$line = json_encode(['key' => $this->key, 'events' => $events], JSON_THROW_ON_ERROR) . "\n";

		try {
			$this->exchange($line);
		} catch (ClosedConnectionException $e) {
			// The persistent connection was closed meanwhile (larasopp-server restarted): once more on a new one.
			$this->exchange($line);
		}
	}

	/**
	 * @throws \Larasopp\Transports\ClosedConnectionException  when the connection is closed before an answer
	 */
	private function exchange(string $line): void
	{
		$stream = @stream_socket_client(
			$this->address,
			$errno,
			$error,
			$this->timeout,
			STREAM_CLIENT_CONNECT | STREAM_CLIENT_PERSISTENT
		);
		if ($stream === false) {
			throw new RuntimeException("cannot connect to {$this->address}: {$error}");
		}
		stream_set_timeout($stream, (int) $this->timeout, (int) (fmod($this->timeout, 1) * 1e6));

		for ($written = 0; $written < strlen($line); $written += $count) {
			$count = @fwrite($stream, substr($line, $written));
			if ($count === false || $count === 0) {
				fclose($stream);
				throw new ClosedConnectionException("cannot write to {$this->address}");
			}
		}

		$answer = fgets($stream);
		if ($answer === false) {
			$timedOut = stream_get_meta_data($stream)['timed_out'];
			// A late answer must not be read as the answer to the next broadcast.
			fclose($stream);
			if ($timedOut) {
				throw new RuntimeException("no answer from {$this->address} within {$this->timeout}s");
			}
			throw new ClosedConnectionException("{$this->address} closed the connection");
		}

		$result = json_decode($answer, true);
		if (! is_array($result) || ($result['ok'] ?? false) !== true) {
			throw new RuntimeException('larasopp-server refused the events: ' . ($result['error'] ?? trim($answer)));
		}
	}
}

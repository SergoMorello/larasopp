<?php

namespace Larasopp\Tests;

use Larasopp\Transports\SocketTransport;
use PHPUnit\Framework\TestCase;

class SocketTransportTest extends TestCase
{
	private string $socket;

	private string $log;

	/** @var resource|null */
	private $process;

	private static int $count = 0;

	protected function setUp(): void
	{
		// A new path per test: persistent connections are kept by address for the whole PHP process.
		$this->socket = sys_get_temp_dir() . '/larasopp-' . getmypid() . '-' . (++self::$count) . '.sock';
		$this->log = tempnam(sys_get_temp_dir(), 'larasopp');
	}

	protected function tearDown(): void
	{
		if ($this->process) {
			proc_terminate($this->process);
			proc_close($this->process);
		}
		@unlink($this->socket);
		@unlink($this->log);
	}

	private function startServer(string $mode): void
	{
		$this->process = proc_open(
			[PHP_BINARY, __DIR__ . '/fixtures/socket-server.php', 'unix://' . $this->socket, $this->log, $mode],
			[],
			$pipes
		);
		for ($i = 0; $i < 100 && ! file_exists($this->socket); $i++) {
			usleep(20000);
		}
	}

	private function transport(float $timeout = 2): SocketTransport
	{
		return new SocketTransport('unix://' . $this->socket, 'k', $timeout);
	}

	/** @return array<int, array> */
	private function lines(): array
	{
		return array_map(fn ($line) => json_decode($line, true), file($this->log, FILE_IGNORE_NEW_LINES));
	}

	public function test_sends_one_line_with_the_key_and_every_event(): void
	{
		$this->startServer('ok');
		$events = [['channel' => 'a', 'event' => 'E', 'message' => 1], ['channel' => 'b', 'event' => 'E', 'message' => 1]];

		$this->transport()->send($events);
		$this->transport()->send($events);

		$this->assertSame([['key' => 'k', 'events' => $events], ['key' => 'k', 'events' => $events]], $this->lines());
	}

	public function test_sends_again_on_a_new_connection_when_the_kept_one_was_closed(): void
	{
		$this->startServer('close');

		$this->transport()->send([['channel' => 'a', 'event' => 'One', 'message' => 1]]);
		usleep(50000);
		$this->transport()->send([['channel' => 'a', 'event' => 'Two', 'message' => 1]]);

		$this->assertSame(['One', 'Two'], array_map(fn ($line) => $line['events'][0]['event'], $this->lines()));
	}

	public function test_a_refusal_is_an_error(): void
	{
		$this->startServer('refuse');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('wrong key');

		$this->transport()->send([['channel' => 'a', 'event' => 'E', 'message' => 1]]);
	}

	public function test_no_answer_is_an_error_and_is_not_sent_twice(): void
	{
		$this->startServer('silent');

		try {
			$this->transport(0.3)->send([['channel' => 'a', 'event' => 'E', 'message' => 1]]);
			$this->fail('no exception');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('no answer', $e->getMessage());
		}
		$this->assertCount(1, $this->lines());
	}

	public function test_no_server_is_an_error(): void
	{
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('cannot connect');

		$this->transport()->send([['channel' => 'a', 'event' => 'E', 'message' => 1]]);
	}
}

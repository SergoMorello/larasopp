<?php

namespace Larasopp\Transports;

use Illuminate\Contracts\Redis\Factory as RedisFactory;
use InvalidArgumentException;

/**
 * Hands the events of a broadcast to larasopp-server through Redis, in one message, on a connection that stays open.
 * The connection's "options.prefix" is put before the channel or stream name: larasopp-server must use the prefixed name.
 *
 * - pubsub: PUBLISH; what is published while larasopp-server is disconnected from Redis is lost.
 * - stream: XADD, trimmed to about $maxLength entries; larasopp-server catches up after losing its connection to Redis.
 */
class RedisTransport implements Transport
{
	public const MODE_PUBSUB = 'pubsub';
	public const MODE_STREAM = 'stream';

	/** EVAL, not the client's xadd(): phpredis and predis take different arguments, both prefix the KEYS of a script. */
	private const XADD = "return redis.call('XADD', KEYS[1], 'MAXLEN', '~', ARGV[1], '*', 'data', ARGV[2])";

	private RedisFactory $redis;

	private ?string $connection;

	private string $channel;

	private string $mode;

	private int $maxLength;

	public function __construct(RedisFactory $redis, ?string $connection, string $channel = 'larasopp', string $mode = self::MODE_PUBSUB, int $maxLength = 10000)
	{
		if (! in_array($mode, [self::MODE_PUBSUB, self::MODE_STREAM], true)) {
			throw new InvalidArgumentException("Larasopp: redis \"mode\" must be \"pubsub\" or \"stream\", got \"{$mode}\"");
		}

		$this->redis = $redis;
		$this->connection = $connection;
		$this->channel = $channel;
		$this->mode = $mode;
		$this->maxLength = $maxLength;
	}

	public function send(array $events): void
	{
		$message = json_encode(['events' => $events], JSON_THROW_ON_ERROR);
		$connection = $this->redis->connection($this->connection);

		if ($this->mode === self::MODE_STREAM) {
			$connection->eval(self::XADD, 1, $this->channel, $this->maxLength, $message);
		} else {
			$connection->publish($this->channel, $message);
		}
	}
}

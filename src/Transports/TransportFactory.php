<?php

namespace Larasopp\Transports;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Builds the transport the "transport" option of the larasopp connection names.
 */
class TransportFactory
{
	public const WS = 'ws';
	public const HTTP = 'http';
	public const SOCKET = 'socket';
	public const REDIS = 'redis';

	public static function make(array $config, Container $app): Transport
	{
		$transport = (string) ($config['transport'] ?? self::WS);
		$host = (string) ($config['host'] ?? '');
		$key = (string) ($config['key'] ?? '');
		$timeout = (int) ($config['timeout'] ?? 5);

		switch ($transport) {
			case self::WS:
				return new WebSocketTransport($host, $key, $timeout);

			case self::HTTP:
				return new HttpTransport($app->make(\Illuminate\Http\Client\Factory::class), $host, $key, $timeout);

			case self::SOCKET:
				return new SocketTransport((string) ($config['socket'] ?? ''), $key, $timeout);

			case self::REDIS:
				if (! $app->bound('redis')) {
					throw new InvalidArgumentException('Larasopp: the "redis" transport needs Laravel\'s Redis (phpredis or predis/predis)');
				}

				return new RedisTransport(
					$app->make('redis'),
					$config['redis']['connection'] ?? null,
					(string) ($config['redis']['channel'] ?? 'larasopp'),
					(string) ($config['redis']['mode'] ?? RedisTransport::MODE_PUBSUB),
					(int) ($config['redis']['max_length'] ?? 10000)
				);
		}

		throw new InvalidArgumentException("Larasopp: \"transport\" must be ws, http, socket or redis, got \"{$transport}\"");
	}
}

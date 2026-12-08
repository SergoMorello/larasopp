<?php

namespace Larasopp\Tests;

use Illuminate\Contracts\Redis\Factory;

/** Laravel's Redis manager, recording the commands instead of connecting. */
class FakeRedis implements Factory
{
	/** @var array<int, array{connection: ?string, command: string, arguments: array}> */
	public array $commands = [];

	public ?\Throwable $failWith = null;

	private ?string $connection = null;

	public function connection($name = null)
	{
		$this->connection = $name;

		return $this;
	}

	public function __call(string $command, array $arguments)
	{
		if ($this->failWith) {
			throw $this->failWith;
		}
		$this->commands[] = ['connection' => $this->connection, 'command' => $command, 'arguments' => $arguments];

		return 1;
	}
}

<?php

namespace Larasopp\Tests;

use Larasopp\Larasopp;

/** Records what would go to larasopp-server instead of opening a socket. */
class FakeLarasopp extends Larasopp
{
	/** @var array<int, array> */
	public array $sent = [];

	public ?\Throwable $failWith = null;

	protected function send(string $message): void
	{
		if ($this->failWith) {
			throw $this->failWith;
		}
		$this->sent[] = json_decode($message, true);
	}
}

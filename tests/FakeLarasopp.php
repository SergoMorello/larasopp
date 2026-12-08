<?php

namespace Larasopp\Tests;

use Larasopp\Larasopp;

/** Records what would go to larasopp-server instead of sending it. */
class FakeLarasopp extends Larasopp
{
	/** @var array<int, array> */
	public array $sent = [];

	public ?\Throwable $failWith = null;

	protected function send(array $events): void
	{
		if ($this->failWith) {
			throw $this->failWith;
		}
		array_push($this->sent, ...$events);
	}
}

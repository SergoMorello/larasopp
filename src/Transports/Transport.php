<?php

namespace Larasopp\Transports;

/**
 * How Laravel hands events to larasopp-server.
 */
interface Transport
{
	/**
	 * Sends the events of one broadcast, one per channel. Throws on any failure: Larasopp turns it into a BroadcastException.
	 *
	 * @param  array<int, array{type: string, channel: string, event: string, message: mixed, socket?: string}>  $events
	 */
	public function send(array $events): void;
}

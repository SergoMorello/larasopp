<?php

namespace Larasopp\Transports;

use RuntimeException;

/** The socket was closed before the events were taken: they can be sent again on a new connection. */
class ClosedConnectionException extends RuntimeException
{
}

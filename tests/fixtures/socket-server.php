<?php

/**
 * Stands in for larasopp-server's socket: records each line in $log and answers it.
 * Modes: ok, close (answers then closes the connection, as a restarted server), refuse (answers ok:false), silent (no answer).
 */
[, $address, $log, $mode] = $argv;

$server = stream_socket_server($address, $errno, $error);
if (! $server) {
	fwrite(STDERR, $error);
	exit(1);
}

while ($connection = @stream_socket_accept($server, 30)) {
	while (($line = fgets($connection)) !== false) {
		file_put_contents($log, $line, FILE_APPEND);
		if ($mode === 'silent') {
			continue;
		}
		fwrite($connection, $mode === 'refuse' ? "{\"ok\":false,\"error\":\"wrong key\"}\n" : "{\"ok\":true}\n");
		if ($mode === 'close') {
			break;
		}
	}
	fclose($connection);
}

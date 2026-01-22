<?php

namespace Larasopp;

use WebSocket\Client;

class Larasopp {
	private static string $driver,
		$host,
		$key;
	public string $channel,
		$event;
	public $message;

	public function __construct(array $data) {
		(isset($data['driver']) && empty(self::$driver)) ? self::$driver = $data['driver'] : null;
		(isset($data['host']) && empty(self::$host)) ? self::$host = $data['host'] : null;
		(isset($data['key']) && empty(self::$key)) ? self::$key = $data['key'] : '';
		
		$this->channel = $data['channel'] ?? '';
		$this->event = $data['event'] ?? '';
		$this->message = $data['message'] ?? '';
	}

	private function parseChannel(string $channel): array
	{
		$knownTypes = ['private', 'public', 'presence'];

		$type = 'public';
		$name = $channel;

		$parts = explode('-', $channel, 2);

		// Тип меняем ТОЛЬКО если есть явный префикс
		if (count($parts) === 2 && in_array($parts[0], $knownTypes, true)) {
			$type = $parts[0];
			$name = $parts[1];
		}

		return [$type, $name];
	}

	public function trigger(string $channel, string $event, $payload) {
		$client = new Client(self::$host . '/key=' . self::$key);
		list($type, $channel) = $this->parseChannel($channel);

		$client->send(json_encode([
			'type' => $type,
			'channel' => $channel,
			'event' => $event,
			'message' => $payload
		]));
		$client->close();
	}
}
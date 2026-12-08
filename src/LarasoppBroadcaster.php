<?php

namespace Larasopp;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class LarasoppBroadcaster extends Broadcaster
{
	/**
	 * Instance Larasopp
	 *
	 * @var Larasopp
	 */
	protected $larasopp;

    public function __construct(Larasopp $larasopp)
    {
		$this->larasopp = $larasopp;
    }

	/**
	 * The channel larasopp-server asks about: its name and, apart, its access modifier.
	 *
	 * @return array{0: string, 1: string}  [access, name]
	 */
	protected function requestedChannel($request): array
	{
		return [(string) $request->input('access', 'public'), (string) $request->input('channel', '')];
	}

    /**
     * Authenticate the incoming request for a given channel.
     *
     * Only private and presence channels are guarded. The name is matched against routes/channels.php as is:
     * Broadcast::channel('chat.{id}') guards the private and the presence channel "chat.1".
     *
     * @param  \Illuminate\Http\Request  $request
     * @return mixed
     *
     * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
     */
    public function auth($request)
    {
		[$access, $name] = $this->requestedChannel($request);

		if ($name === '' || ! in_array($access, ['private', 'presence'], true)) {
			throw new AccessDeniedHttpException;
		}

		if (! $this->retrieveUser($request, $name)) {
            throw new AccessDeniedHttpException;
        }

        return parent::verifyUserCanAccessChannel($request, $name);
    }

    /**
     * Return the valid authentication response.
     *
     * For a presence channel the callback's return value is what the other members see of the user:
     * return only the fields they need, not the whole model.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  mixed  $result
     * @return mixed
     */
    public function validAuthenticationResponse($request, $result)
    {
		[$access, $name] = $this->requestedChannel($request);

		if ($access !== 'presence') {
			return ['success' => (bool) $result];
		}

		$user = $this->retrieveUser($request, $name);

		if ($result instanceof Arrayable) {
			$info = $result->toArray();
		} elseif (is_array($result)) {
			$info = $result;
		} else {
			$info = [];
		}

		return [
			'success' => true,
			'channel_data' => [
				'user_id' => $user->getAuthIdentifier(),
				'user_info' => $info,
			],
		];
    }

    /**
     * Broadcast the given event.
     *
     * @param  array  $channels
     * @param  string  $event
     * @param  array  $payload
     * @return void
     *
     * @throws \Illuminate\Broadcasting\BroadcastException
     */
    public function broadcast(array $channels, $event, array $payload = [])
    {
		$socket = Arr::pull($payload, 'socket');

		$names = array_values(array_filter(array_map('strval', $channels), fn ($name) => $name !== ''));

		$this->larasopp->triggerMany($names, $event, $payload, $socket);
    }
}

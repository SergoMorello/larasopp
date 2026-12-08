<?php

namespace Larasopp;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\Broadcasters\UsePusherChannelConventions;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class LarasoppBroadcaster extends Broadcaster
{
	use UsePusherChannelConventions;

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
	 * The channel name larasopp-server asks about, with its "private-" or "presence-" prefix.
	 */
	protected function requestedChannel($request): string
	{
		return (string) ($request->channel_name ?? $request->channel ?? '');
	}

    /**
     * Authenticate the incoming request for a given channel.
     *
     * Only "private-…" and "presence-…" channels are guarded. The prefix is dropped before matching
     * routes/channels.php, as with Pusher and Reverb: Broadcast::channel('chat.{id}') guards
     * "private-chat.1" and "presence-chat.1".
     *
     * @param  \Illuminate\Http\Request  $request
     * @return mixed
     *
     * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
     */
    public function auth($request)
    {
		$channelName = $this->requestedChannel($request);

		if ($channelName === '' || ! $this->isGuardedChannel($channelName)) {
			throw new AccessDeniedHttpException;
		}

		$normalized = $this->normalizeChannelName($channelName);

		if (! $this->retrieveUser($request, $normalized)) {
            throw new AccessDeniedHttpException;
        }

        return parent::verifyUserCanAccessChannel($request, $normalized);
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
		$channelName = $this->requestedChannel($request);

		if (! Str::startsWith($channelName, 'presence-')) {
			return ['success' => (bool) $result];
		}

		$user = $this->retrieveUser($request, $this->normalizeChannelName($channelName));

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

		foreach ($channels as $channel) {
			$channel = (string) $channel;
			if ($channel === '') continue;
			$this->larasopp->trigger($channel, $event, $payload, $socket);
		}
    }
}

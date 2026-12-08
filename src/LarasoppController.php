<?php

namespace Larasopp;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event as LaravelEvent;

class LarasoppController extends Controller {

	public function trigger(Request $request) {
		if (!$request->has('channel', 'event')) return;

		$access = (string) $request->input('access', 'public');
		if (! in_array($access, Larasopp::ACCESS, true)) return;

		$data = new LarasoppEvent([
			'message' => $request->message,
			'channel' => (string) $request->channel,
			'access' => $access,
			'event' => (string) $request->event,
		]);

		LaravelEvent::dispatch(LarasoppEvent::eventName($access, $data->channel, $data->event), $data);
	}

	public function connect(Request $request) {
		return Auth::user();
	}
}
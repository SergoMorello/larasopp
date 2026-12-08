<?php

namespace Larasopp;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Larasopp\Transports\TransportFactory;


class LarasoppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
		Broadcast::routes([
			"middleware" => ['auth:api']
		]);

        Broadcast::extend('larasopp', function (Application $app, array $config) {
			return new LarasoppBroadcaster(new Larasopp($config, TransportFactory::make($config, $app)));
		});
		
		if (! $this->app->routesAreCached()) {
			Route::prefix('broadcasting')->group(function () {
				Route::post('connect', [LarasoppController::class, 'connect'])
					->middleware('auth:api');

				// The key first: a request without it must not reach the user lookup.
				Route::post('trigger', [LarasoppController::class, 'trigger'])
					->middleware([LarasoppMiddleware::class, 'auth:api']);
			});
		}

		$channels = base_path('routes/channels.php');
		if (file_exists($channels)) {
			require_once $channels;
		}
    }
}

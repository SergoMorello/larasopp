<?php

namespace Larasopp\Tests;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** An Eloquent user that is never saved: the tests log it in with actingAs(). */
class User extends Authenticatable
{
	protected $guarded = [];
}

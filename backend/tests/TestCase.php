<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

abstract class TestCase extends BaseTestCase
{
    /**
     * Issue a token without signing the user in, so requests
     * only authenticate through the Authorization header.
     */
    protected function tokenFor(User $user): string
    {
        return JWTAuth::fromUser($user);
    }

    /**
     * Clear auth state kept between requests in the same test.
     */
    protected function forgetAuth(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $this->flushHeaders();
    }
}

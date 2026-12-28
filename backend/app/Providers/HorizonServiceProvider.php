<?php

namespace App\Providers;

use App\Http\Middleware\HorizonOperatorAccess;
use Illuminate\Http\Request;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Replaces Horizon's own rule, which lets everyone in locally. Without the
     * middleware nobody gets in.
     */
    protected function authorization(): void
    {
        Horizon::auth(
            fn (Request $request) => $request->attributes->get(
                HorizonOperatorAccess::VERIFIED
            ) === true
        );
    }
}

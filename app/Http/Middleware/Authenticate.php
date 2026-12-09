<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     */
    protected function redirectTo(Request $request): ?string
    {
        if ($request->is('api', 'api/*')) {
            // API requests must receive a JSON 401 and must never become a browser's intended URL.
            $request->headers->set('Accept', 'application/json');
            return null;
        }

        return $request->expectsJson() ? null : route('login');
    }
}

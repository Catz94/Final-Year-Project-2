<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminSessionMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get('user_type') !== 'admin') {
            return redirect()->route('staff-login')->with('error', 'Please sign in with an administrator account.');
        }

        return $next($request);
    }
}

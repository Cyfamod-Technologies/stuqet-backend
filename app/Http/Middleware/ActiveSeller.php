<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class ActiveSeller
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->user_type === 'seller' && !$request->user()->banned, 403, 'An active seller account is required.');
        return $next($request);
    }
}

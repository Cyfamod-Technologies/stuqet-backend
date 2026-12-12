<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class BindApiCustomer
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user && $user->user_type === 'customer' && !$user->banned, 403, 'An active customer account is required.');
        $request->merge(['user_id' => $user->id, 'temp_user_id' => null]);
        return $next($request);
    }
}

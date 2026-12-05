<?php
namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ApiAuthMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->header('Authorization');

        if (!$token) {
            return $this->unauthorized();
        }

        $user = User::where('token', $token)->first();

        if (!$user || !$user->token_expires_at || $user->token_expires_at->isPast()) {
            return $this->unauthorized();
        }

        Auth::login($user);

        return $next($request);
    }

    private function unauthorized(): Response
    {
        return response()->json([
            "errors" => [
                "message" => [
                    "unauthorized"
                ]
            ]
        ])->setStatusCode(401);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                "errors" => [
                    "message" => [
                        "unauthorized"
                    ]
                ]
            ])->setStatusCode(401);
        }

        if (!in_array($user->role, $roles, true)) {
            return response()->json([
                "errors" => [
                    "message" => [
                        "forbidden"
                    ]
                ]
            ])->setStatusCode(403);
        }

        return $next($request);
    }
}

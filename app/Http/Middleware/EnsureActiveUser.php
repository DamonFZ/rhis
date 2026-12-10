<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->hasResigned()) {
            $request->user()->currentAccessToken()?->delete();

            return ApiResponse::error(403, '该员工已离职，Pad 访问权限已停用');
        }

        return $next($request);
    }
}

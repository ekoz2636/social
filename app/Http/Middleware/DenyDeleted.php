<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * A user with a deleted profile can only restore it or log out.
 */
class DenyDeleted
{
    public function handle(Request $request, Closure $next): mixed
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->trashed()) {
            return response()->json(['message' => 'The account is deleted.', 'code' => 'account_deleted'], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}

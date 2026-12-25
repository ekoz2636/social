<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RedirectIfDeleted
{
    private string $redirectTo = '/profile/view';

    /** @var string[] */
    private array $excludeRedirectUri = [
        '/profile/restore',
    ];

    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->trashed()
            && $request->getRequestUri() !== $this->redirectTo
            && !\in_array($request->getRequestUri(), $this->excludeRedirectUri)
        ) {
            return redirect($this->redirectTo);
        }

        return $next($request);
    }
}

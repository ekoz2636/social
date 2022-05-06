<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

/**
 * Class RedirectIfDeleted
 * @package App\Http\Middleware
 * @property string $redirectTo
 * @property array $excludeRedirectUri
 */
class RedirectIfDeleted
{

    private $redirectTo = '/profile/view';

    private $excludeRedirectUri = [
        '/profile/restore'
    ];


    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param  Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->trashed() &&
            $request->getRequestUri() !== $this->redirectTo &&
            !in_array($request->getRequestUri(), $this->excludeRedirectUri)
        ) {
            return redirect($this->redirectTo);
        }

        return $next($request);
    }
}

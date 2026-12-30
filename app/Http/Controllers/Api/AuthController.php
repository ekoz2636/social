<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Dto\User\RegisterDto;
use App\Http\Requests\User\LoginRequest;
use App\Http\Requests\User\RegisterRequest;
use App\Http\Resources\User as UserResource;
use App\Services\User\RegisterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Auth::attempt() and Auth::login() regenerate the session id and the CSRF token themselves.
 */
class AuthController extends BaseApiController
{
    public function login(LoginRequest $request): JsonResource
    {
        if (!Auth::attempt($request->getCredentials())) {
            throw ValidationException::withMessages(['email' => 'Incorrect login or password.']);
        }

        return new UserResource($this->currentUser());
    }

    public function register(RegisterRequest $request, RegisterService $registerService): JsonResponse
    {
        $user = $registerService->register(RegisterDto::createFromRequest($request));
        Auth::login($user);

        return new UserResource($user)->response()->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function logout(Request $request): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(): JsonResource
    {
        return new UserResource($this->currentUser());
    }
}

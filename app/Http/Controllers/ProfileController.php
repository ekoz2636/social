<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\User\Deleted;
use App\Helpers\User\Visibility;
use App\Http\Resources\User as UserResource;
use App\Models\User;
use App\Repositories\User\UserRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;

class ProfileController extends Controller
{
    public function index(Request $request)
    {
        $id = $request->get('id');
        /** @var User $user */
        if ($id !== null) {
            $user =  User::withTrashed()->findOrFail((int) $id);
        } else {
            $user = Auth::user();
        }

        if ($user->trashed()) {
            $content = Deleted::getDeletedProfilePage($user, $user->isCurrent());

            return response($content);
        }

        return view('profile.index', [
            'isCurrentUser' => $user->isCurrent(),
            'user' => (new UserResource((new Visibility($user))->getUser())),
            'currentUser' => (new UserResource(Auth::user())),
        ]);
    }

    /**
     * @return Factory|View
     */
    public function edit()
    {
        $userResource = new UserResource(Auth::user());

        return view('profile.edit', [
            'user' => $userResource,
            'currentUser' => $userResource,
        ]);
    }

    /**
     * @return Factory|View
     */
    public function settings()
    {
        $userResource = new UserResource($user = Auth::user());

        return view('profile.settings', [
            'user' => $userResource,
            'currentUser' => $userResource,
        ]);
    }

    /**
     * @return RedirectResponse|Redirector
     */
    public function delete(UserRepositoryInterface $userRepository)
    {
        /** @var User $user */
        $user = Auth::user();
        $userRepository->delete($user);

        return redirect('profile/view');
    }

    public function restore(UserRepositoryInterface $userRepository): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $userRepository->restore($user);

        return back()->withInput(['The profile has been restored.']);
    }
}

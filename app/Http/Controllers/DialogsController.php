<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\User\Visibility;
use App\Http\Resources\Partner;
use App\Http\Resources\User as UserResource;
use App\Models\Dialog;
use App\Models\User;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class DialogsController extends Controller
{
    /**
     * @return Factory|View
     */
    public function index()
    {
        $userResource = new UserResource(Auth::user());

        return view('dialog.list', [
            'user' => $userResource,
            'currentUser' => $userResource,
        ]);
    }

    /**
     * @return Factory|View
     */
    public function view(Request $request)
    {
        $id = $request->integer('id');

        /** @var User $user */
        $user = Auth::user();

        /** @var Dialog $dialog */
        $dialog = Dialog::query()->findOrFail($id, ['id', 'owner_id', 'partner_id', 'deleted_at', 'partner_dialog_id']);

        if ($dialog->owner_id !== $user->id) {
            throw new AccessDeniedHttpException('Malicious request');
        }

        /** @var User $partner */
        $partner = User::withTrashed()->findOrFail($dialog->partner_id, [
            'id',
            'first_name',
            'last_name',
            'avatar',
            'visibility_mode',
            'deleted_at',
        ]);

        $userResource = new UserResource($user);

        return view('dialog.view', [
            'partner' => (new Partner(new Visibility($partner)->getUser())),
            'dialogId' => $id,
            'partnerDialogId' => $dialog->partner_dialog_id,
            'user' => $userResource,
            'currentUser' => $userResource,
        ]);
    }
}

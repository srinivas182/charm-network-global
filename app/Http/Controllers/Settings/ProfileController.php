<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Privacy\PrivacyRequest;
use App\Domain\Privacy\PrivacyRequests;
use App\Domain\Security\ContactChange;
use App\Domain\Security\ContactChanges;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'hasPhone' => $user?->hasVerifiedPhone() ?? false,
            'phone' => $user?->phone_e164 === null ? null : ContactChanges::maskPhone($user->phone_e164),
            'pendingEmail' => $user === null ? null : ContactChange::query()->where(['user_id' => $user->id, 'kind' => ContactChange::EMAIL])->whereNull('completed_at')->where('expires_at', '>', now())->value('value'),
        ]);
    }

    /**
     * Update the user's profile settings.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user() ?? abort(401);
        $user->fill($request->validated())->save();

        return to_route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    /**
     * "Delete account" never removes records outright: commissions, orders and tax forms must be
     * kept by law, and a member's place in the tree must stay. It opens a privacy deletion
     * request (verified by the password), which staff carry out on A13.
     */
    public function destroy(Request $request, PrivacyRequests $requests): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user() ?? abort(401);
        abort_if($user->staff_role_id !== null, 403, 'Staff accounts are removed by the Owner on Staff roles.');

        try {
            $req = $requests->open($user, PrivacyRequest::DELETE, 'password');
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('security')->with('status', $e->getMessage());
        }

        return redirect()->route('security')->with('status', "Deletion request {$req->reference} received. We will reply by {$req->deadline()->toFormattedDateString()}.");
    }
}

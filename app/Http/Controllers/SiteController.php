<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Members\Member;
use App\Domain\Sites\MemberSite;
use App\Domain\Sites\SiteLeads;
use App\Domain\Sites\SitePhoto;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/** Public parts of member websites: photos and the "Ask me a question" form. */
final class SiteController
{
    /** Live photos are public; a draft photo is shown only to its owner and staff who review sites. */
    public function photo(Request $request, Member $member, string $file): Response
    {
        $site = MemberSite::query()->where('member_id', $member->id)->first();
        $path = "sites/{$member->id}/{$file}";
        abort_if($site === null, 404);

        $isLive = $site->isLive() && $site->live_photo === $path;
        $user = $request->user();
        $canSeeDraft = $user instanceof User && ($user->id === $member->user_id || Gate::forUser($user)->allows('sites.review')) && $site->draft_photo === $path;
        abort_unless($isLive || $canSeeDraft, 404);
        abort_unless(Storage::disk(SitePhoto::DISK)->exists($path), 404);

        return response((string) Storage::disk(SitePhoto::DISK)->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => $isLive ? 'public, max-age=604800, immutable' : 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function ask(Request $request, Member $member, SiteLeads $leads): RedirectResponse
    {
        $site = MemberSite::query()->where('member_id', $member->id)->first();
        abort_unless($site !== null && $site->isLive() && $member->canSponsor(), 404);

        if (filled($request->input('website'))) { // a field people never see: only robots fill it
            return back()->with('asked', true);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:25'],
            'message' => ['required', 'string', 'min:5', 'max:1000'],
            'consent_email' => ['boolean'],
            'consent_sms' => ['boolean'],
        ]);

        try {
            $leads->capture($member, ['name' => (string) $data['name'], 'email' => isset($data['email']) ? (string) $data['email'] : null,
                'phone' => isset($data['phone']) ? (string) $data['phone'] : null, 'message' => (string) $data['message'],
                'consent_email' => (bool) ($data['consent_email'] ?? false), 'consent_sms' => (bool) ($data['consent_sms'] ?? false)], $request->ip(), (string) ($site->live['language'] ?? 'en'));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        return back()->with('asked', true);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Growth\LinkVisits;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Share your link: QR code, ready-made messages, and how many people visited and joined. */
final class ShareController
{
    use CurrentMember;

    public function __invoke(Request $request, LinkVisits $visits): Response
    {
        $member = $this->member($request);
        $link = url('/'.$member->linkSlug());
        $first = Str::before(trim($member->user->name), ' ');

        /** @var list<array{key: string, label: string, text: string}> $messages */
        $messages = config('cng-share.messages', []);

        return Inertia::render('share', [
            'link' => $link,
            'shopLink' => rtrim((string) config('cng.shop_url'), '/').'/?ref='.$member->linkSlug(),
            'messages' => array_map(fn (array $m): array => [...$m, 'label' => __($m['label']), 'text' => strtr(__($m['text']), ['{name}' => $first, '{link}' => $link])], $messages),
            'totals' => $visits->totals($member->id),
            'weekly' => $visits->weekly($member->id),
        ]);
    }
}

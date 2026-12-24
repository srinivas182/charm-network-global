<?php

declare(strict_types=1);

namespace App\Domain\Team;

use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use App\Notifications\TeamNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One-tap notes from an upline to someone in their team, delivered as an alert. The recipient's
 * phone and email are never shown to the sender. Limits keep it from becoming spam.
 */
final class TeamNotes
{
    public function __construct(private readonly GenealogyRepository $genealogy) {}

    /** @return array<string, string> reason => template */
    public static function templates(): array
    {
        /** @var array<string, string> $t */
        $t = config('cng-team-notes.templates', []);

        return array_map(fn (string $text): string => __($text), $t);
    }

    public function preview(Member $sender, Member $recipient, string $reason): string
    {
        $template = self::templates()[$reason] ?? throw new InvalidArgumentException(__('Unknown note.'));

        return strtr($template, ['{first}' => self::first($recipient->user->name), '{from}' => self::first($sender->user->name)]);
    }

    public function send(Member $sender, Member $recipient, string $reason, ?string $extra = null): void
    {
        if (! $this->genealogy->isInDownline($sender->id, $recipient->id, 5)) {
            throw new InvalidArgumentException(__('You can only send notes to people in your team.'));
        }

        $extra = trim(strip_tags((string) $extra));

        if (mb_strlen($extra) > (int) config('cng-team-notes.max_extra', 280)) {
            throw new InvalidArgumentException(__('Please keep your own words under :max characters.', ['max' => (int) config('cng-team-notes.max_extra', 280)]));
        }

        if (preg_match('/\$\s?\d|\b(income|guaranteed|get rich|financial freedom|per month)\b/i', $extra) === 1) {
            throw new InvalidArgumentException(__('Notes cannot mention money amounts or income. Please reword it.'));
        }

        $hours = (int) config('cng-team-notes.per_recipient_hours', 24);

        if (DB::table('team_notes')->where(['sender_member_id' => $sender->id, 'recipient_member_id' => $recipient->id])->where('created_at', '>=', now()->subHours($hours))->exists()) {
            throw new InvalidArgumentException(__('You already sent :name a note in the last :hours hours.', ['name' => $recipient->user->name, 'hours' => $hours]));
        }

        if (DB::table('team_notes')->where('sender_member_id', $sender->id)->where('created_at', '>=', now()->subDay())->count() >= (int) config('cng-team-notes.daily_limit', 30)) {
            throw new InvalidArgumentException(__('You have reached today\'s limit for notes. Try again tomorrow.'));
        }

        $text = $this->preview($sender, $recipient, $reason).($extra !== '' ? "\n\n".$extra : '');

        DB::table('team_notes')->insert([
            'sender_member_id' => $sender->id,
            'recipient_member_id' => $recipient->id,
            'reason' => $reason,
            'text' => Str::limit($text, 495),
            'created_at' => now(),
        ]);

        $recipient->user->notify(new TeamNote($sender->user->name, $text));
    }

    /**
     * Members this sender cannot note again yet (one note per person per 24 hours), so the
     * Congratulate and Send note buttons can show "Sent" instead of failing when tapped.
     *
     * @return list<int>
     */
    public function notedRecently(Member $sender): array
    {
        $hours = (int) config('cng-team-notes.per_recipient_hours', 24);

        return array_values(array_unique(array_map('intval', DB::table('team_notes')->where('sender_member_id', $sender->id)
            ->where('created_at', '>=', now()->subHours($hours))->pluck('recipient_member_id')->all())));
    }

    private static function first(string $name): string
    {
        return Str::before(trim($name), ' ');
    }
}

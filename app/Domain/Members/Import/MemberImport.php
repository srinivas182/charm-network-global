<?php

declare(strict_types=1);

namespace App\Domain\Members\Import;

use App\Domain\Members\Member;
use App\Domain\Members\MemberRegistrar;
use App\Domain\Members\SponsorResolver;
use App\Domain\Members\UsernamePolicy;
use App\Domain\Security\PhoneNumber;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Moves distributors from CNG's earlier system (cut-over). Every row is checked first, and
 * nothing is written unless the whole file is clean; then all rows are placed in one
 * transaction, sponsors before the people they sponsored, so the genealogy is complete.
 *
 * Imported members start as "pending" like a new join (they activate with a Books purchase);
 * their old status is kept in legacy_status. How old statuses carry over is TO BE CONFIRMED.
 */
final class MemberImport
{
    public const COLUMNS = ['legacy_id', 'sponsor_legacy_id', 'name', 'email', 'mobile', 'username', 'joined_on', 'status'];

    public const LEGACY_STATUSES = ['active', 'inactive', 'dormant', 'suspended', 'cancelled', 'terminated'];

    public function __construct(
        private readonly MemberRegistrar $registrar,
        private readonly SponsorResolver $sponsors,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Reads and checks the file. Rows come back in placement order (sponsors first).
     *
     * @return array{rows: list<array<string, string>>, errors: list<array{line: int, message: string}>}
     */
    public function check(string $path): array
    {
        $handle = @fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("Cannot read {$path}.");
        }

        $header = array_map(fn ($h): string => strtolower(trim((string) $h, " \t\n\r\0\x0B\u{FEFF}")), (array) fgetcsv($handle, escape: ''));
        $missing = array_diff(['legacy_id', 'sponsor_legacy_id', 'name', 'email'], $header);
        $errors = [];

        if ($missing !== []) {
            fclose($handle);

            return ['rows' => [], 'errors' => [['line' => 1, 'message' => 'Missing columns: '.implode(', ', $missing).'. Expected: '.implode(', ', self::COLUMNS).'.']]];
        }

        $rows = [];
        $line = 1;

        while (($cells = fgetcsv($handle, escape: '')) !== false) {
            $line++;

            if ($cells === [null] || implode('', array_map('strval', $cells)) === '') {
                continue;
            }

            $row = ['_line' => (string) $line];

            foreach ($header as $i => $key) {
                $row[$key] = trim((string) ($cells[$i] ?? ''));
            }

            $rows[] = $row;
        }

        fclose($handle);

        $byLegacy = [];
        $emails = [];
        $phones = [];
        $usernames = [];

        foreach ($rows as $i => $row) {
            $n = (int) $row['_line'];
            $fail = function (string $message) use (&$errors, $n): void {
                $errors[] = ['line' => $n, 'message' => $message];
            };

            if ($row['legacy_id'] === '' || mb_strlen($row['legacy_id']) > 40) {
                $fail('legacy_id is required (up to 40 characters).');
            } elseif (isset($byLegacy[$row['legacy_id']])) {
                $fail("legacy_id {$row['legacy_id']} appears twice in the file.");
            } elseif (Member::query()->where('legacy_ref', $row['legacy_id'])->exists()) {
                $fail("legacy_id {$row['legacy_id']} was already imported.");
            }
            $byLegacy[$row['legacy_id']] = $i;

            if ($row['name'] === '' || mb_strlen($row['name']) > 120) {
                $fail('name is required (up to 120 characters).');
            }

            $email = mb_strtolower($row['email']);
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $fail("email \"{$row['email']}\" is not a valid address.");
            } elseif (isset($emails[$email])) {
                $fail("email {$email} appears twice in the file.");
            } elseif (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                $fail("email {$email} already has an account on the platform.");
            }
            $emails[$email] = true;
            $rows[$i]['email'] = $email;

            $mobile = $row['mobile'] ?? '';
            if ($mobile !== '') {
                $e164 = PhoneNumber::normalise($mobile);
                if ($e164 === null) {
                    $fail("mobile \"{$mobile}\" needs its country code, e.g. +1 555 123 4567.");
                } elseif (isset($phones[$e164]) || User::query()->where('phone_e164', $e164)->exists()) {
                    $fail("mobile {$e164} is already used by someone else.");
                } else {
                    $phones[$e164] = true;
                    $rows[$i]['mobile'] = $e164;
                }
            }

            $username = $row['username'] ?? '';
            if ($username !== '') {
                $problem = UsernamePolicy::problem($username);
                $normal = UsernamePolicy::normalise($username);
                if ($problem !== null) {
                    $fail("username \"{$username}\": {$problem}");
                } elseif (isset($usernames[$normal])) {
                    $fail("username {$normal} appears twice in the file.");
                }
                $usernames[$normal] = true;
            }

            $joined = $row['joined_on'] ?? '';
            if ($joined !== '' && (preg_match('/^\d{4}-\d{2}-\d{2}$/', $joined) !== 1 || CarbonImmutable::createFromFormat('Y-m-d', $joined)?->format('Y-m-d') !== $joined || $joined > now()->toDateString())) {
                $fail("joined_on \"{$joined}\" must be a past date written YYYY-MM-DD.");
            }

            $status = strtolower($row['status'] ?? '');
            if ($status !== '' && ! in_array($status, self::LEGACY_STATUSES, true)) {
                $fail("status \"{$row['status']}\" is not one of: ".implode(', ', self::LEGACY_STATUSES).'.');
            }
            $rows[$i]['status'] = $status;
        }

        // Sponsors must exist (in the file, already imported, or blank for root 3333) and never loop.
        foreach ($rows as $row) {
            $sponsor = $row['sponsor_legacy_id'];

            if ($sponsor !== '' && ! isset($byLegacy[$sponsor]) && ! Member::query()->where('legacy_ref', $sponsor)->exists()) {
                $errors[] = ['line' => (int) $row['_line'], 'message' => "sponsor_legacy_id {$sponsor} is not in the file or on the platform."];
            }
        }

        [$ordered, $looped] = $this->order($rows, $byLegacy);

        foreach ($looped as $row) {
            $errors[] = ['line' => (int) $row['_line'], 'message' => "legacy_id {$row['legacy_id']} is part of a sponsor loop (someone is their own upline)."];
        }

        usort($errors, fn (array $a, array $b): int => $a['line'] <=> $b['line']);

        return ['rows' => $ordered, 'errors' => $errors];
    }

    /**
     * Writes a checked file. All or nothing.
     *
     * @param  list<array<string, string>>  $rows  from check(), with no errors
     * @return array<string, int> legacy id => new member number
     */
    public function import(array $rows, User $actor, string $fileHash, bool $sendInvites): array
    {
        $map = DB::transaction(function () use ($rows): array {
            $root = $this->sponsors->root();
            $map = [];
            $cancelled = [];

            foreach ($rows as $row) {
                $sponsorRef = $row['sponsor_legacy_id'];
                $sponsor = $sponsorRef === '' ? $root
                    : (isset($map[$sponsorRef]) ? Member::query()->findOrFail($map[$sponsorRef]) : Member::query()->where('legacy_ref', $sponsorRef)->firstOrFail());

                $user = new User(['name' => $row['name'], 'email' => $row['email']]);
                $user->forceFill(['password' => Hash::make(Str::random(48)), 'phone_e164' => ($row['mobile'] ?? '') !== '' ? $row['mobile'] : null]);
                $user->save();

                $member = $this->registrar->register($user, $sponsor, ($row['username'] ?? '') !== '' ? $row['username'] : null);
                $member->forceFill([
                    'legacy_ref' => $row['legacy_id'],
                    'legacy_status' => $row['status'] !== '' ? $row['status'] : null,
                    'joined_at' => ($row['joined_on'] ?? '') !== '' ? CarbonImmutable::parse($row['joined_on'])->startOfDay() : now(),
                ])->save();

                $map[$row['legacy_id']] = $member->id;

                if (in_array($row['status'], ['cancelled', 'terminated'], true)) {
                    $cancelled[] = $member->id; // closed after everyone is placed, so their downline keeps its line
                }
            }

            Member::query()->whereIn('id', $cancelled)->update(['status' => Member::STATUS_CANCELLED]);

            return $map;
        });

        $this->audit->record('members.imported', 'platform', null, ['rows' => count($map), 'file_sha256' => $fileHash, 'invites' => $sendInvites], $actor);

        if ($sendInvites) {
            foreach (User::query()->whereHas('member', fn ($q) => $q->whereIn('id', array_values($map))->where('status', '!=', Member::STATUS_CANCELLED))->get() as $user) {
                Password::broker()->sendResetLink(['email' => $user->email]);
            }
        }

        return $map;
    }

    /**
     * Sponsors before the people they sponsored (Kahn's algorithm). Rows that cannot be placed form loops.
     *
     * @param  list<array<string, string>>  $rows
     * @param  array<string, int>  $byLegacy
     * @return array{0: list<array<string, string>>, 1: list<array<string, string>>}
     */
    private function order(array $rows, array $byLegacy): array
    {
        $children = [];
        $ready = [];

        foreach ($rows as $i => $row) {
            $sponsor = $row['sponsor_legacy_id'];

            if ($sponsor !== '' && isset($byLegacy[$sponsor]) && $sponsor !== $row['legacy_id']) {
                $children[$byLegacy[$sponsor]][] = $i;
            } elseif ($sponsor === $row['legacy_id']) {
                continue; // sponsors themselves: a loop
            } else {
                $ready[] = $i;
            }
        }

        $ordered = [];
        $placed = [];

        while ($ready !== []) {
            $i = array_shift($ready);
            $ordered[] = $rows[$i];
            $placed[$i] = true;

            foreach ($children[$i] ?? [] as $child) {
                $ready[] = $child;
            }
        }

        $looped = [];

        foreach ($rows as $i => $row) {
            if (! isset($placed[$i])) {
                $looped[] = $row;
            }
        }

        return [$ordered, $looped];
    }
}

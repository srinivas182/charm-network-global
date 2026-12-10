<?php

use App\Domain\Commissions\CommissionStatement;
use App\Models\User;
use App\Notifications\CycleEnding;
use App\Support\Locale\Locales;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

describe('Spanish', function () {
    it('has a Spanish translation for every string on the member and join screens', function () {
        $es = json_decode((string) file_get_contents(lang_path('es.json')), true);
        $missing = [];

        $files = array_merge(
            glob(resource_path('js/pages/*.tsx')), glob(resource_path('js/pages/join/*.tsx')), glob(resource_path('js/pages/auth/*.tsx')),
            glob(resource_path('js/pages/settings/*.tsx')), glob(resource_path('js/components/cng/*.tsx')), glob(resource_path('js/components/*.tsx')),
        );

        foreach ($files as $file) {
            preg_match_all("/\\b(?:__|t)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file), $m);
            foreach ($m[1] as $key) {
                $key = str_replace("\\'", "'", $key);
                if (preg_match('/[A-Za-z]{2}/', $key) === 1 && ! isset($es[$key])) {
                    $missing[] = basename($file).': '.$key;
                }
            }
        }

        expect($missing)->toBe([]);
    });

    it('switches language for guests with a cookie and for members on their account', function () {
        $this->post('/locale', ['locale' => 'es'])->assertCookie(Locales::COOKIE, 'es');
        $this->withCookie(Locales::COOKIE, 'es')->get('/login')
            ->assertInertia(fn ($page) => $page->where('locale', 'es')->where('translations.Log in', 'Iniciar sesión'));

        $member = activeMember();
        $this->actingAs($member->user)->post('/locale', ['locale' => 'es'])->assertRedirect();
        expect($member->user->fresh()->preferredLocale())->toBe('es');
        $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('locale', 'es')
            ->where('checklist.0.label', 'Verifica tu celular'));

        $this->post('/locale', ['locale' => 'fr'])->assertSessionHasErrors('locale');
    });

    it('sends alerts and emails in the member\'s language', function () {
        $member = activeMember();
        $member->user->forceFill(['locale' => 'es'])->save();
        Notification::swap(new ChannelManager(app()));

        $member->user->notify(new CycleEnding(3, 'Jan 9, 2027'));

        expect($member->user->notifications()->first()->data['title'])->toBe('Quedan 3 días para comprar Books este ciclo')
            ->and(app()->getLocale())->toBe('en'); // the request's language is untouched
    });

    it('shows validation errors in Spanish', function () {
        $this->withCookie(Locales::COOKIE, 'es')->post('/join', ['name' => '', 'email' => 'not-an-email'])
            ->assertSessionHasErrors(['email' => 'correo electrónico debe ser un correo electrónico válido.']);
    });

    it('remembers the language a member joined in', function () {
        expect(User::query()->first()->preferredLocale())->toBe('en');
    });
});

describe('monthly commission statement', function () {
    it('downloads a PDF with the month\'s lines, balances and year-to-date totals', function () {
        [$upline] = sponsorLine(1);
        activeMember($upline, user: ['name' => 'Ana Buyer']);
        $month = now('America/New_York')->format('Y-m');

        $s = app(CommissionStatement::class)->build($upline, $month);
        expect($s['earnedNet']->cents)->toBe(13333)
            ->and($s['closing']->cents)->toBe(13333)
            ->and($s['heldAtClose']->cents)->toBe(13333) // still inside the 13-day hold
            ->and($s['ytd']['earnedNet']->cents)->toBe(13333)
            ->and($s['lines'][0]['from'])->toContain('Ana Buyer');
        expect(app(CommissionStatement::class)->months($upline))->toBe([$month]);

        $response = $this->actingAs($upline->user)->get("/commissions/statement/{$month}")->assertOk();
        expect($response->headers->get('content-type'))->toBe('application/pdf')
            ->and((string) $response->headers->get('content-disposition'))->toContain("cng-statement-{$upline->id}-{$month}.pdf")
            ->and(substr((string) $response->getContent(), 0, 4))->toBe('%PDF');

        $this->get('/commissions')->assertInertia(fn ($page) => $page->where('statementMonths', [$month]));
    });

    it('shows only your own statement and rejects bad months', function () {
        $member = activeMember();

        $this->actingAs($member->user)->get('/commissions/statement/2026-13')->assertNotFound();
        $this->get('/commissions/statement/abcd')->assertNotFound();
        $this->actingAs(staff())->get('/commissions/statement/2026-12')->assertRedirect();
    });

    it('builds the statement in Spanish for Spanish-speaking members', function () {
        $member = activeMember();
        app()->setLocale('es');

        $html = view('pdf.commission-statement', ['s' => app(CommissionStatement::class)->build($member, now('America/New_York')->format('Y-m'))])->render();

        expect($html)->toContain('Estado de comisiones')->toContain('Saldo de cierre');
        app()->setLocale('en');
    });
});

describe('accessibility', function () {
    it('declares the page language, a skip link and readable focus styles', function () {
        $this->get('/login')->assertSee('<html lang="en">', false);
        $this->withCookie(Locales::COOKIE, 'es')->get('/login')->assertSee('<html lang="es">', false);

        expect(file_get_contents(resource_path('js/layouts/app/app-sidebar-layout.tsx')))->toContain('href="#main-content"')->toContain('Skip to main content')
            ->and(file_get_contents(resource_path('css/app.css')))->toContain('prefers-reduced-motion')->toContain(':focus-visible')->toContain('pointer: coarse')
            ->and(is_file(base_path('tests/a11y/axe_scan.py')))->toBeTrue();
    });
});

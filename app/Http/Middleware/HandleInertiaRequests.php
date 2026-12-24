<?php

namespace App\Http\Middleware;

use App\Domain\Admin\Capability;
use App\Domain\Markets\CountryCatalog;
use App\Domain\Markets\ExchangeRates;
use App\Domain\Markets\Markets;
use App\Domain\Members\ProfilePhotos;
use App\Domain\Settings\CompanyDetails;
use App\Models\User;
use App\Support\Locale\Locales;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $member = $user instanceof User ? $user->member : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'locales' => Locales::SUPPORTED,
            'translations' => fn (): array => Locales::translations(app()->getLocale()),
            'auth' => [
                'user' => $user === null ? null : $user->only(['id', 'name', 'email', 'email_verified_at']) + ['avatar' => ProfilePhotos::url($user->id, $user->avatarPath())],
                'isAdmin' => $user instanceof User && $user->isStaff(),
                // Staff role name for the "Viewing as" switch and the role badge (e.g. Owner).
                'staffRole' => $user instanceof User && $user->isStaff() ? $user->staffRole?->name : null,
                'capabilities' => $user instanceof User && $user->isStaff()
                    ? array_values(array_filter(Capability::values(), fn (string $c): bool => $user->hasCapability(Capability::from($c))))
                    : [],
                'member' => $member === null ? null : [
                    'id' => $member->id,
                    'status' => $member->status,
                    'link' => url('/'.$member->linkSlug()),
                    'country' => $member->country,
                    // Approximate local amounts next to US dollars (display only).
                    'fx' => fn (): ?array => app(ExchangeRates::class)->forCountry($member->country),
                ],
            ],
            // Countries open for new addresses, with their address rules (Sprint 22).
            'markets' => fn (): array => self::markets($member?->country),
            // Sprint 25i · Returns address and support contact, shown in help, Books and auto-ship wording.
            'company' => function (): array {
                $c = app(CompanyDetails::class)->get();

                return ['returnsAddress' => app(CompanyDetails::class)->returnsLines(), 'supportEmail' => $c['support_email'], 'supportPhone' => $c['support_phone'], 'billingDescriptor' => $c['billing_descriptor']];
            },
            'unreadAlerts' => $member === null ? 0 : fn (): int => $user->unreadNotifications()->count(),
            'flash' => [
                'status' => $request->session()->get('status'),
            ],
        ];
    }

    /** @return list<array{code: string, name: string, postalRequired: bool, regionRequired: bool}> */
    private static function markets(?string $ownCountry): array
    {
        $codes = app(Markets::class)->openCodes();
        if ($ownCountry !== null && ! in_array($ownCountry, $codes, true)) {
            $codes[] = $ownCountry;
        }
        $out = [];
        foreach ($codes as $code) {
            $info = CountryCatalog::get($code);
            $out[] = ['code' => $code, 'name' => CountryCatalog::name($code, app()->getLocale()), 'postalRequired' => $info['postalRequired'] ?? true, 'regionRequired' => $info['regionRequired'] ?? true];
        }
        usort($out, fn (array $a, array $b): int => $a['code'] === 'US' ? -1 : ($b['code'] === 'US' ? 1 : strcmp($a['name'], $b['name'])));

        return $out;
    }
}

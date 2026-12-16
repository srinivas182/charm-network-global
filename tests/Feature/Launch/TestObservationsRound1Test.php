<?php

use App\Domain\Compliance\Compliance;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Security\TwilioCredentials;
use App\Notifications\ComplianceReviewed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
});

it('shows the full member email in A2 to staff who look after contact details, masked for others', function () {
    makeMember(user: ['email' => 'muskan@example.com']);

    $this->actingAs(owner())->get('/admin/members?q=muskan')
        ->assertInertia(fn (Assert $p) => $p->where('members.items.0.email', 'muskan@example.com'));
    $this->actingAs(staff('support'))->get('/admin/members?q=muskan')
        ->assertInertia(fn (Assert $p) => $p->where('members.items.0.email', 'muskan@example.com'));
    $this->actingAs(staff('finance'))->get('/admin/members?q=muskan')
        ->assertInertia(fn (Assert $p) => $p->where('members.items.0.email', 'm•••@example.com'));
});

it('passes the root member ID to the join form so "Remove sponsor" can choose it', function () {
    $this->get('/join')->assertInertia(fn (Assert $p) => $p->where('sponsor.rootId', 3333)->where('sponsor.isRoot', true));
});

it('has Spanish for the whole admin menu, so the menu never mixes languages', function () {
    $nav = (string) file_get_contents(resource_path('js/lib/navigation.ts'));
    preg_match_all("/title:\\s*'([^']+)'/", $nav, $m);
    $es = json_decode((string) file_get_contents(lang_path('es.json')), true);

    expect(array_values(array_diff(array_unique($m[1]), array_keys($es))))->toBe([]);
});

it('accepts real names but not digits or symbols on sign-up (round 2)', function (string $name, bool $ok) {
    $response = $this->post('/join', ['name' => $name, 'email' => 'new@example.com', 'password' => 'correct horse battery staple 1', 'password_confirmation' => 'correct horse battery staple 1']);
    $ok ? $response->assertSessionDoesntHaveErrors('name') : $response->assertSessionHasErrors('name');
})->with([
    ['Mary-Jane O\'Brien Jr.', true],
    ['José Núñez', true],
    ['muskan 2', false],
    ['Muskan@123', false],
]);

it('checks US ZIP codes and state codes on Books addresses (round 2)', function () {
    $member = activeMember();
    $address = ['name' => 'Pavan C', 'line1' => '1 Test St', 'line2' => '', 'city' => 'Tampa', 'region' => 'FL', 'postal_code' => '33601', 'country' => 'US', 'phone' => ''];

    $this->actingAs($member->user)->put('/books/address', ['ship_to' => $address])->assertSessionDoesntHaveErrors();
    $this->actingAs($member->user)->put('/books/address', ['ship_to' => ['postal_code' => '----'] + $address])->assertSessionHasErrors('ship_to.postal_code');
    $this->actingAs($member->user)->put('/books/address', ['ship_to' => ['region' => 'Eastern Cape', 'postal_code' => '8999'] + $address])
        ->assertSessionHasErrors(['ship_to.region', 'ship_to.postal_code']);
});

it('signs in to Twilio with an API key when one is saved, else with the Auth Token (round 2)', function () {
    $config = fn (array $v) => new IntegrationConfig(Provider::Twilio, Mode::Sandbox, $v);
    $base = ['account_sid' => 'AC'.str_repeat('a', 32), 'auth_token' => 'tok', 'verify_service_sid' => 'VA'.str_repeat('b', 32)];

    expect(TwilioCredentials::for($config($base)))->toBe([$base['account_sid'], 'tok'])
        ->and(TwilioCredentials::for($config($base + ['api_key_sid' => 'SK'.str_repeat('c', 32), 'api_key_secret' => 'sec'])))
        ->toBe(['SK'.str_repeat('c', 32), 'sec']);
});

it('tells the member when staff reject their ID check, with the reason (round 2 suggestion)', function () {
    Notification::fake();
    $member = activeMember();
    $kyc = app(Compliance::class)->submitKyc($member, 'passport', UploadedFile::fake()->image('p.jpg'), null);

    app(Compliance::class)->review($kyc, false, 'The photo is blurred', owner());

    Notification::assertSentTo($member->user, ComplianceReviewed::class,
        fn ($n) => ! $n->approved && $n->note === 'The photo is blurred' && str_contains($n->body(), 'The photo is blurred'));
});

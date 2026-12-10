<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Api\ApiKey;
use App\Domain\Api\ApiKeys;
use App\Domain\Api\ApiScope;
use App\Domain\Webhooks\WebhookDelivery;
use App\Domain\Webhooks\WebhookEndpoint;
use App\Domain\Webhooks\WebhookEvent;
use App\Domain\Webhooks\Webhooks;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A24 · API & webhooks: keys for CNG's own tools, usage, webhook endpoints and deliveries. */
final class ApiController
{
    public function __construct(private readonly ApiKeys $keys, private readonly Webhooks $webhooks) {}

    public function index(Request $request): Response
    {
        $week = now()->subDays(7);
        $usage = DB::table('api_requests')->where('created_at', '>=', $week)->groupBy('api_key_id')
            ->select('api_key_id', DB::raw('COUNT(*) as calls'), DB::raw('SUM(CASE WHEN status >= 400 THEN 1 ELSE 0 END) as errors'))->get()->keyBy('api_key_id');
        $deliveries = DB::table('webhook_deliveries')->where('created_at', '>=', $week)->groupBy('webhook_endpoint_id')
            ->select('webhook_endpoint_id', DB::raw('COUNT(*) as sent'), DB::raw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed"))->get()->keyBy('webhook_endpoint_id');

        return Inertia::render('admin/api', [
            'tab' => in_array($request->query('tab'), ['keys', 'webhooks', 'log'], true) ? $request->query('tab') : 'keys',
            'secret' => $request->session()->get('api_secret'),
            'scopes' => collect(ApiScope::cases())->mapWithKeys(fn (ApiScope $s): array => [$s->value => $s->label()])->all(),
            'events' => collect(WebhookEvent::cases())->mapWithKeys(fn (WebhookEvent $e): array => [$e->value => $e->label()])->all(),
            'keys' => ApiKey::query()->latest('id')->get()->map(fn (ApiKey $k): array => [
                'id' => $k->id, 'name' => $k->name, 'prefix' => 'cng_'.$k->prefix.'_…', 'scopes' => $k->scopes,
                'expiresAt' => $k->expires_at?->toIso8601String(), 'lastUsedAt' => $k->last_used_at?->toIso8601String(), 'revokedAt' => $k->revoked_at?->toIso8601String(),
                'usable' => $k->isUsable(), 'calls' => (int) ($usage[$k->id]->calls ?? 0), 'errors' => (int) ($usage[$k->id]->errors ?? 0),
            ])->all(),
            'endpoints' => WebhookEndpoint::query()->latest('id')->get()->map(fn (WebhookEndpoint $e): array => [
                'id' => $e->id, 'name' => $e->name, 'url' => $e->url, 'events' => $e->events, 'includeContact' => $e->include_contact, 'active' => $e->active,
                'failingSince' => $e->failing_since?->toIso8601String(), 'sent' => (int) ($deliveries[$e->id]->sent ?? 0), 'failed' => (int) ($deliveries[$e->id]->failed ?? 0),
            ])->all(),
            'deliveries' => WebhookDelivery::query()->with('endpoint:id,name')->latest('id')->limit(50)->get()->map(fn (WebhookDelivery $d): array => [
                'id' => $d->id, 'endpoint' => $d->endpoint->name, 'event' => $d->event, 'status' => $d->status, 'attempts' => $d->attempts,
                'responseStatus' => $d->response_status, 'response' => $d->response_excerpt, 'at' => $d->created_at?->toIso8601String(),
            ])->all(),
            'log' => DB::table('api_requests')->join('api_keys', 'api_keys.id', '=', 'api_requests.api_key_id')->latest('api_requests.id')->limit(50)
                ->get(['api_requests.id', 'api_keys.name as key', 'api_requests.method', 'api_requests.path', 'api_requests.status', 'api_requests.results', 'api_requests.ip', 'api_requests.created_at'])
                ->map(fn ($r): array => ['created_at' => CarbonImmutable::parse((string) $r->created_at, 'UTC')->toIso8601String()] + (array) $r)->all(),
            'docsUrl' => route('developers'),
            'specUrl' => route('api.v1.spec'),
        ]);
    }

    public function createKey(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'scopes' => ['required', 'array', 'min:1'], 'scopes.*' => [Rule::in(ApiScope::values())],
            'expires_on' => ['nullable', 'date'],
        ]);
        try {
            $created = $this->keys->create((string) $data['name'], array_values(array_map('strval', (array) $data['scopes'])), isset($data['expires_on']) ? CarbonImmutable::parse((string) $data['expires_on'])->endOfDay() : null, $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['key' => $e->getMessage()]);
        }

        return back()->with('api_secret', ['kind' => 'API key', 'name' => $created['key']->name, 'value' => $created['secret']])->with('status', 'Key created. Copy it now: it is shown only once.');
    }

    public function revokeKey(Request $request, ApiKey $key): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->keys->revoke($key, (string) $data['reason'], $this->user($request));

        return back()->with('status', 'Key revoked. It stops working at once.');
    }

    public function storeEndpoint(Request $request): RedirectResponse
    {
        return $this->saveEndpoint($request, null);
    }

    public function updateEndpoint(Request $request, WebhookEndpoint $endpoint): RedirectResponse
    {
        return $this->saveEndpoint($request, $endpoint);
    }

    public function rotate(Request $request, WebhookEndpoint $endpoint): RedirectResponse
    {
        $secret = $this->webhooks->rotateSecret($endpoint, $this->user($request));

        return back()->with('api_secret', ['kind' => 'Signing secret', 'name' => $endpoint->name, 'value' => $secret])->with('status', 'New signing secret. Update it in the receiving tool now; the old one no longer works.');
    }

    public function destroyEndpoint(Request $request, WebhookEndpoint $endpoint): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->webhooks->delete($endpoint, (string) $data['reason'], $this->user($request));

        return back()->with('status', 'Endpoint removed.');
    }

    public function test(Request $request, WebhookEndpoint $endpoint): RedirectResponse
    {
        $delivery = $this->webhooks->test($endpoint, $this->user($request));

        return redirect()->route('admin.api', ['tab' => 'webhooks'])->with('status', $delivery->refresh()->status === WebhookDelivery::DELIVERED ? 'Test event delivered.' : 'Test event queued. Check the deliveries list below.');
    }

    public function resend(Request $request, WebhookDelivery $delivery): RedirectResponse
    {
        $this->webhooks->resend($delivery, $this->user($request));

        return back()->with('status', 'Delivery queued again.');
    }

    private function saveEndpoint(Request $request, ?WebhookEndpoint $endpoint): RedirectResponse
    {
        try {
            $saved = $this->webhooks->save($endpoint, $request->only(['name', 'url', 'events', 'include_contact', 'active']), $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['endpoint' => $e->getMessage()]);
        }

        $back = back()->with('status', $endpoint === null ? 'Endpoint added. Copy the signing secret now: it is shown only once.' : 'Endpoint saved.');

        return $saved['secret'] === null ? $back : $back->with('api_secret', ['kind' => 'Signing secret', 'name' => $saved['endpoint']->name, 'value' => $saved['secret']]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}

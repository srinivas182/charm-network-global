<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A16 · Audit log: every admin action and security event, read-only, searchable, exportable. */
final class AuditLogController
{
    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $page = $this->query($filters)->latest('id')->paginate(50)->withQueryString();
        $actors = User::query()->whereIn('id', collect($page->items())->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('admin/audit-log', [
            'filters' => $filters,
            'entries' => $page->through(fn (AuditLog $e): array => [
                'id' => $e->id,
                'at' => $e->created_at->toIso8601String(),
                'action' => $e->action,
                'actor' => $e->actor_id === null ? 'System' : ($actors[$e->actor_id] ?? 'User #'.$e->actor_id),
                'actorId' => $e->actor_id,
                'target' => $e->target_type === null ? null : class_basename($e->target_type).($e->target_id !== null ? ' #'.$e->target_id : ''),
                'reason' => $e->reason,
                'meta' => $e->meta,
                'ip' => $e->ip,
            ]),
            'groups' => AuditLog::query()->distinct()->limit(1000)->pluck('action')
                ->map(fn (string $a): string => explode('.', $a, 2)[0])->unique()->sort()->values()->all(),
        ]);
    }

    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        $filters = $this->filters($request);
        $user = $request->user();
        $audit->record('audit.exported', 'platform', null, $filters, $user instanceof User ? $user : null);
        $query = $this->query($filters)->orderBy('id');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 marker so Excel shows names and accents correctly
            fputcsv($out, ['id', 'time_utc', 'action', 'actor_id', 'target_type', 'target_id', 'reason', 'details', 'ip']);
            $query->chunkById(1000, function ($rows) use ($out): void {
                foreach ($rows as $e) {
                    fputcsv($out, [$e->id, $e->created_at->utc()->format('Y-m-d H:i:s'), $e->action, $e->actor_id, $e->target_type, $e->target_id, $e->reason, $e->meta === null ? '' : json_encode($e->meta), $e->ip]);
                }
            });
            fclose($out);
        }, 'cng-audit-log.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'no-store, private']);
    }

    /** @return array{q: string, group: string, actor: string, from: string, to: string} */
    private function filters(Request $request): array
    {
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) === 1 ? (string) $request->query($key) : '';

        return [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 80),
            'group' => preg_replace('/[^a-z_]/', '', (string) $request->query('group', '')) ?? '',
            'actor' => preg_replace('/\D/', '', (string) $request->query('actor', '')) ?? '',
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    /**
     * @param  array{q: string, group: string, actor: string, from: string, to: string}  $f
     * @return Builder<AuditLog>
     */
    private function query(array $f): Builder
    {
        return AuditLog::query()
            ->when($f['group'] !== '', fn ($q) => $q->where('action', 'like', $f['group'].'.%'))
            ->when($f['actor'] !== '', fn ($q) => $q->where('actor_id', (int) $f['actor']))
            ->when($f['from'] !== '', fn ($q) => $q->where('created_at', '>=', $f['from'].' 00:00:00'))
            ->when($f['to'] !== '', fn ($q) => $q->where('created_at', '<=', $f['to'].' 23:59:59'))
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('action', 'like', '%'.$f['q'].'%')
                ->orWhere('reason', 'like', '%'.$f['q'].'%')
                ->orWhere('target_id', $f['q'])));
    }
}

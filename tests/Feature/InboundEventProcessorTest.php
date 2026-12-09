<?php

use App\Support\Idempotency\InboundEventProcessor;
use App\Support\Idempotency\WebhookEvent;

it('processes an event exactly once even if the provider sends it twice', function () {
    $runs = 0;
    $processor = app(InboundEventProcessor::class);

    $first = $processor->process('shopify', 'evt-1', ['order' => 'S-1290'], function () use (&$runs) {
        $runs++;
    });
    $second = $processor->process('shopify', 'evt-1', ['order' => 'S-1290'], function () use (&$runs) {
        $runs++;
    });

    expect($first)->toBeTrue()
        ->and($second)->toBeFalse()
        ->and($runs)->toBe(1)
        ->and(WebhookEvent::query()->sole())
        ->status->toBe(WebhookEvent::STATUS_PROCESSED)
        ->attempts->toBe(1);
});

it('treats the same event id from different providers as different events', function () {
    $processor = app(InboundEventProcessor::class);

    expect($processor->process('nmi', '42', [], fn () => null))->toBeTrue()
        ->and($processor->process('shopify', '42', [], fn () => null))->toBeTrue();
});

it('keeps a failed event for retry and rolls back its partial effects', function () {
    $processor = app(InboundEventProcessor::class);

    try {
        $processor->process('lulu', 'job-9', ['status' => 'error'], function () {
            DB::table('audit_logs')->insert(['actor_type' => 'system', 'action' => 'partial']);
            throw new RuntimeException('Lulu timeout');
        });
    } catch (RuntimeException) {
    }

    expect(WebhookEvent::query()->sole())
        ->status->toBe(WebhookEvent::STATUS_FAILED)
        ->last_error->toBe('Lulu timeout')
        ->and(DB::table('audit_logs')->count())->toBe(0);

    expect($processor->process('lulu', 'job-9', ['status' => 'error'], fn () => null))->toBeTrue()
        ->and(WebhookEvent::query()->sole())->status->toBe(WebhookEvent::STATUS_PROCESSED)->attempts->toBe(2);
});

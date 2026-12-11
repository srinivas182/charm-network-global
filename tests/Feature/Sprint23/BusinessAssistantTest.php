<?php

use App\Support\Audit\AuditLog;

beforeEach(function () {
    installPlatform();
});

it('answers business questions from live figures and links to the screen', function () {
    makeMember();
    makeMember();

    $this->actingAs(owner())->postJson('/admin/assistant', ['question' => 'How many members joined this week?'])
        ->assertOk()
        ->assertJsonPath('facts.0.label', 'Joined in the last 7 days')
        ->assertJsonPath('facts.0.value', '3')
        ->assertJsonPath('links.0.url', '/admin/members');

    $this->actingAs(owner())->postJson('/admin/assistant', ['question' => 'What do we owe members?'])
        ->assertOk()->assertJsonPath('links.0.url', '/admin/payouts')->assertJsonPath('facts.0.label', 'In the 13-day hold');

    $this->actingAs(owner())->postJson('/admin/assistant', ['question' => 'Top sponsors this month'])
        ->assertOk()->assertJsonPath('facts.0.label', 'William Isaac Mills · ID 3333')->assertJsonPath('facts.0.value', '2 new');

    $this->actingAs(owner())->postJson('/admin/assistant', ['question' => 'How do I refund an order?'])
        ->assertOk()->assertJsonPath('links.0.url', '/admin/refunds');

    expect(AuditLog::query()->where('action', 'assistant.asked')->count())->toBe(4);
});

it('only answers about areas the staff role can see', function () {
    $support = staff('support');

    $this->actingAs($support)->postJson('/admin/assistant', ['question' => 'Any open fraud cases?'])
        ->assertOk()->assertJsonPath('answer', 'Your staff role does not include that area. Ask the Owner if you need access.');
    $this->actingAs($support)->getJson('/admin/assistant/suggestions')->assertOk()->assertJsonMissing(['Open fraud cases']);
});

it('never predicts earnings, and is closed to members', function () {
    $this->actingAs(owner())->postJson('/admin/assistant', ['question' => 'How much can a member earn per month?'])
        ->assertOk()->assertJsonPath('links.0.url', '/admin/income-disclosure');

    $this->actingAs(makeMember()->user)->postJson('/admin/assistant', ['question' => 'sales today'])->assertForbidden();
});

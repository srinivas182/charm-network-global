<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Compliance\HonestyReceipts;
use App\Domain\Compliance\RetailSale;
use App\Support\Money\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sprint 25c · Public page behind the link in a retail customer's receipt email. Opening the
 * link changes nothing (mail scanners open links); the customer answers with a button.
 */
final class ReceiptController
{
    public function show(string $token, HonestyReceipts $receipts): Response
    {
        $sale = $receipts->find($token);

        return Inertia::render('receipt-confirm', [
            'token' => $token,
            'state' => $sale === null ? 'invalid' : ($receipts->answerable($sale) ? 'open' : (string) $sale->receipt_status),
            'sale' => $sale === null ? null : [
                'soldOn' => $sale->sold_on->toDateString(),
                'customer' => $sale->customer_name,
                'product' => $sale->items,
                'amount' => Money::cents($sale->amount_cents)->format(),
                'member' => $sale->member?->user->name,
            ],
        ]);
    }

    public function answer(Request $request, string $token, HonestyReceipts $receipts): Response
    {
        $answer = (string) $request->validate(['answer' => ['required', 'in:yes,no']])['answer'];
        $status = $receipts->answer($token, $answer === 'yes');

        return Inertia::render('receipt-confirm', [
            'token' => $token,
            'state' => $status === null ? 'invalid' : ($status === RetailSale::VERIFIED ? 'thanks_yes' : 'thanks_no'),
            'sale' => null,
        ]);
    }
}

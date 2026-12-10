<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commissions\CommissionStatement;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;

/** D9 · Monthly commission statement as a PDF, for the member's records and tax preparation. */
final class StatementController
{
    use CurrentMember;

    public function __invoke(Request $request, string $month, CommissionStatement $statements): Response
    {
        $member = $this->member($request);

        try {
            $statement = $statements->build($member, $month);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return Pdf::loadView('pdf.commission-statement', ['s' => $statement])
            ->setPaper('letter')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->download("cng-statement-{$member->id}-{$month}.pdf");
    }
}

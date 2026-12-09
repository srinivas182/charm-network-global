<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Security\LogSmsVerifier;
use App\Http\Auth\StepUpCode;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sends the SMS code used to confirm a sensitive action. */
final class StepUpController
{
    public function __invoke(Request $request, StepUpCode $stepUp): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return response()->json($stepUp->send($user) + ['devCode' => LogSmsVerifier::localHint((string) $user->phone_e164)]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Assistant\BusinessAssistant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A27 · The staff business assistant (the Help button on Super Admin pages). Read-only. */
final class AssistantController
{
    public function __construct(private readonly BusinessAssistant $assistant) {}

    public function suggestions(Request $request): JsonResponse
    {
        return response()->json(['suggestions' => $this->assistant->suggestions($this->staff($request))]);
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'min:2', 'max:300']]);

        return response()->json($this->assistant->ask($this->staff($request), $data['question']));
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isStaff(), 403);

        return $user;
    }
}

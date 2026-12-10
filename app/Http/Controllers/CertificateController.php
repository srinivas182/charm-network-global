<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Academy\Course;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Public check that an Academy certificate is genuine. Shows the name, course and date only. */
final class CertificateController
{
    public function __invoke(string $code): Response
    {
        $row = DB::table('course_completions')->join('members', 'members.id', '=', 'course_completions.member_id')
            ->join('users', 'users.id', '=', 'members.user_id')->join('courses', 'courses.id', '=', 'course_completions.course_id')
            ->where('certificate', strtoupper($code))->first(['users.name', 'courses.title', 'course_completions.completed_at']);

        return Inertia::render('certificate', ['certificate' => $row === null ? null : [
            'name' => (string) $row->name, 'course' => Course::pick((array) json_decode((string) $row->title, true), 'en'),
            'date' => CarbonImmutable::parse((string) $row->completed_at, 'UTC')->toIso8601String(), 'code' => strtoupper($code)]]);
    }
}

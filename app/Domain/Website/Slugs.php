<?php

declare(strict_types=1);

namespace App\Domain\Website;

use App\Domain\Members\Member;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Web addresses of website pages (charmnetworkglobal.com/about) and blog posts (/blog/my-post).
 * A page address may never hide a platform screen or a member's personal link, and vice versa
 * (UsernamePolicy refuses names already used by pages).
 */
final class Slugs
{
    public const PATTERN = '/^[a-z](?:[a-z0-9]|-(?=[a-z0-9])){1,59}$/';

    public static function suggest(string $title): string
    {
        $slug = Str::slug(Str::limit($title, 60, ''));

        return preg_match('/^[a-z]/', $slug) === 1 ? $slug : 'page-'.$slug;
    }

    /** Null when the page address is free, otherwise why not. */
    public static function pageProblem(string $slug, ?int $ignoreId = null): ?string
    {
        if (preg_match(self::PATTERN, $slug) !== 1) {
            return 'Use 2–60 lowercase letters, numbers, or single hyphens, starting with a letter.';
        }
        if ($slug === SitePage::HOME || in_array($slug, self::systemPaths(), true)) {
            return 'That address is used by the platform. Please choose another.';
        }
        if (Member::query()->where('username', $slug)->exists()) {
            return 'A member uses that address for their personal link. Please choose another.';
        }
        if (SitePage::query()->where('slug', $slug)->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            return 'Another page already uses that address.';
        }

        return null;
    }

    public static function postProblem(string $slug, ?int $ignoreId = null): ?string
    {
        if (preg_match(self::PATTERN, $slug) !== 1) {
            return 'Use 2–60 lowercase letters, numbers, or single hyphens, starting with a letter.';
        }
        if (BlogPost::query()->where('slug', $slug)->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            return 'Another post already uses that address.';
        }

        return null;
    }

    /**
     * First parts of every platform address (/admin, /join, /blog, …).
     *
     * @return list<string>
     */
    public static function systemPaths(): array
    {
        $paths = ['blog', 'storage', 'build', 'icons', 'brand', 'sitemap', 'feed', 'robots'];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $first = explode('/', trim($route->uri(), '/'))[0];
            if ($first !== '' && ! str_contains($first, '{')) {
                $paths[] = strtolower(explode('.', $first)[0]);
            }
        }

        return array_values(array_unique($paths));
    }
}

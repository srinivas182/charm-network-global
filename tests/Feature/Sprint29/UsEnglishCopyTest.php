<?php

use App\Domain\Help\HelpArticle;
use App\Domain\Website\UsEnglishCopy;

it('turns an untouched starter sentence into today\'s wording, Oxford comma included', function () {
    $old = 'Yes. The website, back office, emails and training are available in English and Spanish.';
    $article = HelpArticle::query()->create(['slug' => 'lang', 'topic' => 'account', 'title' => ['en' => 'Languages', 'es' => 'Idiomas'],
        'body' => ['en' => $old, 'es' => 'Sí.'], 'keywords' => ['en' => [], 'es' => []], 'published' => true, 'sort' => 1]);

    app(UsEnglishCopy::class)->apply();

    expect($article->refresh()->body['en'])->toBe('Yes. The website, back office, emails, and training are available in English and Spanish.')
        ->and($article->body['es'])->toBe('Sí.');
});

it('keeps staff edits and only corrects British spellings in visible text', function () {
    $copy = app(UsEnglishCopy::class);

    expect($copy->fix('Our Colour guide is organised by centre.'))->toBe('Our Color guide is organized by center.')
        ->and($copy->fix('<p class="colour-box">Pick a colour</p>'))->toBe('<p class="colour-box">Pick a color</p>')
        ->and($copy->fix('https://example.com/colour-guide'))->toBe('https://example.com/colour-guide')
        ->and($copy->fix('colour'))->toBe('colour') // a single token is a key or slug, not prose
        ->and($copy->fix('Read the dialogue on the disc.'))->toBe('Read the dialogue on the disc.')
        ->and($copy->fix('Monthly instalments are taken first.'))->toBe('Monthly installments are taken first.');
});

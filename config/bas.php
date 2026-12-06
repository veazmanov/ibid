<?php

return [

    // The rotating quote on the home pages (quotes.json, "home": true). Off unless BAS_HOME_QUOTES=true.
    'home_quotes' => (bool) env('BAS_HOME_QUOTES', false),

    // Shown in the footer, on the About page, and to readers whose free use runs out.
    'contact_email' => env('BAS_CONTACT_EMAIL', 'victor@azmanov.net'),

    // Open sign-up, capped: at most this many readers (verified accounts).
    'max_users' => (int) env('BAS_MAX_USERS', 50),

    // Admins can always log in and use the server key without a limit.
    'admin_emails' => array_values(array_filter(array_map(
        fn ($e) => strtolower(trim($e)),
        explode(',', env('BAS_ADMIN_EMAILS', ''))
    ))),

    // Courses marked "restricted" in readings.json open only for admins and
    // the readers listed here; everyone else sees them greyed out.
    // Format: "course=email,email;course=email".
    'course_readers' => collect(explode(';', env('BAS_COURSE_READERS', '')))
        ->filter(fn ($part) => str_contains($part, '='))
        ->mapWithKeys(function ($part) {
            [$course, $emails] = explode('=', $part, 2);

            return [trim($course) => array_values(array_filter(array_map(
                fn ($e) => strtolower(trim($e)), explode(',', $emails)
            )))];
        })
        ->all(),

    'anthropic' => [
        // The owner's key. Each reader gets `free_credit_usd` of use on it, then
        // has to add their own key in Settings (stored encrypted per user).
        // Leave empty to require every reader's own key from the start.
        'server_key' => env('ANTHROPIC_API_KEY'),
        'free_credit_usd' => (float) env('BAS_FREE_CREDIT_USD', 1.00),
        // The model new chats use unless the reader picks another. Each chat
        // keeps the model it started with.
        'model' => env('BAS_MODEL', 'claude-sonnet-5-5'),
        // low | medium | high | xhigh | max. Grading an answer against a whole
        // text is judgement-heavy, so default above the model's own `medium`.
        'effort' => env('BAS_EFFORT', 'high'),
        'max_tokens' => (int) env('BAS_MAX_TOKENS', 16000),

        // The models readers can choose, cheapest first. Prices are USD per
        // million tokens (list prices), for metering the free credit;
        // `question_estimate` is the typical cost of one question (one reply
        // from Ibid), averaged over real turns on Opus and scaled by price.
        // The first question of a chat costs more (it caches the text).
        'models' => [
            'claude-sonnet-5-5' => [
                'blurb' => 'Fast and careful. Good for most readings.',
                'question_estimate' => 0.06,
                'prices' => ['input' => 2.00, 'output' => 10.00, 'cache_write_5m' => 2.50, 'cache_write_1h' => 4.00, 'cache_read' => 0.10],
            ],
            'claude-opus-5-5' => [
                'blurb' => "Anthropic's most capable model: slower, and about twice the price.",
                'question_estimate' => 0.13,
                'prices' => ['input' => 4.00, 'output' => 20.00, 'cache_write_5m' => 5.00, 'cache_write_1h' => 8.00, 'cache_read' => 0.20],
            ],
        ],
    ],

    // Where the page-numbered transcriptions and readings.json live.
    // readings.json (public metadata) lives here; the transcriptions are
    // copyrighted and come from a separate private repository, cloned into
    // texts_path (see readme).
    'readings_path' => resource_path('readings'),
    'texts_path' => env('BAS_TEXTS_PATH', resource_path('readings/texts')),
];

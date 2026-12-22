<?php

return [

    // The rotating quote on the home pages (quotes.json, "home": true). Off unless BAS_HOME_QUOTES=true.
    'home_quotes' => (bool) env('BAS_HOME_QUOTES', false),

    // The landing page tagline, "Your scrupulous …": the first is shown at first, then they take turns.
    'tagline_roles' => [
        'research assistant',
        'philosophy tutor',
    ],

    // Shown in the footer, on the About page, and to readers whose free use runs out.
    'contact_email' => env('BAS_CONTACT_EMAIL', 'vic@vjbe.net'),

    // Open sign-up, capped: at most this many readers (verified accounts).
    'max_users' => (int) env('BAS_MAX_USERS', 50),

    // Admins can always log in and use the server key without a limit.
    'admin_emails' => array_values(array_filter(array_map(
        fn ($e) => strtolower(trim($e)),
        explode(',', env('BAS_ADMIN_EMAILS', ''))
    ))),

    // Old list of readers per restricted course, imported once into the
    // database by the course_access migration. Access is now set on /access.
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
        // from Ibid), averaged over real replies on each model.
        // The first question of a chat costs more (it caches the text).
        // Typical output of one reply, thinking included, in tokens: the mean
        // of real replies on the server, for the cost shown before sending.
        'typical_output' => ['ask' => 1600, 'aside' => 1600, 'quiz' => 1300, 'find' => 1500],
        'models' => [
            'claude-sonnet-5-5' => [
                'blurb' => 'Fast and careful. Good for most readings.',
                'question_estimate' => 0.07,
                'prices' => ['input' => 2.00, 'output' => 10.00, 'cache_write_5m' => 2.50, 'cache_write_1h' => 4.00, 'cache_read' => 0.10],
            ],
            'claude-opus-5-5' => [
                'blurb' => "Anthropic's most capable model: slower, and about twice the price.",
                'question_estimate' => 0.14,
                'prices' => ['input' => 4.00, 'output' => 20.00, 'cache_write_5m' => 5.00, 'cache_write_1h' => 8.00, 'cache_read' => 0.20],
            ],
        ],

        // "Find": a small model that only picks out the passages, no commentary.
        // Haiku's prices double past 100K prompt tokens (times five), see Pricing.
        'find_model' => env('BAS_FIND_MODEL', 'claude-haiku-5-5'),
        'find_effort' => env('BAS_FIND_EFFORT', 'medium'),
        'find_prices' => ['input' => 0.10, 'output' => 0.50, 'cache_write_5m' => 0.125, 'cache_write_1h' => 0.20, 'cache_read' => 0.01, 'long_context' => ['above' => 100000, 'times' => 5]],
    ],

    // Where the page-numbered transcriptions and readings.json live.
    // readings.json (public metadata) lives here; the transcriptions are
    // copyrighted and come from a separate private repository, cloned into
    // texts_path (see readme).
    'readings_path' => resource_path('readings'),
    'texts_path' => env('BAS_TEXTS_PATH', resource_path('readings/texts')),

    // Plain Old Text's built articles folder (index.json, collections.json,
    // <slug>/main.md), shared on the server: public-domain texts for the
    // collections in readings.json that have "catalogue". Unset: none.
    'catalogue_path' => env('BAS_CATALOGUE_PATH'),

    // Stacks (stacks.vjbe.net), Victor's reference manager: its
    // transcriptions are copied in as private texts of ONE reader, the
    // owner, and of no one else (App\Readings\StacksSync). Unset: off.
    'stacks' => [
        'url' => env('BAS_STACKS_URL', 'https://stacks.vjbe.net'),
        'token' => env('BAS_STACKS_TOKEN'),
        'owner' => env('BAS_STACKS_OWNER'),
    ],

    // Readers see costs in euros. Anthropic bills in dollars: the European
    // Central Bank's rate of 11 December 2026, updated by hand.
    'usd_per_eur' => (float) env('BAS_USD_PER_EUR', 1.0820),

    // A rough data-centre footprint for each reply (App\Bas\Footprint), shown
    // under answers. Sources and method on the About page.
    'footprint' => [
        'wh_per_output_token' => 0.0005,
        'wh_per_output_token_low' => 0.0001,
        'wh_per_output_token_high' => 0.002,
        'co2_g_per_wh' => 0.26,   // Dutch grid, 2025 average about 0.26 kg CO2 per kWh (Electricity Maps)
        'water_ml_per_wh' => 1.08, // Google: 0.26 mL per 0.24 Wh Gemini prompt
    ],
];

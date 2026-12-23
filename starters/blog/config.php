<?php

// Site settings. No secrets here: those go in ../.env.php (never committed).
return [
    'name'             => 'Small notes',   // the blog's name on its pages is under Pages → Site details
    'base_url'         => 'https://example.com',
    'languages'        => ['en'],          // each language needs its own content/…/<language>.json files
    'default_language' => 'en',
    'prefix_default'   => false,

    // Search engines and social sharing. Every key is optional.
    'seo' => [
        'title_pattern'   => '{page} | {site}',
        'social_tags'     => true,
        'structured_data' => true,
    ],
];

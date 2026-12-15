<?php

// Which pages may call this API from a browser, and which response headers the browser
// is allowed to read. X-Total-Count carries "how many rows match" for the paged lists, so
// the site can show "24 services" without downloading every row.
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['*'],   // the site is public; the API still decides what data is returned
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['X-Total-Count'],
    'max_age' => 3600,
    'supports_credentials' => false,
];

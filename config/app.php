<?php

return [
    'max_image_bytes' => 4 * 1024 * 1024,
    'max_image_pixels' => 6000000,
    'log_errors' => true,
    'log_max_bytes' => 512 * 1024,
    'log_max_files' => 3,
    // حدّد عناوين البروكسي الموثوقة (IP أو CIDR) فقط إذا كان الموقع خلف Cloudflare أو وسيط معكوس.
    'trusted_proxies' => [],
    'max_search_length' => 150,
    'max_search_page' => 500,
    'search_rate_limit' => [
        'enabled' => true,
        'window_seconds' => 60,
        'max_requests' => 90,
    ],
];

<?php

return [
    // Requests slower than this (ms) are written to the performance log.
    'slow_request_ms' => (int) env('LOG_SLOW_REQUEST_MS', 1500),

    // Single queries slower than this (ms) are written to the performance log (SQL only, no bindings).
    'slow_query_ms' => (int) env('LOG_SLOW_QUERY_MS', 300),

    // A request running more queries than this is flagged (typical N+1 symptom).
    'query_count_warning' => (int) env('LOG_QUERY_COUNT_WARNING', 120),
];

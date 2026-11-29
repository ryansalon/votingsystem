<?php

return [
    'hmac_secret' => env('BALLOT_HMAC_SECRET'),
    'timestamp_bucket_minutes' => max(1, (int) env('BALLOT_TIMESTAMP_BUCKET', 5)),
    'tally_cache_active_seconds' => max(0, (int) env('TALLY_CACHE_ACTIVE_TTL', 5)),
    'tally_cache_closed_seconds' => max(0, (int) env('TALLY_CACHE_CLOSED_TTL', 300)),
    'ballot_cache_seconds' => max(0, (int) env('BALLOT_CACHE_TTL', 60)),
    'allow_student_signup' => filter_var(env('VOTING_ALLOW_SIGNUP', true), FILTER_VALIDATE_BOOL),
];

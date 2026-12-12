<?php

return [
    'slow_step' => (float) env('HOTEL_SLOW_STEP', 0),
    'email_seconds' => (float) env('HOTEL_EMAIL_SECONDS', 0),
    'read_your_writes_seconds' => (int) env('HOTEL_READ_YOUR_WRITES_SECONDS', 5),
    'crash_before_mark' => (bool) env('HOTEL_CRASH_BEFORE_MARK', false),
    'crash_after_charge' => (bool) env('HOTEL_CRASH_AFTER_CHARGE', false),
];

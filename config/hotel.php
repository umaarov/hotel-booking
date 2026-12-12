<?php

return [
    'slow_step' => (float) env('HOTEL_SLOW_STEP', 0),
    'email_seconds' => (float) env('HOTEL_EMAIL_SECONDS', 0),
    'queue_capacity' => (int) env('HOTEL_QUEUE_CAPACITY', 10),
];

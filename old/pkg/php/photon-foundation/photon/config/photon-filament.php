<?php

return [
    'projection_retry' => [
        'max_attempts' => 5,
        'delay_us' => 200000, // 200ms
    ],
    'read_your_writes' => [
        'max_attempts' => 5,
        'delay_us' => 200000, // 200ms
    ],
];

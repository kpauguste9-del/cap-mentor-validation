<?php
return [
    'enabled' => env('CAP_EEF_ENABLED', false),
    'top_k' => 5,
    'min_score' => 0.7,
    'folder' => base_path('EEF'),
];

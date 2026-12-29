<?php

return [
    'provider' => env('LOCAL_GRID_PROVIDER', 'dataforseo'),
    'live' => env('LOCAL_GRID_LIVE', false),
    'daily_points' => (int) env('LOCAL_GRID_DAILY_POINTS', 100),
];

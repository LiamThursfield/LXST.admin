<?php

/*
|--------------------------------------------------------------------------
| Error Page Language Lines
|--------------------------------------------------------------------------
|
| The wording of the error pages (App\Support\ErrorPages), by HTTP status. Statuses
| without their own wording use 'client' (4xx) or 'server' (5xx).
|
*/

return [
    'actions' => [
        'back' => 'Go back',
        'dashboard' => 'Back to the dashboard',
        'home' => 'Go to the home page',
    ],

    '401' => [
        'title' => 'Sign in needed',
        'description' => 'You need to be signed in to see this page.',
    ],
    '402' => [
        'title' => 'Payment needed',
        'description' => 'This needs a payment before it can be used.',
    ],
    '403' => [
        'title' => 'No access',
        'description' => 'You don\'t have permission to see this page. If you think you should, ask an administrator.',
    ],
    '404' => [
        'title' => 'Page not found',
        'description' => 'This page doesn\'t exist, or it may have been moved or deleted. Check the address, or go back and try again.',
    ],
    '405' => [
        'title' => 'Not allowed',
        'description' => 'This page can\'t be used that way.',
    ],
    '410' => [
        'title' => 'No longer available',
        'description' => 'This page has been removed and won\'t be back.',
    ],
    '413' => [
        'title' => 'Too large',
        'description' => 'What you sent is too large. Try a smaller file.',
    ],
    '419' => [
        'message' => 'The page expired. Please try again.',
    ],
    '429' => [
        'title' => 'Too many requests',
        'description' => 'You\'ve made a lot of requests in a short time. Wait a minute, then try again.',
    ],
    '500' => [
        'title' => 'Something went wrong',
        'description' => 'There was a problem on our side and we\'ve been told about it. Please try again in a moment.',
    ],
    '503' => [
        'title' => 'Temporarily unavailable',
        'description' => 'This site is unavailable right now. Please try again later.',
    ],

    'client' => [
        'title' => 'Something isn\'t right',
        'description' => 'This request couldn\'t be completed. Go back and try again.',
    ],
    'server' => [
        'title' => 'Something went wrong',
        'description' => 'There was a problem on our side. Please try again in a moment.',
    ],
];

<?php

return [
    'too_many_title' => 'Please wait a moment',
    'too_many_text' => '{1} You tried this too many times in a short while. Please try again in about 1 minute.|[2,*] You tried this too many times in a short while. Please try again in about :minutes minutes.',
    'back' => 'Go back',
    'home' => 'Home',
    'reload' => 'Reload the page',
    'pages' => [
        401 => ['title' => 'Sign-in required', 'text' => 'Sign in to see this page.'],
        403 => ['title' => 'Access denied', 'text' => 'You are not allowed to see this page.'],
        404 => ['title' => 'Page not found', 'text' => 'This page does not exist or has moved.'],
        405 => ['title' => 'Action not possible', 'text' => 'This action is not possible from this page.'],
        419 => ['title' => 'Page expired', 'text' => 'The page stayed open too long. Reload it and try again.'],
        500 => ['title' => 'Something went wrong', 'text' => 'A problem occurred on our side. Please try again in a moment.'],
        503 => ['title' => 'Maintenance in progress', 'text' => 'The site is being updated. Please come back in a few minutes.'],
    ],
];

<?php

return [
    'too_many_title' => 'Please wait a moment',
    'too_many_text' => '{1} You tried this too many times in a short while. Please try again in about 1 minute.|[2,*] You tried this too many times in a short while. Please try again in about :minutes minutes.',
    'back' => 'Go back',
    'home' => 'Home',
    'reload' => 'Reload the page',
    'pages' => [
        401 => ['title' => 'Please sign in', 'text' => 'This page is for members. Sign in and you’ll be right there.'],
        403 => ['title' => 'This door is closed', 'text' => 'You don’t have access to this page. If that’s a mistake, whoever runs the space can add you.'],
        404 => ['title' => 'We can’t find that page', 'text' => 'The link may be old or mistyped. Your numbers haven’t moved.'],
        405 => ['title' => 'That can’t be done from here', 'text' => 'This action isn’t possible from this page. Go back and try again.'],
        419 => ['title' => 'This page took too long a break', 'text' => 'It was open for quite a while. Reload it and try again: nothing was half-saved.'],
        500 => ['title' => 'Something jammed on our side', 'text' => 'It’s not you. Try again in a moment; if it keeps happening, drop us a line.'],
        503 => ['title' => 'Tidying up the house', 'text' => 'The site is being updated. Come back in a few minutes.'],
    ],
];

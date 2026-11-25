<?php

return [
    'greeting' => 'Hello :name,',
    'salutation' => 'The MyBudgetWay team',
    'verify' => [
        'subject' => 'Confirm your email address',
        'intro' => 'Thanks for joining MyBudgetWay. Confirm your email address to open your budget.',
        'action' => 'Confirm my email',
        'expires' => 'This link expires in :minutes minutes.',
        'ignore' => 'If you did not create an account, you can ignore this email.',
    ],
    'reset' => [
        'subject' => 'Reset your password',
        'intro' => 'We received a request to reset the password of your account.',
        'action' => 'Choose a new password',
        'expires' => 'This link expires in :minutes minutes.',
        'ignore' => 'If you did not ask for this, no action is needed: your password stays the same.',
    ],
    'invitation' => [
        'subject' => ':name invites you to MyBudgetWay',
        'heading' => 'Join “:workspace”',
        'intro' => ':name invites you to share the budget “:workspace” on MyBudgetWay.',
        'expires' => 'The invitation is valid for :days days.',
        'action' => 'Accept the invitation',
        'ignore' => 'If you were not expecting this invitation, you can ignore this email.',
    ],
];

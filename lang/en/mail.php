<?php

return [
    'footer' => 'You receive this message because this address is linked to a MyBudgetWay account or invitation.',
    'footer_support' => 'A question? Write to us:',
    'open_app' => 'Open the app',
    'deleted' => [
        'subject' => 'Your account will be deleted on :date',
        'intro' => 'Your account is disabled. You can restore it until :date.',
        'after' => 'After that date, your personal data and your spaces are erased for good.',
        'action' => 'Restore my account',
        'ignore' => 'If you did not ask for this deletion, restore your account and change your password.',
    ],
    'restored' => [
        'subject' => 'Your account is restored',
        'intro' => 'Your account and your spaces are available again.',
        'action' => 'Log in',
        'ignore' => 'If it was not you, change your password right away.',
    ],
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

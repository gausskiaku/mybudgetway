<?php

return [
    'restore' => [
        'title' => 'Restore my account',
        'text' => 'The account :email was deleted. It can be restored, with its spaces, until :date.',
        'action' => 'Restore my account',
        'keep_deleted' => 'No, keep it deleted',
        'nothing' => 'No account to restore with this link.',
        'done' => 'Account restored. Log in.',
        'register' => 'This address has an account being deleted. Log in to restore it.',
    ],
    'deleted' => 'Your account was deleted. Thank you for using MyBudgetWay.',
    'export' => [
        'title' => 'Export my data',
        'text' => 'Download everything you can see (profile, plans, transactions, goals) as an Excel file.',
        'action' => 'Download my data',
        'profile' => 'Profile',
        'created' => 'Account created',
        'plan' => 'Plan',
    ],
    'delete' => [
        'dialog' => 'Your account is disabled right away and you are logged out. You can restore it for :days days. After that, everything is erased for good.',
        'title' => 'Delete my account',
        'text' => 'You leave every shared space. Spaces where you are alone are erased after :days days. During these :days days you can restore everything by logging in again.',
        'confirm' => 'I understand that my account will be deleted.',
        'action' => 'Delete my account',
        'transfer_link' => 'Transfer the ownership of “:name”',
    ],
    'errors' => [
        'transfer_first' => 'You own shared spaces (:names). Transfer their ownership or remove the other members first.',
    ],
    'activity' => [
        'title' => 'Activity log',
        'subtitle' => 'Who changed what, and when. Field names only: amounts and descriptions are never logged.',
        'empty' => 'No activity yet.',
        'system' => 'System',
    ],
];

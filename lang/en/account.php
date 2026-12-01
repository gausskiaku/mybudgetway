<?php

return [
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
        'text' => 'You leave every shared space. Spaces where you are alone are erased after :days days. This cannot be undone afterwards.',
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

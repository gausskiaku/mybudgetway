<?php

return [
    'greeting' => 'Bonjour :name,',
    'salutation' => 'L’équipe MyBudgetWay',
    'verify' => [
        'subject' => 'Confirmez votre adresse courriel',
        'intro' => 'Merci de rejoindre MyBudgetWay. Confirmez votre adresse courriel pour ouvrir votre budget.',
        'action' => 'Confirmer mon courriel',
        'expires' => 'Ce lien expire dans :minutes minutes.',
        'ignore' => 'Si vous n’avez pas créé de compte, ignorez ce courriel.',
    ],
    'reset' => [
        'subject' => 'Réinitialisez votre mot de passe',
        'intro' => 'Nous avons reçu une demande de réinitialisation du mot de passe de votre compte.',
        'action' => 'Choisir un nouveau mot de passe',
        'expires' => 'Ce lien expire dans :minutes minutes.',
        'ignore' => 'Si vous n’avez rien demandé, aucune action n’est nécessaire : votre mot de passe reste le même.',
    ],
    'invitation' => [
        'subject' => ':name vous invite sur MyBudgetWay',
        'heading' => 'Rejoignez « :workspace »',
        'intro' => ':name vous invite à partager le budget « :workspace » sur MyBudgetWay.',
        'expires' => 'L’invitation est valable :days jours.',
        'action' => 'Accepter l’invitation',
        'ignore' => 'Si vous n’attendiez pas cette invitation, ignorez ce courriel.',
    ],
];

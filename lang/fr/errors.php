<?php

return [
    'too_many_title' => 'Un petit moment, s’il vous plaît',
    'too_many_text' => '{1} Vous avez fait cette action trop de fois en peu de temps. Réessayez dans environ 1 minute.|[2,*] Vous avez fait cette action trop de fois en peu de temps. Réessayez dans environ :minutes minutes.',
    'back' => 'Revenir',
    'home' => 'Accueil',
    'reload' => 'Recharger la page',
    'pages' => [
        401 => ['title' => 'Connexion requise', 'text' => 'Connectez-vous pour accéder à cette page.'],
        403 => ['title' => 'Accès refusé', 'text' => 'Vous n’avez pas l’autorisation de voir cette page.'],
        404 => ['title' => 'Page introuvable', 'text' => 'Cette page n’existe pas ou a été déplacée.'],
        405 => ['title' => 'Action impossible', 'text' => 'Cette action n’est pas possible depuis cette page.'],
        419 => ['title' => 'Page expirée', 'text' => 'La page est restée ouverte trop longtemps. Rechargez-la et réessayez.'],
        500 => ['title' => 'Une erreur est survenue', 'text' => 'Un problème est survenu de notre côté. Réessayez dans un instant.'],
        503 => ['title' => 'Maintenance en cours', 'text' => 'Le site est en cours de mise à jour. Revenez dans quelques minutes.'],
    ],
];

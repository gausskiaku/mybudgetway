<?php

return [
    'too_many_title' => 'Un petit moment, s’il vous plaît',
    'too_many_text' => '{1} Vous avez fait cette action trop de fois en peu de temps. Réessayez dans environ 1 minute.|[2,*] Vous avez fait cette action trop de fois en peu de temps. Réessayez dans environ :minutes minutes.',
    'back' => 'Revenir',
    'home' => 'Accueil',
    'reload' => 'Recharger la page',
    'pages' => [
        401 => ['title' => 'Il faut vous connecter', 'text' => 'Cette page est réservée aux membres. Connectez-vous et vous y serez tout de suite.'],
        403 => ['title' => 'Cette porte est fermée', 'text' => 'Vous n’avez pas accès à cette page. Si c’est une erreur, la personne qui gère l’espace peut vous ajouter.'],
        404 => ['title' => 'On ne trouve pas cette page', 'text' => 'Le lien est peut-être ancien ou mal recopié. Vos chiffres, eux, n’ont pas bougé.'],
        405 => ['title' => 'Ça ne se fait pas d’ici', 'text' => 'Cette action n’est pas possible depuis cette page. Revenez en arrière et réessayez.'],
        419 => ['title' => 'La page a fait une pause trop longue', 'text' => 'Elle est restée ouverte un bon moment. Rechargez-la, puis recommencez : rien n’a été enregistré à moitié.'],
        500 => ['title' => 'Quelque chose a coincé de notre côté', 'text' => 'Ce n’est pas vous. Réessayez dans un instant ; si ça persiste, écrivez-nous.'],
        503 => ['title' => 'On range un peu la maison', 'text' => 'Le site est en cours de mise à jour. Revenez dans quelques minutes.'],
    ],
];

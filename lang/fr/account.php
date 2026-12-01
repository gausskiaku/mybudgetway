<?php

return [
    'restore' => [
        'title' => 'Restaurer mon compte',
        'text' => 'Le compte :email a été supprimé. Il peut être restauré, avec ses espaces, jusqu’au :date.',
        'action' => 'Restaurer mon compte',
        'keep_deleted' => 'Non, garder le compte supprimé',
        'nothing' => 'Aucun compte à restaurer avec ce lien.',
        'done' => 'Compte restauré. Connectez-vous.',
        'register' => 'Cette adresse a un compte en cours de suppression. Connectez-vous pour le restaurer.',
    ],
    'deleted' => 'Votre compte a été supprimé. Merci d’avoir utilisé MyBudgetWay.',
    'export' => [
        'title' => 'Exporter mes données',
        'text' => 'Téléchargez tout ce que vous pouvez voir (profil, plans, transactions, objectifs) dans un fichier Excel.',
        'action' => 'Télécharger mes données',
        'profile' => 'Profil',
        'created' => 'Compte créé le',
        'plan' => 'Plan',
    ],
    'delete' => [
        'dialog' => 'Votre compte est désactivé tout de suite et vous êtes déconnecté. Vous pouvez le restaurer pendant :days jours. Ensuite, tout est effacé définitivement.',
        'title' => 'Supprimer mon compte',
        'text' => 'Vous quittez tous les espaces partagés. Les espaces où vous êtes seul sont effacés après :days jours. Pendant ces :days jours, vous pouvez tout restaurer en vous reconnectant.',
        'confirm' => 'Je comprends que mon compte sera supprimé.',
        'action' => 'Supprimer mon compte',
        'transfer_link' => 'Transférer la propriété de « :name »',
    ],
    'errors' => [
        'transfer_first' => 'Vous êtes propriétaire d’espaces partagés (:names). Transférez-en la propriété ou retirez d’abord les autres membres.',
    ],
    'activity' => [
        'title' => 'Journal d’activité',
        'subtitle' => 'Qui a changé quoi, et quand. Noms de champs seulement : les montants et descriptions ne sont jamais journalisés.',
        'empty' => 'Aucune activité pour l’instant.',
        'system' => 'Système',
    ],
];

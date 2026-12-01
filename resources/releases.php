<?php

/*
| Written versions of the site, newest first. Nothing to do for an ordinary change:
| each deployment gets the next number and the titles of its commits by itself
| (App\Modules\Platform\Versions). Add an entry here for a big version (1.5.0...).
*/
return [
    [
        'version' => '1.4.0',
        'date' => '2026-12-01',
        'fr' => [
            'Page Admin > Versions : version en ligne, nouveautés, historique des mises en ligne.',
            'Contrôle du site avant tout envoi, bibliothèques PHP inchangées non renvoyées au serveur.',
        ],
        'en' => [
            'Admin > Versions page: live version, what is new, deployment history.',
            'The site is checked before anything is uploaded; unchanged PHP libraries are not unpacked again.',
        ],
    ],
    [
        'version' => '1.3.0',
        'date' => '2026-12-01',
        'fr' => [
            'Planification : postes à glisser-déposer, sous-postes, recherche sur mobile.',
            'Objectifs, jour de paie, dépenses fixes « pas payé », ristournes.',
            'Complet à 100 %, dépassé en rouge vif.',
            'Courriels à la marque, invitations, compte supprimé restaurable 30 jours.',
            'Guide d’utilisation avec captures.',
            'Admin : réponses aux messages, alertes d’erreur, textes modifiables.',
            'Sauvegarde de la base avant chaque migration.',
        ],
        'en' => [
            'Planning: drag-and-drop lines, sub-lines, search on phones.',
            'Goals, pay day, fixed expenses marked “not paid”, savings circles.',
            'Complete at 100 %, over budget in bright red.',
            'Branded emails, invitations, deleted accounts restorable for 30 days.',
            'User guide with pictures.',
            'Admin: replies to messages, error alerts, editable texts.',
            'Database backup before every migration.',
        ],
    ],
    [
        'version' => '1.2.0',
        'date' => '2026-11-26',
        'fr' => [
            'Dettes, patrimoine, rapprochement bancaire, partage du foyer.',
            'Franc congolais, pages d’erreur propres, catégories sur mobile.',
        ],
        'en' => [
            'Debts, net worth, bank reconciliation, household split.',
            'Congolese franc, clean error pages, categories on phones.',
        ],
    ],
    [
        'version' => '1.1.0',
        'date' => '2026-11-25',
        'fr' => [
            'Dépenses annuelles étalées, taux de change automatiques, statistiques admin.',
            'Formulaire de contact, mise en ligne automatique.',
        ],
        'en' => [
            'Yearly bills spread over the year, automatic exchange rates, admin statistics.',
            'Contact form, automatic deployment.',
        ],
    ],
    [
        'version' => '1.0.0',
        'date' => '2026-11-24',
        'fr' => [
            'Première version : budget, transactions, objectifs, simulations, espaces partagés, réglages admin.',
        ],
        'en' => [
            'First version: budget, transactions, goals, what-ifs, shared spaces, admin settings.',
        ],
    ],
];

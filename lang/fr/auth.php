<?php

return [
    'failed' => 'Ce courriel et ce mot de passe ne vont pas ensemble. Vérifiez l’un et l’autre, puis réessayez.',
    'password' => 'Le mot de passe fourni est incorrect.',
    'throttle' => 'Trop de tentatives. Réessayez dans environ :minutes min.',

    'suspended' => 'Ce compte est suspendu. Contactez le support si vous pensez qu’il s’agit d’une erreur.',
    'suspended_with' => 'Ce compte est suspendu. S’il s’agit d’une erreur, écrivez à :email.',
    'suspended_no_email' => 'Ce compte est suspendu. S’il s’agit d’une erreur, contactez la personne qui gère ce service.',
    'registration_blocked' => 'Nous n’avons pas pu créer le compte. Patientez quelques secondes puis réessayez.',

    'name' => 'Nom',
    'email' => 'Adresse courriel',
    'password_field' => 'Mot de passe',
    'password_confirmation' => 'Confirmer le mot de passe',
    'new_password' => 'Nouveau mot de passe',
    'password_hint' => 'Au moins :min caractères, avec des lettres et des chiffres.',
    'remember' => 'Se souvenir de moi',
    'honeypot_label' => 'Laissez ce champ vide',

    'google' => [
        'continue' => 'Continuer avec Google',
        'or' => 'ou',
        'cancelled' => 'Connexion avec Google annulée.',
        'failed' => 'La connexion avec Google n’a pas abouti. Réessayez dans un instant.',
        'unverified' => 'Google n’a pas confirmé cette adresse courriel. Utilisez une autre méthode de connexion.',
        'registration_closed' => 'Aucun compte n’existe avec cette adresse Google et les inscriptions sont fermées pour le moment.',
    ],

    'login_title' => 'Content de vous revoir',
    'login_subtitle' => 'Votre carnet vous attend là où vous l’avez laissé.',
    'login_action' => 'Se connecter',
    'login_link' => 'Se connecter',
    'logout' => 'Se déconnecter',
    'no_account' => 'Pas encore de compte ?',
    'have_account' => 'Vous avez déjà un compte ?',
    'forgot_link' => 'Mot de passe oublié ?',
    'back_to_login' => 'Retour à la connexion',

    'register_title' => 'Ouvrons votre carnet',
    'register_subtitle' => 'Un nom, un courriel, un mot de passe. Le reste se fait à votre rythme.',
    'register_action' => 'Créer mon compte',
    'register_link' => 'Créer un compte',
    'privacy_note' => 'Pas de publicité, pas de pistage, pas de connexion à votre banque. Vos chiffres restent chez vous.',

    'forgot_title' => 'Réinitialiser le mot de passe',
    'forgot_subtitle' => 'Indiquez votre courriel : on vous envoie un lien pour en choisir un nouveau.',
    'forgot_action' => 'Envoyer le lien',
    'reset_title' => 'Choisissez un nouveau mot de passe',
    'reset_action' => 'Enregistrer le nouveau mot de passe',

    'verify_title' => 'Un petit détour par votre boîte courriel',
    'verify_intro' => 'Nous avons envoyé un lien de confirmation à :email.',
    'verify_step1' => 'Ouvrez le courriel de MyBudgetWay.',
    'verify_step2' => 'Cliquez sur « Confirmer mon courriel ».',
    'verify_step3' => 'Vous arrivez dans votre budget personnel, prêt à planifier.',
    'verify_sent' => 'Un nouveau lien a été envoyé. L’ancien ne fonctionne plus.',
    'verify_mail_failed' => 'Nous n’avons pas pu envoyer le courriel pour le moment. Votre compte est bien créé : réessayez « Envoyer un nouveau lien » dans quelques minutes. Si le problème persiste, contactez le support.',
    'verify_resend' => 'Envoyer un nouveau lien',
    'verified' => 'C’est confirmé. Bienvenue chez vous !',

    'confirm_title' => 'Confirmez votre mot de passe',
    'confirm_subtitle' => 'Par prudence, on vous redemande votre mot de passe avant de continuer.',

    'two_factor_title' => 'Vérification en deux étapes',
    'two_factor_code_help' => 'Saisissez le code à 6 chiffres de votre application d’authentification.',
    'two_factor_recovery_help' => 'Saisissez l’un de vos codes de récupération.',
    'two_factor_code' => 'Code',
    'two_factor_recovery_code' => 'Code de récupération',
    'two_factor_use_recovery' => 'Utiliser un code de récupération',
    'two_factor_use_code' => 'Utiliser un code d’authentification',

    // Side panel of the sign-in pages (large screens).
    'aside' => [
        'eyebrow' => 'Le carnet de comptes de la maison',
        'quote' => '« Un budget, ce n’est pas se priver. C’est décider à l’avance de ce qui compte. »',
        'note' => 'MyBudgetWay est né d’un vieux tableur de famille, tenu mois après mois. On en a gardé l’esprit et retiré les maux de tête.',
        'one' => 'Le mois prochain commence là où celui-ci finit',
        'two' => 'Un budget à deux, sans se marcher dessus',
        'three' => 'Aucune connexion bancaire, jamais',
    ],
];

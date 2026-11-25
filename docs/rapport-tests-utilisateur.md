# Rapport de tests utilisateur MyBudgetWay (24/11/2026)

Tests faits dans le navigateur à taille téléphone (375×812), avec des comptes inventés : Camille (budget perso), Léa et Noah (couple, espace « Foyer Martin-Diallo »), Inès (espace « Famille Okafor »), avec Noah et Camille invités. Je n'ai modifié aucun code.

## Critique / Majeur

1. **Un simple membre écrit dans le budget personnel d'un autre membre (confidentialité).** Reproduction : Léa (propriétaire) crée un foyer et invite Noah comme *Membre*. Connecté en tant que Noah : Foyer > Montants personnels > Qui = Léa > Lier, puis montant 300. Résultat : un revenu « Allowance (Foyer …) » de 300 apparaît dans l'espace **personnel** de Léa, sans son accord ni notification.
2. **Lien montant personnel sans conversion de devise.** Le foyer est en EUR et l'espace personnel de Léa en CAD (valeur par défaut). Les 300 € deviennent 300 $ sans conversion ni avertissement.
3. **L'onboarding ne planifie les dépenses que sur 2 mois, alors que le salaire est récurrent sur 12 mois.** Reproduction : nouveau compte > « Commencer » > saisir un salaire mensuel et des dépenses > « Voir ma projection ». Novembre et décembre ont des dépenses. À partir de janvier, il y a 0 € de dépenses mais toujours 2 800 € de revenu. La projection, le graphique et les simulations deviennent très optimistes (+14 893 € sur 12 mois dans le scénario).
4. **« Prévu ou réel / Pourquoi » : les éléments ne s'additionnent pas à l'écart, malgré la mention « s'additionnent exactement ».** Seules les 4 à 6 premières lignes sont affichées. Exemple : −2 800 + 900 + 150 + 80 + 69,50 = −1 600,50, alors que l'écart affiché est de −1 380,90.
5. **Un récurrent s'ajoute à la ligne déjà planifiée et compte le loyer deux fois.** Reproduction : onboarding Logement 900, puis Récurrents > Dépense Logement « Loyer » 900. En décembre, Logement vaut 900 + 900, sans aucun avertissement.

## Moyen

6. **Les catégories par défaut restent dans la langue de l'inscription.** Elles sont créées en anglais (Housing, Groceries…) et restent en anglais après le passage en français, y compris pour un membre francophone du foyer.
7. **La devise n'est pas demandée à l'inscription ni à l'onboarding.** Le CAD est imposé par défaut et affiché « $ », ce qui le rend ambigu avec l'USD.
8. **« Créer un espace » refuse un solde d'ouverture « -250,00 »** (« doit être un nombre »), alors que l'onboarding accepte « 1 500,00 ».
9. **Le libellé « En avance sur le plan » est trompeur en cours de mois.** Le budget non dépensé est compté comme une avance (+1 269 €), alors que la fin de mois projetée est 155,90 € sous le plan. La planification affiche aussi deux chiffres proches et déroutants (« Fin de mois projetée » et « Solde prévu »).
10. **Rapports : le statut par catégorie est calculé sur toute la période.** Loisirs à 105 % du mois s'affiche « Normal » sur un rapport de novembre à décembre. Dans le tableau, décembre a un solde réel « — » à l'écran mais 3 693,60 dans le CSV.
11. **Le journal d'activité est technique et illisible** (« planentry.created » suivi d'une liste de champs, en anglais, heures UTC, sans pagination ni regroupement).
12. **Limite d'inscription d'environ 5 comptes par heure et par IP.** Une famille qui s'inscrit depuis le même réseau est bloquée. Le message est donné en secondes : « try again in 2968 seconds ».
13. **Page Simulation sur mobile : la carte « Ce qui arriverait » déborde à droite.** La colonne « Solde fin (scénario) » est coupée.
14. **Modèles d'import non adaptés à l'espace** : « Transport » au lieu de « Transportation », membre « Alex » qui n'existe pas, mois de 2026-01 avant le début de l'espace.

## Mineur / UX

15. Accessibilité : dans l'ajout rapide, les boutons radio de catégorie ont un identifiant technique (ULID) comme nom accessible. Le champ piège anti-robot « Leave this field empty » est lu par les lecteurs d'écran.
16. L'option « Qui : Partagé » est proposée, et choisie par défaut dans les récurrents, dans un espace **personnel**.
17. L'aperçu « = 330,50 € » de l'ajout rapide reste affiché alors que la saisie est invalide.
18. La vue annuelle s'ouvre sur janvier (mois antérieurs au début de l'espace) et il faut défiler sur 10 colonnes. Le bouton « Enregistrer les changements » est toujours visible et masque des lignes.
19. « Copier le plan d'octobre 2026 » est proposé alors que l'espace commence en novembre.
20. Le bandeau « Le solde devrait devenir négatif … (2 106,90 €) » affiche le montant sans signe moins.
21. Choisir un modèle de simulation (« Une augmentation ») ne pré-remplit pas le nom.
22. La page d'invitation n'indique pas qui invite. Le lien « Créer un compte » ne pré-remplit pas l'e-mail. Une fois connecté, le texte dit encore « Connectez-vous ou créez un compte ».
23. La langue choisie est perdue à la déconnexion (la page de connexion repasse en anglais).
24. Les « Changements du plan » de l'aperçu affichent des doublons (« … a modifié le plan de décembre » répété).
25. Le PDF d'export pèse 880 Ko pour 2 mois.
26. Quand la modification du plan est désactivée pour les membres, toucher une ligne ne fait rien, sans explication (le serveur refuse bien, avec 403).

## Ce qui fonctionne bien

Inscription et vérification d'e-mail, retour sur l'invitation après inscription, calculs exacts (report du déficit vers le mois suivant, maximum entre prévu et réel, revenu reçu partiel, paie toutes les deux semaines), alertes à 80 % et 100 %, objectif avec date estimée, simulation +5 %, import CSV « à la française » (point-virgule, « Fév », virgule décimale), exports CSV (avec BOM), XLSX et PDF. Isolation entre espaces : 404 sur tous les accès croisés (y compris objectifs, scénarios et imports d'autres espaces, et /admin). Rôles : le membre reçoit un 403 sur les réglages et, quand l'édition est désactivée, sur plan, objectifs, scénarios, catégories, récurrents, ajustements, clôture et import. Une invitation renvoyée annule l'ancien lien. Une invitation ne peut pas être acceptée par un autre compte.

## Tour 2 après corrections (25/11/2026) : note 17/20 (contre 13/20)

Nouveaux comptes : Sofia (sofia@test.test, budget perso en EUR et colocation « Coloc Benali »). Tom (tom@test.test) s'est inscrit par invitation, puis j'ai supprimé son compte pendant le test. J'ai repris Noah, Inès et Camille.

### Corrections vérifiées

| N° | Résultat |
|---|---|
| 1 | ✓ Le lien devient une proposition. Noah l'accepte depuis « Propositions de montant personnel ». Un autre compte reçoit 404 sur accepter, refuser, taux et retirer. |
| 2 | ✓ Taux demandé à l'acceptation : 150 € × 1,47 donne 220,50 $ CA dans le budget CAD. |
| 3 | ✓ L'onboarding crée des récurrents ouverts : dépenses présentes jusqu'en octobre 2028. |
| 5 | ✓ « Cette ligne est déjà planifiée » propose Remplacer (recommandé) ou Ajouter en plus. Avec Remplacer, l'ancien récurrent s'arrête au 30 nov. et le loyer vaut 820 € sans double compte. |
| 27 | ✓ L'aperçu liste « Récurrents mis à jour ». Après application, le salaire vaut 2 520 € en novembre 2027 et en octobre 2028, et le récurrent est coupé en deux. |
| 4 | ✓ « Autres écarts » est ajouté : −2 400 + 800 + 90 + 70 + 60 − 12 = −1 392 €. |
| 6, 7 | ✓ Catégories en français, devise demandée à l'onboarding, affichage « $ CA ». |
| 8 | ✓ « -250,00 » est accepté à la création d'un espace. |
| 9 | ✓ La carte compare la fin de mois projetée au plan (« conforme au plan », « −12 € en retard »), avec en plus le réel à ce jour. Voir le point A ci-dessous pour le bandeau. |
| 10, 11, 14, 25 | ✓ Statut par mois dans les rapports, journal d'activité lisible et filtrable, modèles d'import avec les vraies catégories et le vrai membre, PDF de 22 Ko. |
| 13, 15, 18, 21, 22, 23, 28, 29, 30, 32 | ✓ Simulation sans débordement, radios lisibles par les lecteurs d'écran et piège anti-robot caché, vue annuelle qui démarre au premier mois, nom de simulation pré-rempli, invitation avec le nom de l'invitant et e-mail pré-rempli, langue gardée après déconnexion, clôture anticipée refusée sans la case « Clôturer quand même », message après suppression du compte, admin dirigé vers /admin, « Vous êtes déjà membre – Ouvrir l'espace ». |

### Nouveaux constats ou restes

- **A. Moyen : une simulation déjà appliquée peut être réappliquée.** Elle n'est pas marquée « appliquée » : la page affiche encore « Écart +1 260 € » et propose « Appliquer à mon plan ». Une 2e application empile une nouvelle hausse de +5 % (aperçu : 2 520 € → 2 646 €).
- **B. Mineur : le bandeau du haut de l'aperçu dit encore « La réalité s'écarte du plan de 1 392 € »** alors que la carte dit −12 € (ou « conforme au plan » pour la famille). Dans l'espace famille, 4 bandeaux s'empilent en haut de l'aperçu.
- **C. Mineur : l'ajout rapide propose encore « Partagé » dans un espace personnel** (le point 16 est corrigé pour les récurrents, pas ici). Le bouton Enregistrer de l'ajout rapide n'a pas de nom accessible.
- **D. Mineur : sur mobile, la vue annuelle coupe les montants** (« 2400.0 ») et affiche un point décimal en français.
- **E. Mineur : la suppression de compte peut tomber sur une page brute « 429 Trop de requêtes »** juste après quelques autres actions limitées (ouvrir des invitations, accepter). Le compteur semble partagé entre ces routes, et la page n'explique rien.
- **F. Mineur : une proposition de montant personnel en attente n'est signalée que dans l'espace personnel.** Elle n'apparaît pas si l'utilisateur arrive sur le foyer, même si l'e-mail est bien envoyé.
- **G. Mineur (textes) :** la page Récurrents dit « 12 prochains mois » alors que l'horizon est de 24 mois. Il y a aussi « À Partir De Janvier 2027 » (majuscules) et « le plan de octobre » (au lieu de « d'octobre ») dans le journal d'activité.
- **H. Mineur (confidentialité) : l'adresse e-mail apparaît dans l'URL des liens d'invitation** (`/register?email=…`), donc dans l'historique et les journaux du serveur.

### Note du tour 2 : 17/20

| Critère | Tour 1 | Tour 2 |
|---|---|---|
| Justesse des calculs | 16 | 18 |
| Fiabilité de la projection | 9 | 17 (point A) |
| Sécurité et isolation | 14 | 18 |
| Foyer et famille | 11 | 17 |
| Ergonomie mobile | 13 | 15 |
| Langues FR/EN | 11 | 17 |
| Administration | 17 | 18 |

Les 5 problèmes graves du tour 1 sont réglés. Pour viser 18-19/20, il reste à corriger A, puis B à E.

## Deuxième passage (25/11/2026) : scénarios restants

### Nouveaux constats

27. **Majeur : appliquer une simulation ne modifie que les mois de son horizon.** Reproduction : simulation « Augmentation 2027 » (+5 % sur le salaire à partir de janvier 2027, horizon 12 mois) > Appliquer à mon plan. De janvier à octobre 2027, le salaire passe à 2 940 €. En novembre 2027, il revient à 2 800 €, et la règle récurrente « Salaire » reste à 2 800 €. Le prochain prolongement automatique des récurrents recréera donc l'ancien montant.
28. **Moyen : on peut clôturer le mois en cours sans avertissement** (novembre a été clôturé le 24/11, 6 jours avant la fin). Après la clôture, on peut encore ajouter une dépense datée de ce mois, sans aucun avertissement.
29. **Mineur : après la suppression du compte, l'utilisateur atterrit sur la page d'accueil sans message de confirmation.** Le blocage « vous possédez un espace partagé » est bon, mais il ne donne pas de lien vers « Transférer la propriété » (qui se trouve dans Membres).
30. **Mineur : le compte administrateur de la plateforme reçoit un espace budget personnel et arrive dessus à la connexion**, avec l'onboarding, au lieu d'arriver sur /admin.
31. **Mineur : le message « Compte suspendu, contactez le support » n'affiche aucune adresse de support.**
32. **Mineur : une invitation déjà acceptée affiche « Demandez une nouvelle invitation », même à la personne qui l'a acceptée**, au lieu de lui proposer d'ouvrir l'espace.

### Ce qui fonctionne (2e passage)

- **Rôle Admin (Camille, famille Okafor)** : peut modifier le plan même quand l'édition par les membres est désactivée, et peut importer. Ne peut pas modifier les réglages de l'espace (réservés au propriétaire).
- **Annulation d'import** : les montants et la catégorie créée (« Abonnements ») sont bien retirés.
- **Clôture du mois** : le solde d'ouverture du mois suivant reprend le réel (3 693,60 €). Le mois peut être rouvert.
- **Export de mes données** : fichier .xlsx fourni.
- **Transfert de propriété** : Léa redevient admin et Noah devient propriétaire. La suppression du compte de Léa fonctionne ensuite, et le lien de montant personnel est nettoyé.
- **Zone d'administration** : les 8 sections de réglages s'ouvrent. Le bouton fonctionnalité « Simulations » coupe la page (404) et retire le lien du menu, puis la rétablit. L'inscription peut être ouverte, sur invitation (403 avec message clair) ou fermée. En mode maintenance, l'accueil affiche le message, les autres pages répondent 503, la connexion reste accessible, le lien de contournement marche et un faux code renvoie 404. Le secret de maintenance est validé (16 caractères minimum). Les annonces s'affichent en bandeau et se désactivent. La suspension d'un compte bloque sa connexion et la réactivation la rétablit. Le logo SVG est nettoyé des scripts (`onload`, `<script>`, `javascript:` retirés). L'interface admin mobile, avec sa barre en bas, est bonne.

Tous les réglages modifiés pendant le test ont été remis à leur valeur d'origine : simulations activées, inscription ouverte, maintenance désactivée, annonce désactivée, Noah réactivé, logo par défaut.

## Note globale : 13/20

| Critère | Note | Commentaire |
|---|---|---|
| Justesse des calculs | 16/20 | Report, prévu ou réel, alertes, objectifs et simulations sont exacts. Le bloc « Pourquoi » est incomplet. |
| Fiabilité de la projection | 9/20 | Onboarding limité à 2 mois, récurrents comptés deux fois, scénario appliqué seulement sur son horizon. |
| Sécurité et isolation | 14/20 | L'isolation est solide et les rôles sont respectés. Il y a une faille de confidentialité sur les montants personnels liés. |
| Foyer et famille | 11/20 | Invitations et rôles fonctionnent, mais il manque la conversion de devise et le consentement de la personne concernée. |
| Ergonomie mobile | 13/20 | L'interface est fluide, mais avec des débordements, des libellés trompeurs et un journal d'activité illisible. |
| Langues FR/EN | 11/20 | L'interface est bien traduite, mais les catégories restent en anglais et la langue est perdue à la déconnexion. |
| Administration | 17/20 | Complète et sûre. |

La base est solide et la plupart des parcours fonctionnent. Pour viser 16/20 ou plus, il faut corriger en priorité les constats 1, 2, 3, 5 et 27, puis 4, 6, 7 et 9.

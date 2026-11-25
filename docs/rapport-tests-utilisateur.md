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

## Tour 5 (25/11/2026) : note 19/20

Tests à 375×812 avec les comptes du tour 4 (sofia, ines, noah @test.test). La migration était déjà faite (« Nothing to migrate »).

### Points annoncés

| Point | Résultat |
|---|---|
| Montant personnel chaque mois | ✓ Sur l'ancien lien, « Prolonger chaque mois » affiche « Le montant personnel est maintenant prévu chaque mois. » Noah reçoit 311,82 $ CA en janvier 2027, en juin 2027 et en octobre 2028 (avant : 0 dès janvier). |
| Réserve « à ce jour » | ✓ « Réserve réelle à ce jour » affiche 100 € en novembre 2026 et « — » pour avril, octobre et novembre 2027. Il n'y a plus les 2 400 € d'octobre. |
| Faux doublon des taxes foncières | ✓ Plus rapprochées de « Logement ». Elles sont marquées « déjà dans votre plan » parce qu'elles y sont vraiment. « Assurance habitation » n'est plus rapprochée d'« Assurances ». |
| Devise dans l'onboarding | ✓ Vérifié dans le code : les libellés (revenu, épargne, solde d'ouverture) suivent le choix de devise (`x-text="currency"`). Je n'ai pas pu le revoir à l'écran (voir la limite ci-dessous). |
| « Vous avez proposé… » | ✓ Le texte existe pour le cas où l'on se propose soi-même (`request_text_self`). Je n'ai pas refait une proposition à l'écran. |
| Pas de « 0,00 € » avant le début d'un revenu | ✓ En novembre 2026, seule « Salaire » apparaît (la prime commence en décembre). ⚠ Voir le constat 1. |
| Barre de défilement sous les onglets d'objectif | ✓ Plus de barre grise. |
| Page Statistiques de l'admin | ✓ Vérifié dans le code seulement : la vue n'affiche que des nombres, des pourcentages et des dates, aucun montant ni devise. Je n'ai pas pu l'ouvrir dans le navigateur. |

**Limite de ce tour :** en fin de session, l'outil de vérification de sécurité de mon environnement a cessé de répondre. Il bloquait tout nouveau clic dans le navigateur. La page Statistiques et le changement de devise de l'onboarding ont donc été vérifiés dans le code, pas à l'écran. C'est à revoir rapidement au prochain passage.

### Constats restants (mineurs)

1. **Pendant la période où un revenu est archivé, il apparaît à 0 €.** Exemple : la prime archivée de février à avril 2027 puis restaurée en mai affiche « Prime 0,00 € » en avril. Il vaudrait mieux la cacher pendant la pause, comme avant son début.
2. Sur téléphone, le 4e onglet de l'objectif est coupé (« Mouve… ») sans signe qu'on peut faire défiler.

### Note du tour 5 : 19/20

| Critère | Tour 4 | Tour 5 |
|---|---|---|
| Justesse des calculs | 18 | 19 |
| Fiabilité de la projection | 18 | 19 |
| Sécurité et isolation | 18 | 18 |
| Foyer et famille | 17 | 19 |
| Ergonomie mobile / aspect pro | 18 | 18 |
| Langues FR/EN | 18 | 19 |
| Administration | 18 | 18 (Statistiques vérifiées dans le code seulement) |

Tous les points du tour 4 sont corrigés. Il ne reste que deux finitions visuelles. L'application est prête pour de vrais utilisateurs. Avant la mise en ligne, il faut surtout installer la tâche cron (paiements automatiques, taux BCE) et arrêter de lancer les tests sur la base de développement.

## Tour 4 (25/11/2026) : note 18/20, avec revue « point de vue humain »

La base locale avait été vidée par la suite de tests automatiques (c'est corrigé depuis). J'ai donc recréé les comptes : Sofia (sofia@test.test, budget perso EUR), Inès (ines@test.test, propriétaire du « Foyer Okafor-Diallo », EUR) et Noah (noah@test.test, invité, budget perso CAD). Mot de passe : TestPersona2026. Tests sur téléphone (390×844). J'ai redémarré le serveur local (`php artisan serve`), qui s'était arrêté.

### Constats du tour 3

| N° | Résultat |
|---|---|
| 1. Catalogue qui coche d'avance | ✓ « Votre plan contient déjà des postes : rien n'est coché d'avance. » Les doublons probables sont signalés (« Probablement déjà dans votre plan : Logement »). Saisir un montant coche la ligne tout seul. |
| 2. Fonds d'urgence vide | ✓ Une ligne cochée sans montant ouvre « Lignes sans montant — Ne pas les créer (recommandé) / Les créer à 0 quand même ». Aucun objectif vide n'est créé. |
| 3. Montant annuel perdu | ✓ « Taxes foncières 1 200 € par an », avec « Mois de paiement : Octobre », crée la facture annuelle, une provision de 100 €/mois et 1 200 € en octobre 2027. |
| 4. Premier Enregistrer de l'ajout rapide | ✓ Mettre de côté 50 € tapé puis enregistré tout de suite : « 50,00 € mis de côté dans « Épargne » » au premier essai. |
| 5. Provisions incohérentes | ✓ en grande partie : « Ce mois-ci 100 € · Réserve prévue 600 € » en avril, 1 100 € en septembre, et le « Reste à attribuer » déduit la provision (665 € = 2 400 − 1 485 − 150 − 100). ⚠ Voir le nouveau constat 1. |
| 6. Revenu réactivé à 0 | ✓ « Restaurer » demande le mois et le montant : la prime revient à 350 € à partir de mai 2027 et jusqu'en 2028. Archiver et supprimer sont rangés dans un menu « Plus ». |
| 7. Contact | ✓ « Aide et contact » est dans le menu, avec une FAQ, un nom et un courriel pré-remplis. Après l'envoi, la page revient sur le formulaire avec « Merci, votre message a été envoyé ». |
| 8. Récurrents illisibles | ✓ Cartes lisibles (nom entier, « Prochaine date »), onglets « Actifs (12) » et « Terminés ». |
| 9. Page objectif trop longue | ✓ Onglets Aperçu, Postes, Financement, Mouvements… Le formulaire « + Ajouter un poste » est plus calme. |
| 10. Petits défauts | ✓ Mode « Mettre de côté » sans marchand ni moyen de paiement, « chaque euro reçoit un rôle », planification avec « Afficher tout (10 sans budget) ». |

Le couple a aussi été revérifié : invitation avec e-mail pré-rempli sans l'adresse dans l'URL, proposition de montant personnel, taux BCE pré-rempli (1 EUR = 1,559100 CA$, « Taux de référence BCE du 25 nov. 2026 »), 200 € convertis en 311,82 $ CA dans le budget de Noah.

### Nouveaux constats (tous mineurs ou moyens)

1. **Moyen : la « Réserve réelle » d'octobre 2027 affiche 2 400 €** pour une facture de 1 200 €, alors que la réserve prévue est de 1 200 €. Pour les mois futurs, parler de « réelle » est aussi trompeur : rien n'a encore été mis de côté.
2. **Mineur : le montant personnel s'arrête à la fin de l'année.** L'option par défaut « Ce mois et les suivants de l'année » prévoit novembre et décembre seulement, puis la courbe de Noah devient plate dès janvier. On s'attendrait à un versement qui continue chaque mois.
3. **Mineur : le catalogue rapproche « Taxes foncières » de « Logement »** et affiche « Probablement déjà dans votre plan », ce qui est un faux doublon.
4. **Mineur : dans l'onboarding, le libellé « Montant prévu (CAD) » de l'épargne ne suit pas la devise choisie** (EUR).
5. **Mineur :**
   - Quand un membre propose son propre montant, le texte dit « Noah Diallo propose d'afficher votre montant personnel ».
   - « Prime 0,00 € » apparaît dans les revenus de novembre alors qu'elle commence en décembre.
   - Une fine barre de défilement grise est visible sous les onglets de l'objectif.
6. **À savoir (pas un défaut de l'app) :** lancer la suite de tests avait vidé la base locale (c'est corrigé). Les paiements automatiques et les taux BCE ont besoin que `php artisan schedule:work` tourne, ou d'une tâche cron en production.

### Revue « point de vue humain »

L'application fait maintenant professionnelle sur téléphone. La planification est calme (seuls les postes avec un budget sont affichés), les factures annuelles ont leur propre section, compréhensible par un débutant, et les récurrents et les objectifs sont lisibles. Les questions « êtes-vous sûr ? » arrivent au bon moment, sans en abuser (lignes sans montant, clôture anticipée). Aucun double enregistrement n'a pu être provoqué. Il reste surtout des finitions de texte et le cas du montant personnel limité à l'année.

### Note du tour 4 : 18/20

| Critère | Tour 3 | Tour 4 |
|---|---|---|
| Justesse des calculs | 17 | 18 (réserve réelle future à revoir) |
| Fiabilité de la projection | 16 | 18 |
| Sécurité et isolation | 18 | 18 |
| Foyer et famille | 18 | 17 (montant personnel limité à l'année) |
| Ergonomie mobile / aspect pro | 14 | 18 |
| Langues FR/EN | 17 | 18 |
| Administration | 18 | 18 |

Pour 19-20/20, il faudrait corriger les constats 1 et 2, puis les finitions 3 à 5.

## Tour 3 (25/11/2026) : note 16/20, avec revue « point de vue humain »

Tests faits sur téléphone (390×844), avec Sofia (budget perso EUR), Noah (perso CAD et famille), Inès (famille) et l'admin. Le sélecteur d'icône et de couleur était encore en cours de travail (fichiers non enregistrés dans git) : je ne l'ai pas noté.

### Points A à H du tour 2

| Point | Résultat |
|---|---|
| A. Simulation réappliquée | ✓ Elle est marquée « Appliquée le 25 nov. 2026 » et ne peut plus être réappliquée (bouton « Dupliquer »). Il reste un détail : « Appliquée … par — » n'affiche pas le nom. |
| B. Bandeau contradictoire | ✓ Le bandeau « La réalité s'écarte… » a disparu. |
| C. « Partagé » en perso | ✓ L'ajout rapide ne propose plus « Qui » en perso. Le bouton Enregistrer a un nom. |
| D. Vue annuelle | ✓ Les montants sont au format français. |
| E. Page 429 | ✓ Les limites sont distinctes (non reproduit). |
| F. Proposition signalée | ✓ Le bandeau « Un foyer propose de lier votre montant personnel » s'affiche dans tous les espaces. |
| G. Textes | ✓ « 24 prochains mois ». |
| H. E-mail dans l'URL | ✓ Non retrouvé. |

### Nouveautés testées

| Fonction | Résultat |
|---|---|
| Coche dans le sélecteur d'espace | ✓ Petite coche à droite (le gros ✓ de la capture a disparu). |
| « + Ajouter un poste » | ✓ Nom et montant en une étape, récurrent par défaut. Un double tapotement ne crée qu'un seul poste. |
| Catalogue des postes courants | ⚠ Voir constats 1 et 2. |
| « Changer le montant à partir d'un mois » | ✓ Le loyer passe de 820 à 850 € à partir d'avril 2027, et le récurrent est coupé proprement. |
| Paiement automatique | ✓ Transaction « Box internet · auto » créée par la tâche quotidienne (6 h). Il faut que la tâche planifiée tourne : en local, rien ne se passe avant le lendemain. |
| « Mettre de côté » (ajout rapide) | ✓ 50 € dans l'objectif « Nouvel ordinateur ». ⚠ Voir constat 4. |
| Reste à attribuer | ✓ 990 € = revenus − dépenses − épargne. |
| Fonds d'urgence | ✓ Suggestion « 4 035 € (1 345 € × 3 mois) ». ⚠ Voir constat 2. |
| 50/30/20 dans les rapports | ✓ Besoins 56 %, envies 4 %, épargne 4 %, avec la note « 60/20/20 est normal en ville chère ». |
| Provisions pour factures annuelles | ⚠ Elles marchent depuis la fiche catégorie (taxes foncières 1 200 € en octobre, réserve de 100 €/mois). Voir constats 3 et 5. |
| Formulaire de contact et boîte admin | ✓ Le message arrive une seule fois malgré un double clic, avec « Marquer comme traité » et « Supprimer ». ⚠ Voir constat 7. |
| Taux BCE pré-rempli | ✓ « 1,570700 — Taux de référence BCE du 24 nov. 2026 », après « Actualiser les taux » (29 taux). Petit défaut : le texte dit encore « 1,000000 n'est qu'une valeur de départ ». |
| Revenus : montant obligatoire, archiver, supprimer | ✓ Le montant est exigé et l'archivage à partir d'un mois fonctionne. ⚠ Voir constat 6. |
| Choix du nombre par page | ✓ 25, 50 ou 100, et le choix est mémorisé. |
| Doubles envois | ✓ 3 clics rapides sur « Créer l'objectif » et 2 sur « Ajouter les postes cochés » ne créent qu'un seul élément. |

### Nouveaux constats

1. **Majeur : le catalogue coche d'avance 9 postes, dont des doublons de postes existants.** Il coche « Loyer ou hypothèque », « Électricité », « Internet »… alors que « Logement », « Électricité et eau » et « Internet et téléphone » sont déjà planifiés. Seuls les postes ayant exactement le même nom sont reconnus comme « déjà dans votre plan ». En validant sans tout décocher, on obtient 8 catégories vides à 0 € qui encombrent le plan, l'ajout rapide et les filtres. *Reproduction :* Planification > Choisir dans la liste > saisir seulement « Téléphone mobile 35 » > Ajouter les postes cochés.
2. **Moyen : le fonds d'urgence coché d'avance crée un objectif vide « 0 € / 0 € — Objectif atteint 100 % ».** Il reste coché dans le catalogue même quand l'objectif existe déjà, et les rapports affichent « Fonds d'urgence 100 % ».
3. **Moyen : un montant annuel saisi dans le catalogue est perdu.** « Taxes foncières 1 200 par an » crée la catégorie, mais aucun montant n'est planifié : 0 € partout, aucun récurrent, aucune provision. Un récurrent « Chaque année » met bien 1 200 € en octobre, mais ne crée pas de provision mensuelle. Les provisions ne marchent que depuis la fiche catégorie (« Objectif annuel » + « Mois de l'échéance »), et l'aide de ce champ dit même « les montants mensuels ne sont jamais divisés automatiquement ».
4. **Moyen : le premier « Enregistrer » de l'ajout rapide peut échouer avec « Le champ montant est obligatoire »** alors que « 50 » est affiché (mode « Mettre de côté », juste après avoir choisi l'objectif puis tapé le montant). Le 2e clic marche. Le même cas a été vu au tour 1 : l'envoi part avant que le montant soit synchronisé.
5. **Moyen : provisions incohérentes et non comptées.** En avril 2027, l'écran dit « 171,43 € à mettre de côté ce mois-ci · réserve 600 € », et en septembre « 600 € à mettre de côté · réserve 1 100 € ». Le montant du mois est calculé sur la réserve réelle (0 €), mais la réserve affichée est la réserve prévue. La provision ne réduit ni le « Reste à attribuer » ni les dépenses prévues, et les 1 200 € tombent d'un coup en octobre.
6. **Moyen : réactiver un revenu archivé ne le replanifie pas.** Si on recoche « Active » sur le salaire archivé, il est affiché actif mais reste à 0 € prévu jusqu'à la fin (le récurrent reste terminé). Le bouton « Archiver » est à côté de « Supprimer », sans confirmation visible. J'ai archivé le salaire par erreur, puis je l'ai remis avec un nouveau récurrent.
7. **Moyen : contact.** (a) Après l'envoi, la page revient en haut, et le message « Merci, votre message a été envoyé » est 6 400 px plus bas : on ne le voit pas, et on risque de renvoyer. (b) Il n'y a aucun lien « Contact » ou « Aide » dans l'application une fois connecté : un utilisateur connecté est redirigé hors de la page d'accueil. (c) La boîte admin indique « email not sent ».
8. **Moyen (ergonomie mobile) : les éléments récurrents sont illisibles sur téléphone.** Les noms sont coupés (« Loge… », « Électri… »), et la description tient en colonne étroite sur 6 lignes. Les récurrents terminés (« jusqu'au 30 nov. 2026 ») restent mélangés aux actifs.
9. **Mineur (ergonomie) : la page d'un objectif est très longue.** Elle empile 4 formulaires : postes du projet, financement, ajouter ou retirer, modifier. On y trouve le libellé « statut » en minuscule et des montants pré-remplis « 100.00 » avec un point. « + Ajouter un poste » montre 20 icônes et 10 couleurs avant le champ montant : il faut défiler pour trouver l'essentiel.
10. **Mineur :**
    - Les erreurs du formulaire revenu s'affichent 4 fois (« Le champ montant est obligatoire » ×4).
    - Dans le mode « Mettre de côté », « Marchand » et « Moyen de paiement » sont inutiles.
    - L'argent mis de côté n'apparaît pas dans Transactions.
    - Les montants dans les sheets s'affichent avec un point (« 820.00 »), et l'axe du graphique est en format anglais (« 8,000 »).
    - Le texte « chaque euro ou dollar » s'affiche quelle que soit la devise.
    - « Rechercher une descriptio… » est coupé.
    - Une transaction sans marchand affiche « Loisirs / Loisirs ».

### Revue « point de vue humain » (comme un vrai utilisateur sur son téléphone)

- **Ce qui fait professionnel :** thème sombre soigné et cohérent, barre du bas claire, sheets avec en-tête fixe et bouton Enregistrer toujours visible, toasts « Annuler l'action », messages d'erreur en français clair, et protection contre les doubles envois (le problème de l'objectif enregistré 6 fois ne se reproduit plus). L'aperçu se lit bien, et les montants « $ CA » et « € » sont nets.
- **Ce qui fait encore amateur :** les pages trop longues (objectif, planification avec 30 catégories dont beaucoup à 0 € « Sans budget »), la liste des récurrents écrasée, le catalogue qui coche à la place de l'utilisateur, et deux chiffres « Fin de mois projetée » et « Fin de mois prévue » côte à côte que peu de gens sauront distinguer. Masquer les catégories sans budget (avec « Afficher tout ») rendrait la planification beaucoup plus calme.
- **Clarté pour un débutant :** « Reste à attribuer », l'explication de l'épargne (« ce n'est pas une dépense ») et le 50/30/20 aident vraiment. En revanche, les provisions sont introuvables : elles sont cachées dans la modification d'une catégorie.

### Note du tour 3 : 16/20

| Critère | Tour 2 | Tour 3 |
|---|---|---|
| Justesse des calculs | 18 | 17 (provisions incohérentes) |
| Fiabilité de la projection | 17 | 16 (montant annuel du catalogue perdu, revenu réactivé à 0) |
| Sécurité et isolation | 18 | 18 |
| Foyer et famille | 17 | 18 (taux BCE, bandeau partout) |
| Ergonomie mobile / aspect pro | 15 | 14 (catalogue, récurrents, pages longues) |
| Langues FR/EN | 17 | 17 |
| Administration | 18 | 18 (boîte de messages, taux) |

Les points A à H sont tous corrigés et les nouveautés sont utiles. Mais le catalogue et les provisions, ajoutés en même temps, apportent de nouveaux défauts visibles dès la première utilisation, d'où la note un peu plus basse qu'au tour 2. Corriger les constats 1 à 5 et 8 ferait passer la note à 18/20.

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

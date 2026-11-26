# MyBudgetWay vu par un planificateur financier

## Revue du 26/11/2026 : note 17/20 (module dettes 18/20)

Cette revue porte sur cinq ajouts : patrimoine et valeur nette, rapprochement bancaire, partage dans le couple, dettes planifiées, franc congolais avec taux manuel. Un premier passage a donné **15,5/20**, avec 3 erreurs de chiffres (priorité 1) et 7 points importants (priorité 2). Les 10 ont été corrigés puis revérifiés dans le code et par les tests.

### En résumé

L'application ne fait plus seulement de la trésorerie mensuelle, c'est maintenant un vrai plan financier. Elle sait :
- ce que vous possédez et ce que vous devez, mois par mois ;
- si votre solde correspond à la banque ;
- qui doit quoi dans le couple ;
- quand chaque dette sera remboursée, avec quels intérêts, et quelle stratégie coûte le moins cher.

Le seul critère encore faible est celui des revenus variables et de l'inflation, qui n'a pas été traité dans cette série.

### Ce qui est bien fait

- **Valeur nette** (ce que vous possédez moins ce que vous devez) :
  - comptes et biens saisis à la main, une valeur par mois, la dernière connue est reportée ;
  - seul le capital restant d'une dette est soustrait ;
  - ce qu'on vous doit n'est pas ajouté, par prudence ;
  - un historique mois par mois (tableau et graphique) ;
  - une seule petite carte « Valeur nette » sur l'accueil.
- **Rapprochement bancaire** :
  - « Mon compte affiche X » crée l'ajustement nécessaire, avec sa raison ;
  - l'historique et la date du dernier rapprochement sont affichés, et on peut annuler ;
  - l'app signale les rapprochements suivants à refaire quand un mois plus ancien change.
- **Couple** :
  - 4 règles de partage : moitié-moitié, pourcentages (total 100 % obligatoire), au prorata des revenus, montants fixes. Avec 2 300 et 1 650, les parts sont 58,23 % et 41,77 % ;
  - les parts sont arrondies au centime, le dernier centime va au dernier membre ;
  - la règle est datée : un changement ne réécrit pas les mois passés ;
  - le solde est cumulé, apports au compte commun et « payé par » compris ;
  - le nombre de virements pour régulariser est le plus petit possible ;
  - une dépense payée avec la carte d'un membre ne baisse plus le solde du compte commun.
- **Dettes** :
  - type, taux annuel, paiement minimum ;
  - remboursements planifiés (« 100 $ par mois à maman »), comptés dans le plan et le solde projeté, jamais comme des dépenses, et confirmés en vrais paiements ;
  - un paiement saisi à la main est rattaché à l'échéance prévue, il n'est jamais compté deux fois ;
  - les intérêts sont séparés du capital ; l'app donne la date de fin estimée et les intérêts au total ;
  - elle compare les stratégies avalanche (le taux le plus élevé d'abord) et boule de neige (le plus petit solde d'abord) ;
  - elle affiche la part des revenus nets, avec et sans hypothèque ;
  - changer un plan ne réécrit pas le passé ;
  - les remboursements qu'on vous doit ne sont comptés qu'une fois reçus.
- **Fonds d'urgence et 50/30/20** : les paiements minimums des dettes comptent dans les dépenses essentielles. Ce qui est remboursé au-delà du minimum compte avec l'épargne.
- **Franc congolais (FC)** :
  - un taux manuel par espace, seulement pour les devises sans taux automatique de la BCE, avec sa date et un rappel après 30 jours ;
  - les conversions sont exactes au centime : le taux est gardé avec 10 décimales.

### Recommandations restantes

**Priorité 2, prochaine étape conseillée**
- **Revenus variables** : un revenu de base prudent (le mois le plus faible ou une moyenne basse), un tampon, et le surplus d'un bon mois envoyé vers un objectif.
- **Inflation** : une option « + 3 % » quand on copie une année.
- **Ordre de priorité pour un surplus** : petit coussin, puis dettes chères, puis fonds d'urgence complet, puis objectifs.
- **Cartes de crédit** : un mode de paiement « carte de crédit » qui fait monter la dette au lieu de baisser le compte. Pour l'instant, une consigne demande de mettre à jour le solde dû chaque mois.

**Priorité 3, confort**
- Découper automatiquement un paiement plus gros que l'échéance en « échéance + surplus ».
- 50/30/20 sur une période passée : utiliser les minimums de chaque mois.
- Ajouter les intérêts d'une échéance manquée.
- Expliquer plus clairement ce qui compte comme apport au compte commun.
- En mode « au prorata des revenus », proposer les revenus prévus des espaces personnels.
- Pour la valeur nette :
  - la date réelle de vente d'un bien ;
  - « on me doit » affiché à part ;
  - une valeur nette du foyer ;
  - une projection sur 12 mois.
- Rapprochement du mois en cours : comparer au solde « à aujourd'hui », sans les opérations saisies d'avance.
- Un bilan annuel.

### Note du planificateur : 17/20

| Critère | 1er passage | Après corrections |
|---|---|---|
| 1. Méthodes de budget (base zéro, 50/30/20, enveloppes) | 16 | 17/20 |
| 2. Fonds d'urgence | 15 | 17/20 |
| 3. Provisions pour factures irrégulières | 17 | 17/20 |
| 4. Se payer d'abord, taux d'épargne | 16 | 16/20 |
| 5. Dettes | 15 | 18/20 |
| 6. Valeur nette et rapprochement | 16 | 17/20 |
| 7. Revenus variables, salaire, inflation | 11 | 11/20 |
| 8. Couple et famille | 15 | 18/20 |
| 9. Rigueur des chiffres | 14 | 17/20 |

**Note globale : 17/20. Module dettes : 18/20.** Avec les revenus variables et l'ordre de priorité du surplus, l'app passerait à 18/20.

---

## Revue précédente (25/11/2026)


Revue du 25/11/2026. J'ai lu le cahier des charges (`context.txt`), `docs/final-report.md`, `docs/financial-engine.md`, `docs/rapport-tests-utilisateur.md` et le code de la planification, du moteur de soldes (prévu, réel, projeté), des récurrents, des objectifs d'épargne, des simulations, du montant personnel du foyer et des rapports. Aucun code n'a été modifié pour cette revue.

### En résumé

MyBudgetWay est déjà un très bon outil de **trésorerie mensuelle** : il sait ce que vous prévoyez, ce qui s'est réellement passé et où vous allez finir le mois, et il reporte chaque déficit ou surplus sur les mois suivants, exactement comme votre fichier Excel. C'est la base la plus difficile, et elle est solide.

Ce qui manque, ce sont les outils qui transforment un budget en **plan financier** : un coussin de sécurité mesuré, des provisions pour les grosses factures annuelles, un taux d'épargne visible, la gestion des dettes et une vue de votre patrimoine. Plusieurs de ces briques sont déjà à moitié là (la case « essentielle » et l'« objectif annuel » des catégories sont enregistrés mais ne servent à rien aujourd'hui), donc une partie des améliorations est peu coûteuse.

### Ce qui est déjà bien fait

- **Trois soldes distincts** (prévu, réel, projeté) qui ne se mélangent jamais. Peu d'applications grand public font cette distinction.
- **Report cumulatif** des déficits et surplus d'un mois à l'autre, sans remise à zéro en janvier. C'est le cœur de votre méthode Excel, il est conservé.
- **L'épargne n'est pas une dépense** : un versement vers un objectif baisse le solde disponible mais est compté comme de l'épargne. C'est la bonne logique.
- **Montants différents chaque mois** par catégorie (l'assurance auto de 1 200 € en mars, 0 les autres mois), sans division automatique par 12.
- **Récurrents** hebdomadaires, aux deux semaines, deux fois par mois, mensuels, trimestriels et annuels.
- **Objectifs** avec date estimée et « il faut mettre X par mois pour y arriver à temps ».
- **Simulations** (augmentation, nouvelle voiture, déménagement…) qui utilisent le même moteur que le reste, puis s'appliquent proprement.
- **Couple** : espaces personnels et espace commun séparés, montant personnel versé par le foyer avec accord du membre, conversion de devise.
- **Explication des écarts** (« pourquoi suis-je sous le plan ? ») qui s'additionne exactement.

### Recommandations par ordre de priorité

### Priorité 1 : indispensable pour un vrai plan

**1. Un fonds d'urgence mesuré en mois de dépenses essentielles**
- *Pourquoi c'est important* : c'est la première règle de toute planification. Avant d'épargner pour un voyage ou de rembourser plus vite, il faut 3 à 6 mois de dépenses essentielles de côté (plutôt 6 avec des revenus variables ou un seul revenu dans le foyer). Sans cet indicateur, l'utilisateur ne sait pas s'il est protégé contre une perte d'emploi ou une grosse réparation.
- *Ce que ça change dans l'app* : un objectif d'un type spécial « Fonds d'urgence ». Sa cible est proposée automatiquement : dépenses des catégories cochées « essentielles » × nombre de mois choisi (3, 6 ou autre). Le tableau de bord affiche « Votre coussin couvre 2,4 mois de dépenses essentielles (cible : 6) ». La case « essentielle », déjà enregistrée, sert enfin à quelque chose.

**2. Des provisions pour les factures irrégulières (« fonds de prévoyance »)**
- *Pourquoi c'est important* : les factures annuelles ou trimestrielles (assurances, taxes foncières, immatriculation, rentrée scolaire, cadeaux de fin d'année, entretien de la voiture) sont la première cause de « mauvais mois ». Aujourd'hui, l'app montre bien le trou en mars, mais elle ne propose pas de l'étaler. La bonne pratique : mettre de côté 1/12 chaque mois, puis payer la facture avec cette réserve.
- *Ce que ça change dans l'app* : le champ « objectif annuel » d'une catégorie, aujourd'hui ignoré, devient une provision. L'app calcule « à mettre de côté ce mois-ci » (montant restant ÷ mois restants avant l'échéance), garde une **réserve par catégorie** qui se reporte d'un mois à l'autre, et le paiement de la facture puise dans cette réserve au lieu de créer un déficit. Une alerte prévient 30 à 60 jours avant une grosse échéance : « Assurance auto, 1 200 € dans 6 semaines, réserve actuelle : 900 € ».

**3. Le taux d'épargne et « payez-vous d'abord »**
- *Pourquoi c'est important* : le taux d'épargne (épargne ÷ revenus) est l'indicateur le plus prédictif de la santé financière à long terme. Une cible courante est 10 à 20 % des revenus nets. « Se payer d'abord » veut dire planifier l'épargne **avant** les dépenses, pas avec ce qui reste.
- *Ce que ça change dans l'app* : un indicateur « Taux d'épargne prévu / réel » sur le tableau de bord et dans les rapports, avec une cible réglable. L'accueil (onboarding) ajoute une étape « Combien voulez-vous mettre de côté chaque mois ? » **entre** les revenus et les dépenses ; aujourd'hui il n'y a pas d'étape épargne du tout. Un avertissement apparaît quand un mois n'a aucune épargne prévue.

**4. « Reste à attribuer » chaque mois (budget base zéro)**
- *Pourquoi c'est important* : avec la méthode base zéro, chaque euro de revenu reçoit un rôle (dépense, épargne, remboursement). Un surplus prévu non attribué finit souvent dépensé sans qu'on s'en rende compte. L'app avertit déjà quand le plan dépasse les revenus, mais ne montre pas l'inverse.
- *Ce que ça change dans l'app* : en planification mensuelle, un bandeau « Reste à attribuer : 340 € » (revenus prévus − dépenses prévues − épargne prévue), avec un bouton « Envoyer vers un objectif » qui propose le fonds d'urgence en premier. Le but affiché est zéro.

**5. La gestion des dettes**
- *Pourquoi c'est important* : pour beaucoup de ménages, rembourser une carte de crédit à 20 % rapporte plus que n'importe quelle épargne. L'app ne connaît ni les soldes dus, ni les taux, ni les dates de fin. Un remboursement est aujourd'hui une simple dépense, alors qu'il réduit une dette.
- *Ce que ça change dans l'app* : une liste de dettes (carte de crédit, prêt auto, prêt étudiant, hypothèque) avec solde, taux, paiement minimum. L'app calcule la date de fin et les intérêts totaux, et compare deux stratégies : « avalanche » (taux le plus élevé d'abord, le moins cher) et « boule de neige » (plus petit solde d'abord, le plus motivant). Les remboursements sont une catégorie à part, comme l'épargne. Ratio affiché : « vos dettes prennent 18 % de vos revenus ».

### Priorité 2 : important pour piloter dans la durée

**6. La valeur nette (patrimoine) et le rapprochement avec la banque**
- *Pourquoi c'est important* : le solde de l'app est un solde « virtuel » de budget. Il ne dit pas combien vous possédez réellement (comptes, épargne, placements, maison) moins ce que vous devez. La valeur nette, suivie une fois par mois, est la meilleure mesure du progrès sur plusieurs années. Et sans rapprochement, le solde de l'app dérive de la réalité bancaire.
- *Ce que ça change dans l'app* : une page « Patrimoine » avec vos comptes et biens (saisie manuelle, une fois par mois) et les dettes du point 5, et un graphique de la valeur nette dans le temps. Un bouton « Mon compte affiche X » crée l'ajustement de solde nécessaire (les ajustements existent déjà dans le moteur).

**7. Besoins, envies et épargne (repère 50/30/20)**
- *Pourquoi c'est important* : savoir quelle part des revenus part dans l'essentiel (logement, nourriture, transport) dit si le budget est tenable. Le repère courant est 50 % besoins, 30 % envies, 20 % épargne et remboursements, à adapter (60/20/20 dans une ville chère est normal).
- *Ce que ça change dans l'app* : un graphique dans les rapports « Besoins / Envies / Épargne » en % des revenus, prévu et réel, avec le repère 50/30/20 en pointillés. Il réutilise la case « essentielle » des catégories. Pas de jugement : un simple repère.

**8. Les revenus variables (travail autonome, commissions, pourboires)**
- *Pourquoi c'est important* : planifier sur un « bon mois » est la cause classique de déficit chez les indépendants. La bonne pratique : planifier sur un revenu de base prudent (le mois le plus faible des 12 derniers, ou une moyenne basse), garder un tampon, et traiter le surplus comme un bonus.
- *Ce que ça change dans l'app* : une source de revenu peut être marquée « variable ». L'app propose alors un montant prévu prudent basé sur l'historique réel et montre la fourchette (min, moyenne, max). Le surplus d'un bon mois est proposé vers le tampon ou un objectif. La fréquence « irrégulière », prévue au cahier des charges, est ajoutée à l'accueil.

**9. Le partage des dépenses dans le couple**
- *Pourquoi c'est important* : la question « qui paie quoi » est la première source de tension financière dans un couple. Les méthodes courantes : 50/50, au prorata des revenus (chacun contribue le même pourcentage de son salaire), ou montant fixe. Le montant personnel de chaque membre existe déjà, mais pas la règle de contribution.
- *Ce que ça change dans l'app* : dans l'espace foyer, un réglage « Répartition des contributions » (moitié-moitié, au prorata des revenus, montants fixes). L'app calcule la part de chacun et compare avec ce que chacun a réellement versé, puis affiche le solde à régulariser : « Noah a versé 120 € de plus que sa part ce mois-ci ».

**10. L'ordre des priorités pour le surplus**
- *Pourquoi c'est important* : un planificateur suit un ordre simple : 1) petit coussin de départ, 2) dettes chères (au-dessus d'environ 7 à 8 %), 3) fonds d'urgence complet, 4) objectifs et placements à long terme. Les objectifs ont déjà une priorité (haute, normale, basse) mais elle n'est utilisée nulle part.
- *Ce que ça change dans l'app* : quand un surplus apparaît (fin de mois au-dessus du plan, prime, remboursement d'impôt), l'app propose une répartition selon cet ordre et selon la priorité des objectifs. L'utilisateur accepte ou modifie.

### Priorité 3 : confort et finesse

**11. Plus de simulations utiles** : « Perte d'emploi » (revenu à zéro ou chômage pendant N mois : combien de mois tenez-vous ?), « Naissance », « Renouvellement d'hypothèque à un autre taux », « Congé parental », « Retour aux études ». Les simulations existantes sont bonnes, il manque surtout les scénarios de risque.

**12. Augmentation de salaire sans gonfler le train de vie** : quand une augmentation est appliquée (simulation ou nouveau montant), proposer « Mettre 50 % de l'augmentation en épargne ? ». C'est l'un des gestes les plus efficaces sur le long terme.

**13. Inflation à la copie d'une année** : « Copier l'année précédente » avec une option « + 3 % » sur les catégories choisies, pour ne pas sous-estimer l'épicerie ou l'énergie.

**14. Objectif en retard** : l'app calcule déjà le montant mensuel nécessaire. Ajouter une alerte quand ce montant dépasse ce qui est réellement prévu : « Pour le voyage de juillet, il manque 85 € par mois ».

**15. Bilan annuel** : un rapport de fin d'année qui résume taux d'épargne, part des besoins, évolution de la valeur nette, plus gros écarts et factures irrégulières de l'année, avec 2 ou 3 suggestions pour l'année suivante.

### Ordre de mise en œuvre conseillé

1. Taux d'épargne + étape épargne dans l'accueil + « Reste à attribuer » (points 3 et 4) : rapide, réutilise ce qui existe.
2. Fonds d'urgence et case « essentielle » (point 1), puis la répartition Besoins / Envies / Épargne (point 7), qui utilise la même donnée.
3. Provisions pour factures irrégulières (point 2) : le plus utile au quotidien, mais touche au moteur de calcul, donc à tester avec soin.
4. Objectif en retard et nouvelles simulations (points 11 et 14).
5. Dettes, puis patrimoine (points 5 et 6) : nouveaux modules plus lourds.
6. Revenus variables, partage dans le couple, ordre des priorités (points 8, 9, 10), puis le reste.

### Note du planificateur : 13/20

| Critère | Appréciation |
|---|---|
| Trésorerie mensuelle, report des soldes, prévu vs réel | Excellent (5/5) |
| Épargne et objectifs | Bon, mais pas de fonds d'urgence ni de taux d'épargne (3/5) |
| Dépenses irrégulières, revenus variables, changements de salaire | Correct : montants par mois et simulations, mais pas de provisions ni de revenu prudent (2,5/5) |
| Dettes, patrimoine, couple, vision long terme | Faible : pas de dettes ni de valeur nette, partage du couple partiel (2,5/5) |

Comme outil de suivi budgétaire, l'application vaut 17 à 18/20 : le moteur est rigoureux et clair. Comme outil de **planification financière**, elle obtient 13/20, car elle répond très bien à « où en suis-je ce mois-ci ? » mais pas encore à « suis-je protégé, est-ce que je m'enrichis, est-ce que je m'en sors avec mes dettes ? ». Les priorités 1 appliquées, elle passerait autour de 16/20 ; avec la priorité 2, autour de 18/20.

# Revue de la clôture du mois (péréquation du foyer) — 8 décembre 2026

Deux passages avant la mise en ligne :

1. **Un agent relecteur indépendant** a lu tout le code de la fonction (moteur `Engine/Settlement`, `MonthSettlementService`, `SettlementGuard`, contrôleur, migration, vues, textes). Il cherchait surtout les erreurs d'argent.
2. **Un vrai test d'utilisateur** au format téléphone (375 × 812), sur une base de test séparée : MySQL de test sur le port 3399, base `mybudgetway_cloture`. Ni la base de développement ni la production n'ont été touchées.

## Ce qui est solide

- Le moteur calcule tout en **centimes entiers**. Les parts tombent toujours juste : 70/30 de 500 donne 350 / 150, et 300 réparti au prorata 700/400 donne 190,91 / 109,09. Le centime restant va au plus grand reste. Chaque clôture vérifie que rien ne se perd (contrôle de conservation).
- Un report ne peut pas être compté deux fois : il est relu à chaque fois depuis la clôture précédente enregistrée. Rouvrir puis reclôturer redonne exactement les mêmes chiffres (testé).
- Les adresses sont bien cloisonnées. Changer l'identifiant d'une clôture ou d'une sortie de caisse dans l'URL renvoie 404 quand elle appartient à un autre espace (testé).
- Un mois clôturé est bien verrouillé : impossible d'ajouter, de modifier ou de supprimer une opération, et le paiement automatique attend la réouverture.
- La migration ajoute seulement des colonnes avec une valeur par défaut ou vides, et des tables neuves. Elle a un `down()` complet.

## Test utilisateur : le scénario déroulé

Le couple Noah et Ines a un espace « Foyer Noah-Ines » qui commence en octobre 2026.

- **Contributions :** Salaire Noah 3 000 et Salaire Ines 2 000, créés sur la page Revenus avec leur responsable. Chaque mois prévu reprend bien le responsable.
- **Postes partagés à parts égales :** « Montant personnel » 400 et « Contributions » 400, cochés dans Catégories. Chacun reçoit donc 200 + 200.
- **Postes ordinaires :** Loyer 1 800 et Épicerie 1 000.
- **Réglages :** « Chacun paie de son côté », caisse tenue par Noah. Dans la saisie rapide, « Payé par » proposait bien « Noah (moi) » chez Noah et « Ines (moi) » chez Ines.

| Étape | Résultat |
|---|---|
| Octobre : Noah paie loyer 1 800 et épicerie 300, plus une dépense **perso** de 100 ; Ines paie épicerie 500 | Avant correction : la dépense perso de Noah comptait comme dépense de la famille (bug n° 1). Après correction : surplus de 1 600 ; Noah −500, Ines −1 100 |
| Fenêtre « Que faire du surplus ? » : 600 dans l'objectif Vacances, 500 partagés 70/30 | « Ines verse 600,00 $ CA à l'objectif « Vacances ». Ines verse 350,00 $ CA à Noah. » Il reste 500 en caisse, tenus par Noah. Vérifié à la main : juste au centime |
| Mois verrouillé | Une dépense datée d'octobre est refusée : « octobre 2026 est clôturé : ses opérations ne peuvent plus être modifiées… » |
| Marquer comme réglé | « Réglé le 8 déc. 2026 » |
| Sortie de caisse en novembre : 200 à 50/50 (« 200,00 » tapé à la française) | La caisse passe à 300. La réouverture d'octobre est alors refusée, avec un message clair |
| La caisse passe à Ines, puis novembre en déficit (dépenses 5 300 + parts égales 800 pour 5 000 de contributions) | Déficit de 1 100. La caisse de 300 rembourse au prorata. « Noah verse 109,09 $ CA à Ines », puis « La famille doit 509,09 à Noah » et « 290,91 à Ines ». La remise de la caisse de Noah à Ines est comptée (bug n° 5 corrigé) |
| Rouvrir novembre | Le rapport est supprimé et la planification de novembre est rouverte (bug n° 4 corrigé). Une dépense de novembre passe de nouveau |
| Reclôturer novembre | Mêmes calculs, refaits avec la dépense ajoutée entre-temps |

## Bugs trouvés et corrigés

Chaque correction d'argent a son test (voir la dernière colonne).

| # | Gravité | Problème | Correction | Test |
|---|---|---|---|---|
| 1 | Élevée (argent) | Une dépense « pour un membre » (perso, ex. salle de sport 300) comptait comme dépense de la famille : la famille remboursait 300 à Noah avec l'argent d'Ines. **Vu en vrai dans le test.** | Seules les dépenses partagées sont comptées, comme dans le partage du foyer | `leaves out an expense for one member` |
| 2 | Moyenne (argent) | En changeant de gardien de la caisse, le rapport supposait que le nouveau gardien avait déjà l'argent. Exemple : la caisse de 400 passe de Noah à Ines, aucun virement n'était demandé, mais Noah gardait les 400 | Le moteur sait qui tenait la caisse à la clôture d'avant (`previous_keeper`) et ajoute la remise à faire. La carte « Caisse familiale » montre qui la tient vraiment | moteur `the cash box is handed over…` + `hands the cash box over from the previous keeper…` |
| 3 | Moyenne (argent) | Un poste à parts égales prévu au nom d'un membre (argent de poche 150 pour Ines, 100 pour Noah) était coupé en deux : 125 chacun | Une ligne prévue pour un membre lui revient entièrement. Seule la partie « Partagé » est divisée | moteur `an equal-parts line planned for one member…` + `counts an equal-parts line planned for one member…` |
| 4 | Moyenne | Rouvrir un mois laissait la planification de ce mois fermée : chaque correction demandait « rouvrir / enregistrer quand même » | La clôture retient si la planification était déjà fermée. Si ce n'était pas le cas, la réouverture la rouvre aussi | `reopening opens the planning month again…` |
| 5 | Moyenne (argent) | Supprimer, sur la page Objectifs, une contribution venue de la caisse faisait disparaître l'argent : la caisse restait diminuée et l'objectif n'avait plus rien | Suppression refusée, avec un message expliquant d'annuler la sortie de caisse (ou de rouvrir le mois) | `refuses to delete a goal contribution that came from the cash box` |
| 6 | Moyenne (argent) | Supprimer un compte effaçait ses lignes de clôture (`cascadeOnDelete`). Ce que la famille lui devait disparaissait sans un mot | Les lignes restent, sans l'utilisateur (`nullOnDelete`), et la clôture suivante signale « Un ancien membre a un montant reporté » | `does not let what the family owes a deleted account vanish` |
| 7 | Moyenne | Le « payeur habituel » d'une dépense récurrente n'était pas appliqué quand le compte commun paie par défaut. Les paiements automatiques restaient sans payeur et bloquaient la clôture | Le payeur habituel s'applique toujours | `applies the usual payer… even when the joint account pays by default` |
| 8 | Moyenne | Avec le réglage par défaut (« Le compte commun paie »), chaque dépense sans payeur bloque la clôture, sans dire pourquoi | Le message explique maintenant de choisir « Chacun paie de son côté » dans les réglages, puis d'indiquer qui a payé. (Clôturer avec un compte commun qui paie reste un choix de produit, voir plus bas) | `says how to switch when the joint account pays…` |

## Textes et affichage sur téléphone (corrigés)

- **« Noah verse 2 600,00 $ CA à le compte commun »** devient « … sur le compte commun ». Et « le compte commun verse … », avec une minuscule en début de phrase, devient « Le compte commun verse … ».
- **Fenêtres de confirmation de « Clôturer » et « Rouvrir » :** elles affichaient le titre « Supprimer ? » et un bouton rouge « Supprimer ». Elles affichent maintenant « Clôturer le mois » avec le bouton « Clôturer », et « Rouvrir » avec le bouton « Rouvrir », dans la couleur neutre.
- **Tableau « Par personne » sur téléphone :** les montants étaient collés les uns aux autres (« 3 000,00 $ CA2 100,00 $ CA400,00 $ CA »). Les colonnes ont maintenant un espace, et un montant ne se coupe plus sur deux lignes.
- **Postes à parts égales :** la ligne se coupait mal (« Montant personnel » puis « · » seul). Le détail par personne passe maintenant sur sa propre ligne, et les parts à 0 sont masquées.
- **Pourcentages proposés :** « 50.00 » devient « 50 » (et « 33,34 » en français).

## Points ouverts (non corrigés, à décider)

1. **Le compte commun qui paie.** Le moteur suppose que chacun paie de sa poche. Une dépense payée par le compte commun n'a pas de payeur et bloque la clôture : le message l'explique maintenant. Il faut décider si la clôture doit aussi gérer un vrai compte commun alimenté par les contributions.
2. **Sortie de caisse entre deux clôtures.** L'appli n'écrit pas « Noah donne 100 à Ines ». Le gardien remet lui-même la part de chacun, et la clôture suivante compte juste. Il faudrait l'écrire sous la sortie.
3. **Mode strict : confirmé, conforme à votre précision du 5 décembre.** Le déficit reste reporté, le rapport dit qui a dépassé (« Noah a dépassé : X à rattraper… »), et la somme est ajoutée à sa contribution du mois suivant : il la paie en dépensant moins. Quand la caisse a couvert une partie du dépassement, la personne qui a dépassé rattrape quand même la totalité, et la caisse est renflouée d'autant. C'est le comportement voulu : celui qui dépasse paie, pas la caisse commune.
4. **Clôture le dernier jour du mois.** Elle est permise. Une dépense saisie plus tard ce jour-là sera refusée. On pourrait plutôt autoriser la clôture à partir du 1er du mois suivant.
5. **Course rare.** Une dépense enregistrée exactement pendant une clôture pourrait passer dans le mois sans figurer dans le rapport. Il faudrait verrouiller l'espace aussi dans le contrôle des opérations.
6. **Un membre qui part avec un montant reporté** bloque les clôtures suivantes. Il n'existe pas encore de bouton « solder avec lui ».
7. **Petits points d'usage :**
   - Après une saisie rapide depuis la clôture d'octobre, on revient sur le mois courant.
   - La liste des catégories ne montre pas le badge « parts égales ».
   - Tout membre qui peut saisir des opérations peut « marquer comme réglé ».
   - Les sous-catégories d'un poste à parts égales ne sont pas incluses.
   - Un remboursement (revenu classé dans une catégorie) n'est pas compté.
8. **Lien entre l'espace perso et le foyer (argent de poche).** L'agent signale qu'une modification côté perso pourrait ne s'appliquer qu'à moitié quand le mois du foyer est clôturé. C'est à vérifier.

## Tests

- Tests de la fonction : 25 tests du moteur (dont 2 nouveaux) et 24 tests de la clôture (dont 10 nouveaux). Tous passent.
- Suite complète (`php artisan test --parallel`, MySQL de test) : **745 tests passent** (36 537 vérifications), aucun échec.
- Pint passé sur tous les fichiers PHP modifiés.

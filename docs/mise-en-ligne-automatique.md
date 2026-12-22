# Mise en ligne automatique : GitHub → tests → HostPapa

Chaque envoi (`git push`) sur `main` lance les **Tests**. S'ils réussissent, **Production** construit la version complète, la garde dans la branche `production`, envoie par FTPS seulement les fichiers modifiés dans `public_html/budget.surmyway.com`, puis appelle le site pour mettre la base à jour. Aucun terminal n'est nécessaire chez HostPapa.

Tout se suit dans l'onglet **Actions** du dépôt GitHub. Les deux workflows ont aussi un bouton **Run workflow**.

| Fichier | Rôle |
|---|---|
| `.github/workflows/tests.yml` | PHP 8.3, MySQL, dépendances, `.env.example` → `.env`, clé, `php artisan test`. En cas d'échec, la liste des tests en erreur s'affiche en haut de la page du lancement |
| `.github/workflows/production.yml` | `composer install --no-dev --optimize-autoloader` sur le commit testé, branche `production`, envoi FTPS, `POST /api/deploy`, contrôle de `/up` |
| `deploy/htaccess-racine` | Devient le `.htaccess` du dossier du site : seul `public/` est servi. `.env`, `storage`, `vendor` et le code restent invisibles depuis le web |
| `deploy/env.production.example` | Modèle du `.env` du serveur, sans aucun mot de passe |
| `POST /api/deploy` | Crée les dossiers `storage` et `bootstrap/cache` et le lien `public/storage`, puis lance `migrate --force`, `optimize:clear`, `config:cache`, `view:cache` |

## 1. Secrets GitHub à créer

Dépôt GitHub → **Settings** → **Secrets and variables** → **Actions** → **New repository secret**.

| Secret | Obligatoire | Valeur |
|---|---|---|
| `FTP_SERVER` | oui | Serveur FTP de HostPapa, par ex. `ftp.surmyway.com` (cPanel → **Comptes FTP** → **Configurer le client FTP**) |
| `FTP_USERNAME` | oui | Identifiant FTP complet, par ex. `deploy@surmyway.com` |
| `FTP_PASSWORD` | oui | Mot de passe de ce compte FTP |
| `DEPLOY_TOKEN` | oui | Une suite aléatoire d'**au moins 32 caractères** (lettres et chiffres). Le site la recopie lui-même dans son `.env` au premier envoi |
| `FTP_DIR` | non | Dossier du site **vu par le compte FTP**, terminé par `/`. Par défaut `public_html/budget.surmyway.com/` (compte FTP principal). Si le compte FTP est limité au dossier du site, mettez `./` |
| `FTP_PROTOCOL` | non | `ftps` par défaut. `ftp` seulement si FTPS refuse de se connecter |
| `SITE_URL` | non | `https://budget.surmyway.com` par défaut |
| `SITE_IP` | non | Adresse IP du serveur HostPapa (cPanel, colonne de droite « Adresse IP partagée »), **seulement tant que le domaine ne pointe pas encore sur HostPapa**. Supprimez-le ensuite |

Pour créer `DEPLOY_TOKEN` sur votre PC (PowerShell) :

```powershell
-join ((48..57) + (65..90) + (97..122) | Get-Random -Count 48 | ForEach-Object { [char]$_ })
```

**Sans les trois secrets FTP**, Production construit seulement la branche `production` et n'envoie rien : c'est voulu.

## 2. Le premier envoi

1. Chez HostPapa : le domaine `budget.surmyway.com` doit avoir pour racine `public_html/budget.surmyway.com` (cPanel → **Domaines**), en **PHP 8.3** (cPanel → **Select PHP Version**), avec un certificat SSL (cPanel → **SSL/TLS Status** → **Run AutoSSL**).
2. Créez la base MySQL et son utilisateur (cPanel → **Bases de données MySQL**, **tous les privilèges**). Notez les noms complets (avec le préfixe) et le mot de passe.
   Facultatif : vous pouvez importer d'avance toutes les tables avec `deploy/mybudgetway-structure.sql` (cPanel → **phpMyAdmin** → la base vide → **Importer**). Il contient la structure et la liste des migrations déjà passées, sans aucune donnée. Sinon, `/api/deploy` crée les tables lui-même.
3. Créez les secrets (section 1), puis envoyez sur `main` ou lancez **Actions → Production → Run workflow**.
4. Le premier envoi FTP est long (plusieurs milliers de fichiers dans `vendor`) : comptez 10 à 30 minutes. Les suivants n'envoient que les fichiers modifiés.
5. Le site crée alors son `.env` (clé `APP_KEY` neuve et votre `DEPLOY_TOKEN`) et répond **202**. Production s'arrête en rouge avec le message « Premier envoi : il reste DB_PASSWORD ». **C'est normal.**
6. cPanel → **Gestionnaire de fichiers** → **Paramètres** → cochez **Afficher les fichiers cachés** → `public_html/budget.surmyway.com/.env` → **Modifier** :
   - `DB_DATABASE=` le nom complet de la base ;
   - `DB_USERNAME=` le nom complet de l'utilisateur ;
   - `DB_PASSWORD=` son mot de passe (entre guillemets s'il contient des espaces ou un `#`).
   Enregistrez. **Ne touchez jamais à `APP_KEY`** : les données chiffrées en dépendent. Gardez une copie de ce `.env` en lieu sûr.
7. **Actions → Production → Run workflow**. Cette fois, le journal affiche `migrate : ok`, …, puis `/up : HTTP 200`.
8. Inscrivez-vous sur le site, puis donnez-vous le rôle d'administrateur avec l'installateur à usage unique (`docs/deploiement-hostpapa.md`, étape 7, option B) ou en base.

## 3. La tâche cron (une seule)

cPanel → **Avancé** → **Tâches Cron** → **Une fois par minute (\* \* \* \* \*)**, commande :

```
cd /home/VOTRE_COMPTE/public_html/budget.surmyway.com && php artisan schedule:run >> /dev/null 2>&1
```

`VOTRE_COMPTE` est le nom de votre compte cPanel (colonne de droite de cPanel, « Répertoire personnel » : `/home/VOTRE_COMPTE`). Si la tâche ne tourne pas en PHP 8.3, remplacez `php` par `/opt/alt/php83/usr/bin/php` ou `/opt/cpanel/ea-php83/root/usr/bin/php` (celui qui existe sur votre serveur).

Cette ligne fait tout : récurrents, paiements automatiques, taux de change, courriels en attente, purge. Deux minutes après, **Admin → Système** affiche « Dernière exécution du planificateur : il y a moins d'une minute ».

## 4. Si la mise en ligne échoue

Ouvrez le lancement en rouge dans **Actions** : le message en haut de la page dit ce qui a échoué, et le résumé affiche le journal renvoyé par le site.

| Message | Que faire |
|---|---|
| **Tests** en rouge | Rien n'est mis en ligne. La liste des tests en erreur est en haut de la page. Corrigez, puis renvoyez |
| Envoi FTPS en échec (connexion, login) | Vérifiez `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`. Si FTPS refuse, essayez `FTP_PROTOCOL` = `ftp`. Relancez : l'envoi reprend où il s'était arrêté |
| « Premier envoi : il reste DB_PASSWORD » (202) | Normal au premier envoi : section 2, étapes 6 et 7 |
| « Jeton refusé (404) » | `DEPLOY_TOKEN` de GitHub différent de la ligne `DEPLOY_TOKEN=` du `.env` du serveur : mettez la même valeur aux deux endroits. Ou bien les fichiers sont partis dans un autre dossier : vérifiez `FTP_DIR` |
| « Site injoignable » | Le domaine ne pointe pas encore sur HostPapa : ajoutez le secret `SITE_IP`. Sinon, vérifiez que le site s'ouvre dans un navigateur |
| `!! migrate : … Access denied` (500) | `DB_DATABASE`, `DB_USERNAME` ou `DB_PASSWORD` faux dans le `.env` du serveur (avec le préfixe cPanel). Corrigez, puis **Run workflow** |
| « /up en échec » | Les fichiers sont en ligne mais le site ne démarre pas. Ouvrez `storage/logs/laravel-AAAA-MM-JJ.log` (dernières lignes) dans le Gestionnaire de fichiers. Vérifiez aussi la version de PHP (8.3) |
| Le site montre une liste de fichiers ou une erreur 403 | La racine du domaine n'est pas `public_html/budget.surmyway.com`, ou le `.htaccess` manque à la racine du dossier : relancez Production |

**Revenir à une version précédente :** dans GitHub, annulez le commit fautif sur `main` (**Revert**) et envoyez : la version précédente repart en ligne après les tests. Les migrations déjà passées ne sont pas annulées.

**Bon à savoir :**
- Le `.env` du serveur n'est jamais envoyé ni écrasé (exclu de l'envoi) et n'est jamais dans GitHub.
- `/api/deploy` répond 404 à tout appel sans le bon jeton. Au tout premier appel seulement (pas encore de `.env`), il accepte le jeton reçu et l'écrit dans le `.env` : faites donc le premier envoi juste après avoir créé le dossier du site.
- Le compte HostPapa limite aussi le **nombre de fichiers**. La mise en ligne laisse donc de côté ce qui ne sert pas au site : documentation, tests et langues de dates inutilisées des bibliothèques (`scripts/prune-vendor.php`), `laravel/tinker`, `docs/`, Docker et les sources CSS/JS. `deploy-vendor.php` supprime aussi ces fichiers de `vendor` sur le serveur.
- La branche `production` contient exactement ce qui est en ligne (avec `vendor` et l'interface compilée). Ne la modifiez pas à la main.

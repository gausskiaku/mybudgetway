# Mettre MyBudgetWay en ligne chez HostPapa (budget.surmyway.com)

> **Nouveau : mise en ligne automatique depuis GitHub** (tests, envoi FTPS, base mise à jour, sans terminal) : voir [mise-en-ligne-automatique.md](mise-en-ligne-automatique.md). Le zip manuel ci-dessous reste possible.

Ce guide est pour quelqu'un qui n'est pas développeur. Il suit l'ordre exact des écrans de cPanel. Comptez environ une heure la première fois.

**Ce qu'il vous faut :**
- votre accès à cPanel chez HostPapa ;
- le fichier `mybudgetway-AAAAMMJJ-HHMM.zip`, créé sur votre ordinateur par le script `scripts\build-release.ps1` (voir l'étape 0) ;
- 10 minutes de patience pour le certificat SSL.

Rien n'est envoyé à des services externes, à une exception près : les taux de change officiels de la BCE (seulement des codes de devise comme « EUR » ou « CAD »). Vous pouvez la désactiver dans l'administration.

---

## 0. Préparer le fichier à envoyer (sur votre ordinateur)

1. Ouvrez PowerShell dans le dossier du projet (`C:\wamp64\www\budget`).
2. Lancez la commande ci-dessous. Le script compile l'interface, installe les composants PHP de production et crée le fichier zip.

   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\build-release.ps1
   ```
3. Le fichier apparaît dans `C:\wamp64\www\budget\dist\`. Il pèse environ 20 Mo.

Le zip ne contient **jamais** : le fichier `.env` (vos mots de passe), les tests, `node_modules`, `context.txt`, ni aucun classeur Excel ou fichier personnel. Seuls les fichiers enregistrés dans git sont inclus.

---

## 1. Créer le sous-domaine

1. cPanel → section **Domaines** → **Domaines** (ou **Sous-domaines** sur les anciennes versions).
2. **Créer un nouveau domaine** : tapez `budget.surmyway.com`.
3. **Racine du document (Document Root)** : tapez `mybudgetway/public`.
   - C'est le point le plus important. Seul le dossier `public` doit être visible sur Internet. Le reste (configuration, base de code, journaux) doit rester caché.
   - Si cPanel refuse ou impose `public_html/budget`, suivez le **plan B** à la fin de ce guide.
4. Validez avec **Soumettre**.

## 2. Activer le HTTPS (certificat SSL)

1. cPanel → **Sécurité** → **SSL/TLS Status** (ou **AutoSSL**).
2. Cochez `budget.surmyway.com`, puis cliquez sur **Run AutoSSL**. HostPapa installe un certificat gratuit (Let's Encrypt ou Sectigo) en quelques minutes.
3. Vérifiez qu'un cadenas vert apparaît en face du sous-domaine. Sans HTTPS, l'application refuse de démarrer (le contrôle `app:deploy-check` le signale).

## 3. Choisir la version de PHP et les extensions

1. cPanel → **Logiciel** → **Select PHP Version** (ou **MultiPHP Manager**).
2. Pour `budget.surmyway.com`, choisissez **PHP 8.3** (recommandé). **PHP 8.2** fonctionne aussi. N'utilisez pas 8.1 ni une version plus ancienne.
3. Onglet **Extensions** (dans « Select PHP Version »), cochez : `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, `gd`, `zip`, `intl`, `curl`, `dom`. La plupart sont déjà cochées.
4. Onglet **Options** (facultatif) : `memory_limit` à 256M et `upload_max_filesize` à 8M.

## 4. Créer la base de données MySQL

1. cPanel → **Bases de données** → **Bases de données MySQL**.
2. **Créer une base** : tapez `budget`. cPanel ajoute votre préfixe, par exemple `surmyway_budget`. **Notez le nom complet.**
3. **Ajouter un utilisateur** : tapez `budgetuser` et un mot de passe long (le générateur de cPanel convient). **Notez le nom complet de l'utilisateur et le mot de passe.**
4. **Ajouter l'utilisateur à la base** : choisissez les deux, puis cochez **TOUS LES PRIVILÈGES**.

## 5. Envoyer et décompresser l'application

1. cPanel → **Fichiers** → **Gestionnaire de fichiers**. Vous êtes dans votre dossier personnel (`/home/VOTRE_COMPTE`), **pas** dans `public_html`.
2. **Charger** (Upload) le fichier `mybudgetway-….zip`.
3. Clic droit sur le zip → **Extraire**. Un dossier `mybudgetway` apparaît, avec `app`, `public`, `vendor`, etc.
4. Supprimez le zip pour gagner de la place.
5. Vérifiez que la racine du sous-domaine (étape 1) pointe bien sur `mybudgetway/public`.

## 6. Créer le fichier `.env` (la configuration)

1. Dans `mybudgetway`, repérez `.env.production.example`. Pour voir les fichiers qui commencent par un point : **Paramètres** (en haut à droite) → cochez **Afficher les fichiers cachés**.
2. Clic droit → **Copier** → nommez la copie `.env` (dans le même dossier).
3. Clic droit sur `.env` → **Modifier**, puis remplacez les valeurs entre `< >` :

| Ligne | Que mettre | Pourquoi |
|---|---|---|
| `APP_NAME` | MyBudgetWay (ou votre nom) | Nom affiché, modifiable ensuite dans l'admin |
| `APP_ENV` | `production` | Mode serveur |
| `APP_KEY` | laissez vide pour l'instant | Créée à l'étape 7. **Ne la changez plus jamais** : vos données chiffrées en dépendent |
| `APP_DEBUG` | `false` | Sinon les erreurs montrent des détails internes |
| `APP_URL` | `https://budget.surmyway.com` | Adresse exacte, avec https |
| `APP_LOCALE` | `fr` | Langue par défaut |
| `LOG_CHANNEL` / `LOG_LEVEL` | `daily` / `warning` | Un journal par jour, gardé 14 jours |
| `DB_HOST` | `localhost` | La base est sur le même serveur |
| `DB_DATABASE` | ex. `surmyway_budget` | Nom complet noté à l'étape 4 |
| `DB_USERNAME` | ex. `surmyway_budgetuser` | Utilisateur noté à l'étape 4 |
| `DB_PASSWORD` | le mot de passe de l'étape 4 | Mettez-le entre guillemets s'il contient des espaces ou un `#` |
| `SESSION_*` | laissez tel quel | Sessions en base, cookie sécurisé (HTTPS) |
| `CACHE_STORE` | `database` | Fonctionne partout en mutualisé |
| `QUEUE_CONNECTION` | `database` | Les tâches en attente sont traitées par le cron (étape 9). Sans cron possible, mettez `sync` |
| `MAIL_*` | voir l'étape 11 | Valeurs de secours. Le réglage dans l'admin a la priorité |
| `INSTALL_TOKEN` | voir l'étape 7, option B | Seulement si vous n'avez pas SSH |

4. **Enregistrer.** Clic droit sur `.env` → **Permissions** → `640` (lisible seulement par vous et le serveur).

## 7. Créer les tables et le premier administrateur

### Option A : avec le Terminal de cPanel (le plus simple si disponible)

cPanel → **Avancé** → **Terminal**, puis tapez, une ligne à la fois :

```
cd ~/mybudgetway
php artisan key:generate --force
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan app:deploy-check
```

Pour créer le premier administrateur, inscrivez-vous normalement sur `https://budget.surmyway.com/register`, puis tapez dans le Terminal (en remplaçant l'adresse) :

```
php artisan tinker --execute="App\Modules\Identity\Models\User::where('email','vous@exemple.com')->update(['platform_role'=>'admin','email_verified_at'=>now()]);"
```

Si `php` n'est pas la bonne version dans le Terminal, utilisez `/opt/cpanel/ea-php83/root/usr/bin/php` à la place de `php`.

### Option B : sans SSH, avec l'installateur web à usage unique

1. **Clé** : sur votre ordinateur, dans `C:\wamp64\www\budget`, tapez la commande ci-dessous, puis copiez la ligne affichée (`base64:…`) dans `APP_KEY=` du `.env` du serveur.

   ```powershell
   php artisan key:generate --show
   ```
2. Dans `.env`, mettez `INSTALL_TOKEN=` suivi d'une longue suite d'au moins 32 lettres et chiffres (inventez-la, par exemple avec un gestionnaire de mots de passe).
3. Ouvrez `https://budget.surmyway.com/install/VOTRE_JETON`.
4. Cliquez sur **Créer les tables**, puis remplissez **Créer le premier administrateur** (8 caractères minimum, avec des lettres et des chiffres).
5. L'installateur **se désactive tout seul**, avec un fichier `storage/app/installed.lock`. Supprimez quand même la ligne `INSTALL_TOKEN` du `.env`.

## 8. Vérifier les droits des dossiers

Dans le Gestionnaire de fichiers, `mybudgetway/storage` et `mybudgetway/bootstrap/cache` doivent être en **755**, et leurs fichiers en **644**. Si vous voyez une erreur 500 au premier chargement, c'est souvent ici que ça se joue.

## 9. Ajouter la tâche cron (une seule ligne)

1. cPanel → **Avancé** → **Tâches Cron**.
2. Paramètre commun : **Une fois par minute (\* \* \* \* \*)**.
3. Commande (remplacez `VOTRE_COMPTE`) :

   ```
   cd /home/VOTRE_COMPTE/mybudgetway && php artisan schedule:run >> /dev/null 2>&1
   ```
   Si nécessaire, mettez le chemin complet de PHP 8.3 : `/opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run`.
4. Cette seule ligne fait tout :
   - les récurrents des 24 prochains mois ;
   - les paiements automatiques ;
   - les taux de change BCE ;
   - les courriels en attente (la file est traitée chaque minute, puis s'arrête) ;
   - la purge des espaces supprimés ;
   - le nettoyage des fichiers inutiles, chaque nuit à 3 h 30 (anciens journaux, sessions, caches expirés, fichiers temporaires, anciennes sauvegardes de mise en ligne sauf les 3 dernières).
5. Après deux minutes, **Admin → Système** doit afficher « Dernière exécution du planificateur : il y a moins d'une minute ».
6. **Important : sans cette ligne, les paiements automatiques ne sont jamais enregistrés** (un récurrent coché « Payé automatiquement » reste « prévu »), les récurrents ne sont plus prolongés et les courriels restent en attente. Si le cron s'arrête, **Admin → Système** affiche un avertissement en orange.

## 10. Premier tour dans l'administration

Connectez-vous avec le compte administrateur. Vous arrivez sur `/admin`.

- **Réglages → Image de marque** : nom, logo, couleur, **courriel de soutien** et **adresse du formulaire de contact**.
- **Réglages → Inscription et accès** : laissez la vérification du courriel activée.
- **Système** : vérifiez que la base est « OK » et que le planificateur tourne. Cliquez sur **Actualiser les taux de change**.

## 11. Configurer les courriels (SMTP HostPapa)

1. cPanel → **Courriel** → **Comptes de messagerie** → créez `budget@surmyway.com` avec un mot de passe.
2. Dans l'application : **Admin → Réglages → Courriel (SMTP)** :
   - Méthode : **SMTP** ;
   - Serveur : `mail.surmyway.com` ;
   - Port : **465** avec chiffrement **SSL** (ou **587** avec **TLS**) ;
   - Identifiant : l'adresse complète `budget@surmyway.com` ;
   - Mot de passe : celui de la boîte. Il est conservé chiffré et n'est jamais réaffiché ;
   - Expéditeur : `budget@surmyway.com`.
3. **Envoyer un courriel de test.** S'il n'arrive pas, regardez les courriels indésirables, puis vérifiez dans cPanel → **Délivrabilité des e-mails** que SPF et DKIM sont « valides » (bouton **Réparer** si besoin).

## 12. Activer la vérification en deux étapes (2FA)

1. Menu → **Profil et réglages** → **Vérification en deux étapes** → **Activer**. Scannez le code QR avec une application (Aegis, Google Authenticator, 1Password…).
2. **Admin → Réglages → Inscription et accès** → cochez **Vérification en deux étapes obligatoire pour les admins**.
3. La 2FA est aussi obligatoire pour télécharger la sauvegarde chiffrée de la base.

## 13. Sauvegardes

- **cPanel → Fichiers → Sauvegarde** (ou **JetBackup**) : téléchargez une sauvegarde complète une fois par mois, et avant chaque mise à jour. Elle contient le dossier `mybudgetway`, le `.env` et la base de données.
- **Dans l'application : Admin → Système → Sauvegarde du site**. « Tout le site » contient la base, les fichiers envoyés, le code et le `.env` (pas `vendor`, réinstallé par GitHub) ; la marche à suivre pour restaurer est dans `RESTAURER.txt`. « La base seulement » est plus légère. Elle produit un zip chiffré (AES-256) avec un mot de passe que vous choisissez au moment du téléchargement. Rangez-le hors du serveur, avec le mot de passe dans votre gestionnaire de mots de passe.
- **Gardez une copie du `.env`** (en lieu sûr). Sans la même `APP_KEY`, les données chiffrées d'une sauvegarde ne peuvent pas être relues.

## 14. Mettre à jour plus tard

1. Sur votre ordinateur, recréez le zip (étape 0).
2. Faites une sauvegarde cPanel (étape 13).
3. Admin → Réglages → **Mode maintenance** → activez-le, avec un message.
4. Dans le Gestionnaire de fichiers, renommez `mybudgetway` en `mybudgetway-ancien`.
5. Envoyez et extrayez le nouveau zip (dossier `mybudgetway`), puis copiez dedans :
   - le fichier `.env` ;
   - le dossier `storage/app` (images, logo, verrou d'installation) de l'ancien dossier.
6. Terminal :

   ```
   cd ~/mybudgetway && php artisan migrate --force && php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
   Sans Terminal, utilisez l'installateur. Remettez un `INSTALL_TOKEN`, supprimez `storage/app/installed.lock`, puis cliquez sur **Relancer les mises à jour**. N'utilisez pas l'étape « administrateur » : il existe déjà.
7. Désactivez le mode maintenance. Quand tout fonctionne, supprimez `mybudgetway-ancien`.

## 15. Dépannage

| Problème | Que faire |
|---|---|
| **Erreur 500** (page blanche) | Ouvrez `mybudgetway/storage/logs/laravel-AAAA-MM-JJ.log` (dernières lignes). Souvent : `.env` mal rempli, `APP_KEY` vide, droits de `storage` (étape 8) ou extension PHP manquante (étape 3). Lancez `php artisan app:deploy-check` |
| **« Please provide a valid cache path »** ou erreur de vue | Vérifiez que `storage/framework/views`, `cache` et `sessions` existent et sont en 755 |
| **Mauvaise version de PHP** | Erreur « requires php >= 8.2 » : refaites l'étape 3. Dans le cron et le Terminal, utilisez le chemin complet `/opt/cpanel/ea-php83/root/usr/bin/php` |
| **La page d'accueil affiche une liste de fichiers ou un « Index of »** | La racine du sous-domaine n'est pas sur `mybudgetway/public` : refaites l'étape 1, ou suivez le plan B |
| **Les courriels ne partent pas** | Admin → Réglages → Courriel → **Envoyer un courriel de test** : le message d'erreur s'affiche. Vérifiez le port (465 SSL ou 587 TLS), l'identifiant (adresse complète) et SPF/DKIM. Les courriels en attente partent avec le cron : vérifiez-le dans Admin → Système |
| **Les récurrents ou les paiements automatiques n'avancent pas** | Le cron ne tourne pas : Admin → Système → « Dernière exécution du planificateur ». Corrigez la ligne de l'étape 9 |
| **« Trop de tentatives »** | Attendez le nombre de minutes indiqué. Les limites d'inscription sont réglables dans Admin → Réglages → Inscription et accès |
| **Erreur de base de données** | Vérifiez `DB_DATABASE` et `DB_USERNAME` (avec le préfixe cPanel) et les privilèges de l'utilisateur (étape 4) |
| **Taux de change « jamais »** | Normal si le service est désactivé. Sinon : Admin → Système → **Actualiser les taux de change**. En cas d'échec, les taux restent saisissables à la main |

## Plan B : si la racine du sous-domaine ne peut pas être `mybudgetway/public`

Certains comptes imposent `public_html/budget` comme racine. Dans ce cas :

1. Gardez l'application **hors** de `public_html` : `/home/VOTRE_COMPTE/mybudgetway` (étape 5).
2. Copiez **le contenu** de `mybudgetway/public` (y compris `build`, `icons`, `.htaccess`) dans `public_html/budget`.
3. Remplacez `public_html/budget/index.php` par le fichier `deploy/sous-dossier/index.php` fourni. Il indique où se trouve l'application. Si votre dossier s'appelle autrement, adaptez la ligne `APP_DIR`.
4. Le fichier `.htaccess` placé à la racine de `mybudgetway` refuse tout accès web. Si le dossier de l'application était exposé par erreur, rien ne serait servi.
5. À chaque mise à jour, recopiez le dossier `public/build` vers `public_html/budget/build`.

## Bon à savoir

- **Pas de lien `storage:link` nécessaire** : le logo, les icônes et les images des objectifs sont servis par l'application elle-même. Cela fonctionne même si votre hébergement interdit les liens symboliques.
- **Pas de processus permanent** : tout passe par la ligne cron de l'étape 9, comme l'exige un hébergement mutualisé.
- **Données** : tout reste dans votre base MySQL chez HostPapa. Seuls des codes de devise sont envoyés au service de taux de change (désactivable).

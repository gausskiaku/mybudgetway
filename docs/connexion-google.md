# Connexion avec Google : mise en place

Le bouton « Continuer avec Google » apparaît sur les pages de connexion et d’inscription
dès que les deux clés Google sont dans le fichier `.env`. Sans elles, rien ne s’affiche.

## Comment ça marche

- **Nouvelle personne** : un compte est créé avec le nom et l’adresse Google, déjà confirmé.
  Aucun courriel d’activation n’est envoyé. L’espace personnel est créé tout de suite.
- **Compte existant avec la même adresse** : la personne est connectée à son compte
  (liaison automatique), à condition que Google ait confirmé l’adresse.
  Un compte qui attendait encore son lien d’activation est activé du même coup.
- Les règles de la connexion par mot de passe restent valables : compte suspendu refusé,
  compte supprimé depuis moins de 30 jours → page de restauration, double authentification
  toujours demandée, inscriptions fermées ou sur invitation respectées.
- Un compte créé avec Google n’a pas de mot de passe connu. La personne peut en choisir un
  avec « Mot de passe oublié ? ».

## 1. Créer l’application dans Google Cloud Console

1. Ouvrez <https://console.cloud.google.com/> avec le compte Google qui gérera le service.
2. En haut, choisissez un projet ou cliquez sur **Nouveau projet** (nom : `MyBudgetWay`).
3. Menu ☰ → **API et services** → **Écran de consentement OAuth** (ou **Google Auth Platform**).
   Cliquez sur **Commencer** et remplissez :
   - **Nom de l’application** : `MyBudgetWay`
   - **Adresse e-mail d’assistance** : votre adresse
   - **Audience** : **Externe**
   - **Coordonnées** : votre adresse, puis acceptez et **Créer**.
4. Dans **Audience**, cliquez sur **Publier l’application** (passer « En production »).
   Tant qu’elle reste « En test », seules les adresses ajoutées comme testeurs peuvent se connecter.
   Avec les seules informations demandées ici (nom, adresse, photo), Google ne demande pas de vérification.
5. Dans **Clients** (ou **Identifiants** → **Créer des identifiants** → **ID client OAuth**) :
   - **Type d’application** : **Application Web**
   - **Nom** : `MyBudgetWay`
   - **URI de redirection autorisés**, ajoutez les deux :
     - `https://budget.surmyway.com/auth/google/callback`
     - `http://localhost:8000/auth/google/callback` (pour l’essai sur le PC)
   - **Créer**.
6. Google affiche l’**ID client** et le **Code secret du client**. Copiez-les tout de suite :
   le code secret n’est montré qu’une fois (sinon, créez-en un nouveau dans le client).

L’adresse de retour est toujours `APP_URL` + `/auth/google/callback`. Si `APP_URL` change,
ajoutez la nouvelle adresse dans Google.

## 2. Enregistrer les clés

**Le plus simple : depuis l’administration.** Administration → Paramètres → **Connexion avec Google**,
collez l’ID client et le code secret, enregistrez. Le code secret est conservé chiffré et n’est jamais
réaffiché. La page indique si le bouton est actif et rappelle l’adresse de retour à déclarer chez Google.
Effet immédiat, sans mise en ligne.

**Ou dans `.env`** (utilisé quand les champs de l’administration sont vides).
Ces valeurs sont secrètes : **jamais dans Git**, seulement dans les fichiers `.env`.

```
GOOGLE_CLIENT_ID=123456789-xxxxxxxx.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=GOCSPX-xxxxxxxxxxxxxxxx
```

- **Sur le PC** : `C:\wamp64\www\budget\.env`.
- **Sur le serveur** : cPanel HostPapa → **Gestionnaire de fichiers** →
  `public_html/budget.surmyway.com/.env` → **Modifier**, ajoutez les deux lignes, enregistrez.

Le serveur garde ses réglages en cache. Ajoutez les clés **avant** la mise en ligne :
l’envoi automatique relit `.env`. Si vous les ajoutez après, la prochaine mise en ligne
les prendra en compte.

## 3. Vérifier

1. Ouvrez la page de connexion : le bouton « Continuer avec Google » est en haut.
2. Cliquez, choisissez votre compte Google : vous arrivez dans votre budget.

Messages possibles :

- *redirect_uri_mismatch* chez Google : l’adresse de retour n’est pas exactement celle
  enregistrée à l’étape 1.5 (https, sans barre finale). Les changements Google peuvent
  prendre quelques minutes.
- *Accès bloqué : l’application n’est pas vérifiée / en test* : l’application est restée « En test » (étape 1.4).

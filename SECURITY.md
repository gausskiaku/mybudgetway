# Security / Sécurité

MyBudgetWay holds personal financial data, so security reports are very welcome.

**Please do not open a public issue for a security problem.** Use GitHub's private
reporting instead: **Security** tab of this repository → **Report a vulnerability**.
We answer every report and will tell you when it is fixed.

---

MyBudgetWay contient des données financières personnelles : les signalements de sécurité
sont les bienvenus.

**N'ouvrez pas de ticket public pour un problème de sécurité.** Utilisez le signalement
privé de GitHub : onglet **Security** du dépôt → **Report a vulnerability**.
Nous répondons à chaque signalement et vous prévenons quand c'est corrigé.

## Running your own copy safely

- Keep it up to date: `git pull` then `docker compose up -d --build`.
- On the internet, always put it behind HTTPS and set `SESSION_SECURE_COOKIE=true`.
- Change the database passwords in `.env.docker` before the first start.
- Turn on two-step verification for the administrator account.
- Back up the database **and** `storage/app/docker/app_key` (without the key, encrypted data cannot be read).

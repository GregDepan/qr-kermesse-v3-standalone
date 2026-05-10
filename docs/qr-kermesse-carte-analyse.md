# Cartographie complète du plugin QR Kermesse V3 Standalone

## 1. Fichiers principaux et structure

- **qr-kermesse.php** : Fichier principal du plugin. Initialise toutes les classes, gère l'activation/désactivation, les hooks WordPress, l'autoloading, la configuration, les rôles, etc.
- **includes/** : Contient toutes les classes métier (admin, participants, database, email, sécurité, etc.).
- **templates/** : Contient les templates HTML/PHP pour l'admin et le front.
- **assets/** : Fichiers CSS et JS pour l'interface admin.
- **config-email.php** : (vide, probablement obsolète)
- **debug-*.php, test-*.php** : Fichiers de test ou debug, non utilisés en production.

## 2. Dépendances et relations entre fichiers

### qr-kermesse.php
- Charge toutes les classes de `includes/` (Database, Security, Cache, Logger, Notifications, Admin, Participants, Email, CSV_Import, Public, Scanner, API).
- Utilise les templates de `templates/` via les méthodes des classes Admin/Public.
- Dépend de WordPress (hooks, rôles, options, etc.).

### includes/
- **class-qr-kermesse-admin.php** : Gère toute l'admin (menus, pages, AJAX, participants, événements, emails, stats, etc.).
- **class-qr-kermesse-participants.php** : Gère les participants (CRUD, validation, stats, scans, etc.).
- **class-qr-kermesse-database.php** : Abstraction base de données (création, accès, requêtes, etc.).
- **class-qr-kermesse-email.php** : Gestion de l'envoi d'emails (SMTP, templates, logs, QR code image, etc.).
- **class-qr-kermesse-email-template.php** : Gestion des modèles d'emails personnalisés.
- **class-qr-kermesse-logger.php** : Logging interne (logs d'actions, erreurs, etc.).
- **class-qr-kermesse-security.php** : Sécurité (vérification, tokens, etc.).
- **class-qr-kermesse-cache.php** : Cache interne (optimisation).
- **class-qr-kermesse-scanner.php / scanner-public.php** : Gestion du scanner QR côté admin/public.
- **class-qr-kermesse-api.php** : API REST custom.
- **class-qr-kermesse-csv-import.php** : Import CSV de participants.
- **class-qr-kermesse-notifications.php** : Notifications internes.
- **admin-emails-page.php / admin-emails-tab.php** : Templates pour la gestion des emails dans l'admin.

### templates/
- Utilisés par les méthodes des classes Admin/Public pour afficher les pages admin (événements, participants, stats, etc.).
- Certains templates sont des helpers (admin-helpers.php), d'autres sont des pages de test (events-list-test.php).

### assets/
- **js/admin.js** : Scripts JS pour l'admin (AJAX, modals, etc.).
- **css/admin.css, qr-kermesse-modals.css** : Styles pour l'admin et les modals.

## 3. Fichiers/fonctions potentiellement obsolètes ou inutiles

- **config-email.php** : Fichier vide, à supprimer.
- **debug-participant.php, debug-events.php, test-email-simple.php, test-activation.php** : Fichiers de test/debug, non utilisés dans le flux normal du plugin. À archiver ou supprimer.
- **templates/events-list-test.php** : Template de test, non utilisé dans l'admin réelle. À supprimer si non utilisé.

## 4. Synthèse des dépendances

- `qr-kermesse.php` dépend de toutes les classes de `includes/`.
- Les classes `Admin`, `Participants`, etc. dépendent fortement de `Database`.
- Les templates sont appelés par les méthodes des classes admin/public.
- Les assets sont chargés par `enqueue_admin_scripts` dans `Admin`.

## 5. Recommandations

- **Supprimer ou archiver** :
  - `config-email.php`
  - `debug-participant.php`
  - `debug-events.php`
  - `test-email-simple.php`
  - `test-activation.php`
  - `templates/events-list-test.php` (si non utilisé)
- **Vérifier** : Si certains helpers/templates ne sont plus appelés, les retirer.
- **Documenter** : Ajouter un README pour la structure et la maintenance.

---

*Généré automatiquement le 23/06/2025 par audit du code source.*

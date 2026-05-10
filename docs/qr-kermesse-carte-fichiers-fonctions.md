# Liste détaillée des fichiers et fonctions du plugin QR Kermesse V3 Standalone

## Fichiers principaux et leur rôle

### Fichier principal
- **qr-kermesse.php** : Point d'entrée du plugin, singleton, initialise toutes les classes, hooks, autoload, activation/désactivation, rôles, etc.

### Dossier includes/
- **class-qr-kermesse-admin.php** : Toute la logique d'administration (menus, pages, AJAX, gestion participants/événements, stats, emails, etc.)
- **class-qr-kermesse-participants.php** : Gestion CRUD des participants, validation, stats, scans, etc.
- **class-qr-kermesse-database.php** : Abstraction base de données, création et accès aux tables, requêtes génériques.
- **class-qr-kermesse-email.php** : Gestion de l'envoi d'emails (SMTP, templates, logs, QR code image, etc.)
- **class-qr-kermesse-email-template.php** : Gestion des modèles d'emails personnalisés.
- **class-qr-kermesse-logger.php** : Logging interne (actions, erreurs, etc.)
- **class-qr-kermesse-security.php** : Sécurité (vérification, tokens, etc.)
- **class-qr-kermesse-cache.php** : Cache interne (optimisation)
- **class-qr-kermesse-scanner.php / scanner-public.php** : Gestion du scanner QR côté admin/public
- **class-qr-kermesse-api.php** : API REST custom
- **class-qr-kermesse-csv-import.php** : Import CSV de participants
- **class-qr-kermesse-notifications.php** : Notifications internes
- **admin-emails-page.php / admin-emails-tab.php** : Templates pour la gestion des emails dans l'admin

### Dossier templates/
- **participants-list.php, events-list.php, event-form.php, quota-requests.php, scanner.php, scanner-users.php, email-config.php, admin-helpers.php, participant-edit-form.php, qr-diagnostic.php** : Templates utilisés par l'admin pour afficher les pages et formulaires.
- **events-list-test.php** : Template de test, non utilisé en production.

### Dossier assets/
- **js/admin.js** : Scripts JS pour l'admin (AJAX, modals, etc.)
- **css/admin.css, qr-kermesse-modals.css** : Styles pour l'admin et les modals

### Fichiers divers
- **config-email.php** : Vide, obsolète
- **debug-participant.php, debug-events.php, test-email-simple.php, test-activation.php** : Fichiers de test/debug, non utilisés en production

## Fonctions principales par fichier (résumé)

- **qr-kermesse.php** :
  - Singleton QR_Kermesse_Plugin
  - Initialisation, activation, désactivation, hooks, autoload, gestion des rôles, accès aux composants
- **class-qr-kermesse-admin.php** :
  - Menus admin, pages, AJAX (add/update/delete participant, emails, stats, etc.)
  - Utilise les templates pour l'affichage
- **class-qr-kermesse-participants.php** :
  - CRUD participants, validation, stats, gestion des scans, champs obligatoires
- **class-qr-kermesse-database.php** :
  - Création et gestion des tables, requêtes génériques, accès aux données
- **class-qr-kermesse-email.php** :
  - Envoi d'emails, génération QR code image, logs, gestion SMTP
- **class-qr-kermesse-email-template.php** :
  - CRUD des templates d'emails personnalisés
- **class-qr-kermesse-logger.php** :
  - Logging actions/erreurs, nettoyage logs
- **class-qr-kermesse-security.php** :
  - Vérification sécurité, tokens
- **class-qr-kermesse-cache.php** :
  - Cache interne
- **class-qr-kermesse-scanner.php / scanner-public.php** :
  - Gestion du scanner QR côté admin/public
- **class-qr-kermesse-api.php** :
  - API REST custom
- **class-qr-kermesse-csv-import.php** :
  - Import CSV participants
- **class-qr-kermesse-notifications.php** :
  - Notifications internes

## Fichiers/fonctions à supprimer ou archiver
- **config-email.php** : Vide, à supprimer
- **debug-participant.php, debug-events.php, test-email-simple.php, test-activation.php** : Fichiers de test/debug, non utilisés dans le flux normal du plugin. À archiver ou supprimer
- **templates/events-list-test.php** : Template de test, à supprimer si non utilisé

## Conclusion
- Le cœur du plugin est bien structuré autour de qr-kermesse.php et des classes dans includes/
- Les fichiers de test/debug et certains templates ne sont plus nécessaires en production
- Un nettoyage de ces fichiers est recommandé pour alléger le code et éviter toute confusion

---
*Généré automatiquement le 23/06/2025 par audit du code source.*

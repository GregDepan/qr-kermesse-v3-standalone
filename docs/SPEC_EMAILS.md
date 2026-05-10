# 📧 Spécifications détaillées - Système d'emails avancé QR Kermesse V3

## 1. Mail d'accueil personnalisable

### Fonctionnalités
- Contenu du mail d'accueil éditable pour chaque événement (éditeur WYSIWYG ou HTML).
- Variables dynamiques disponibles : prénom, nom, email, date, lieu, quota, lien de l'événement, etc.
- Aperçu en temps réel du rendu.
- Suivi de l'envoi pour chaque participant (statut, date, erreurs).
- Relance manuelle possible en cas d'échec.

### Spécifications techniques
- Stockage du template dans la base de données, lié à l'ID de l'événement.
- Utilisation d'un système de variables dynamiques (ex : {{prenom}}, {{date}}, ...).
- Ajout d'une table `qrkermesse_email_logs` pour tracer chaque envoi (participant_id, event_id, type, statut, date, erreur).
- Interface d'édition dans l'admin (onglet ou section dédiée par événement).

---

## 2. Mail de rappel automatique

### Fonctionnalités
- Programmation d'un envoi automatique X jours avant la date de l'événement (paramétrable par événement).
- Possibilité d'activer/désactiver le rappel par événement.
- Contenu personnalisable (éditeur dédié).
- Variables dynamiques identiques au mail d'accueil.
- Suivi de l'envoi (statut, date, erreurs).

### Spécifications techniques
- Planification via WP-Cron (tâche quotidienne qui vérifie les événements à venir).
- Stockage du template dans la base, lié à l'événement.
- Ajout d'un champ "jours avant" dans la config événement.
- Log des envois dans `qrkermesse_email_logs` (type = reminder).

---

## 3. Mail de notification pour demandes de quota

### Fonctionnalités
- Envoi automatique d'un mail lors d'une demande d'ajout de quota invité :
  - En cas d'approbation : mail de confirmation avec nouveau quota.
  - En cas de refus : mail d'information avec motif (optionnel).
- Contenu personnalisable pour chaque cas (éditeur dédié).
- Variables dynamiques : prénom, nom, quota demandé, quota accordé, motif du refus, etc.
- Suivi de l'envoi (statut, date, erreurs).

### Spécifications techniques
- Stockage de deux templates (approbation/refus) par événement.
- Déclenchement de l'envoi lors de l'action d'approbation/refus dans l'admin.
- Log des envois dans `qrkermesse_email_logs` (type = quota_approved / quota_refused).

---

## 4. Personnalisation des contenus mails par événement

### Fonctionnalités
- Interface d'édition des templates mails pour chaque événement (onglets ou sections par type de mail).
- Aperçu en temps réel du rendu (WYSIWYG ou HTML).
- Variables dynamiques insérables facilement (liste ou boutons).
- Sauvegarde des templates dans la base de données, liés à l'événement.

### Spécifications techniques
- Nouvelle table `qrkermesse_email_templates` :
  - id, event_id, type (welcome, reminder, quota_approved, quota_refused), subject, body, last_update
- Chargement dynamique des templates selon l'événement et le type de mail.

---

## 5. Suivi des envois par participant

### Fonctionnalités
- Historique des mails envoyés à chaque participant (type, date, statut, erreurs).
- Affichage dans la fiche participant (admin).
- Relance manuelle possible en cas d'échec.
- Statut visuel (icône, couleur, tooltip).

### Spécifications techniques
- Utilisation de la table `qrkermesse_email_logs`.
- Affichage d'un tableau d'historique dans la fiche participant.
- Bouton de relance si statut = erreur.

---

## 6. Sécurité & conformité

- Utilisation des nonces et permissions WordPress pour la gestion des mails.
- Journalisation des envois et erreurs pour audit.
- Respect du RGPD (opt-out, logs, suppression sur demande).

---

## ARCHITECTURE TECHNIQUE PROPOSÉE

### Tables MySQL

1. `qrkermesse_email_templates`
   - id (PK)
   - event_id (FK)
   - type (ENUM: welcome, reminder, quota_approved, quota_refused)
   - subject (VARCHAR)
   - body (TEXT)
   - last_update (DATETIME)

2. `qrkermesse_email_logs`
   - id (PK)
   - participant_id (FK)
   - event_id (FK)
   - type (ENUM: welcome, reminder, quota_approved, quota_refused)
   - status (ENUM: sent, error, pending)
   - sent_at (DATETIME)
   - error_message (TEXT)

### Planification & hooks
- Utilisation de WP-Cron pour les rappels automatiques.
- Hooks sur validation/refus de quota pour déclencher les mails.
- Hooks sur ajout participant pour mail d'accueil.

### Interface admin
- Onglet "Emails" dans la gestion d'événement.
- Éditeur de template par type de mail.
- Liste des envois par participant dans la fiche admin.
- Boutons de relance et logs détaillés.

---

## Prochaines étapes
- Valider ces specs ensemble.
- Découper le développement en sous-tâches.
- Démarrer par la structure de base (tables, modèles, interface admin minimale).

# 📋 Découpage du développement - Système d'emails avancé QR Kermesse V3

## 1. Structure de base (DB & modèles)
- [x] Créer la table `qrkermesse_email_templates` (migration SQL)
- [x] Créer la table `qrkermesse_email_logs` (migration SQL)
- [x] Créer les classes PHP pour gérer les templates et logs (CRUD)

## 2. Interface d'administration
- [x] Ajouter un onglet "Emails" dans la gestion d'événement
- [x] Créer l'éditeur de template pour chaque type de mail (accueil, rappel, quota)
- [x] Permettre l'insertion de variables dynamiques dans les templates (dont {{qr_image}}, {{qr_code}}, {{lien_modification}}...)
- [x] Aperçu en temps réel du rendu du mail (avec données réalistes, bouton de modification, QR code, etc.)
- [x] Proposer des modèles d'emails préremplis pour chaque type
- [x] Sauvegarde des templates par événement et type (robuste, fiable)

## 3. Envoi des mails
- [ ] Intégrer l'envoi du mail d'accueil à l'icone enveloppe dans la liste des participants (template personnalisé)
- [ ] Implementer l'envoi des mails de bienvenue en masse
- [ ] Planifier l'envoi automatique du mail de rappel via WP-Cron (X jours avant l'événement)
- [ ] implementer l'envoi de mails de rappel en masse
- [x] Déclencher l'envoi des mails de quota lors de l'approbation/refus (admin)
- [x] Gérer l'insertion des variables dynamiques dans chaque mail (y compris {{qr_image}}, {{qr_code}}, {{lien_modification}})
- [x] Gérer les erreurs d'envoi et les logs

## 4. Suivi et historique
- [ ] Afficher l'historique des mails envoyés dans la fiche participant (admin)
- [ ] Afficher le statut visuel (icône, couleur, tooltip) pour chaque envoi
- [ ] Permettre la relance manuelle d'un mail en cas d'échec

## 5. Sécurité & conformité
- [ ] Ajouter les nonces et permissions WordPress sur toutes les actions mails
- [ ] Journaliser tous les envois et erreurs pour audit
- [ ] Prévoir l'opt-out et la suppression des logs sur demande (RGPD)

## 6. Tests & validation
- [ ] Tester chaque type de mail (accueil, rappel, quota)
- [ ] Vérifier la personnalisation et l'insertion des variables (aperçu et envoi)
- [ ] Vérifier la planification et l'envoi automatique (WP-Cron)
- [ ] Vérifier l'affichage et la relance dans l'admin

---

> Ce plan servira de checklist pour le développement et le suivi de l'avancement

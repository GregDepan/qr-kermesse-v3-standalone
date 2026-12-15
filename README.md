# QR Kermesse V3 Standalone

Un plugin WordPress complet pour la gestion d'événements de type kermesse : inscriptions des familles par code d'invitation, QR codes personnels, scanner d'entrée, quotas d'invités et files de validation centralisées.

**Dernière version : 3.0.47** — [Notes de version](https://github.com/GregDepan/qr-kermesse-v3-standalone/releases)

## 🎪 Administration « V4 » (surcouche simplifiée, beta)

À partir de la 3.0.47, le plugin embarque une **surcouche d'administration** activable par option
(`qrk_v4_enabled`, désactivée par défaut — la mise à jour ne change rien tant qu'elle n'est pas activée).
Elle ne réécrit rien : menus et écrans refaits, moteur et données identiques. Voir [doc/V4.md](doc/V4.md).

- **Menu « Kermesse »** : Accueil · + Nouvel événement · Événements · Dossiers · Emails · Statistiques · Entrée (scanner)
- **Assistant de création** en 3 questions (infos / mode d'inscription : code d'invitation, import CSV ou saisie manuelle / emails) avec reprise des dossiers d'un événement précédent
- **Dossiers unifiés** : onglets À valider · Dossiers famille · Suivi participants · Historique — quotas et participants fusionnés, historique de quota par participant
- **Hub Emails** : expéditeur/SMTP + état des templates par déclencheur
- **Design admin unifié** : palette native WordPress, plus de dégradés/violet, style partagé entre toutes les pages
- **Scanner public refait** : design flat sobre, fonctionnalités inchangées
- L'ancien menu reste accessible par URL directe (deep-links préservés)

## ✨ Fonctionnalités

### Événements
- 🎪 **Création d'événements** avec formulaire en 6 sections (général, dates, invités/quotas, inscription des parents, reprise des participants, champs obligatoires)
- 📋 **Reprise des participants** d'un événement précédent à la création : inscrits, dossiers famille (enfants, invités), nouveaux QR codes, inscription du nouvel événement ouverte
- ✍️ **Auto-inscription des parents** par code d'invitation (`?inscription_kermesse=CODE`) avec deux modes : dossier famille (avec validation) ou enfant simple
- 📅 Date limite d'inscription par événement

### Inscriptions & validations
- 📥 **Page unifiée « Validations »** : dossiers famille en attente, modifications proposées par les parents et demandes de quota réunis dans une seule file (onglets : À valider · Dossiers · Quotas · Historique)
- 👨‍👩‍👧 **Modèle famille** : adulte 1 + adulte 2, enfants avec classes, invités nommés (l'adulte 1 se porte garant), école/classe
- ✏️ **Correction admin des dossiers** : ajouter/retirer un enfant oublié, corriger un email — synchronisation automatique du participant et de son quota QR si le dossier est déjà approuvé
- 🔄 **Modifications parentales** : le parent propose une modification depuis son lien de modification ; diff avant/après dans l'admin, application en un clic, données actives en attendant la décision
- 🎟️ **Demandes de quota** : approbation/rejet avec email de confirmation automatique (protection anti-spam 1 email/minute)
- ⚡ **Actions en masse** multi-types (approuver dossiers + modifications + quotas en un clic)

### Participants & QR
- 👥 **Gestion des participants** avec source (admin / auto-inscription / famille), école, classe, quotas
- 📱 **QR codes uniques** par participant, envoi par email (2 adultes du dossier si distincts)
- 🔗 **Lien de modification** valable 1 an par participant (modifie son dossier ou son quota)
- 🖥️ **Scanner intégré** dans le navigateur (caméra), suivi des entrées

### Emails
- ✉️ **Templates d'emails** éditables par événement (bienvenue, validation, quota approuvé/refusé…)
- ⚙️ **Page « Config emails »** : SMTP optionnel, nom d'expéditeur par défaut = titre du site
- 🛡️ Rate-limiting des envois et verrous anti-doublon

### Administration
- 🏠 **Tableau de bord** avec cartes de statistiques cliquables, actions rapides et alertes contextuelles
- 🔑 **Codes d'inscription** par groupe scolaire (génération 1-50, quotas d'usage, expiration, lien copiable)
- 🕐 **Historique** complet des décisions (dossiers et quotas)

## 🚀 Installation

1. Téléchargez le zip de la dernière release : [Releases](https://github.com/GregDepan/qr-kermesse-v3-standalone/releases)
2. **Extensions → Ajouter → Téléverser une extension** dans WordPress
3. Activez le plugin
4. Ouvrez **QR Kermesse** dans le menu d'administration

## 📋 Prérequis

- **WordPress** : 5.0 ou supérieur (multisite supporté)
- **PHP** : 7.4 ou supérieur (testé jusqu'à PHP 8.2)
- **Extensions PHP** : GD (QR codes), cURL

## 🛠️ Démarrage rapide

1. **Événements → Ajouter** : créez votre événement (cochez « Auto-inscription » si les parents s'inscrivent seuls)
2. **Codes d'inscription** : générez les codes par groupe scolaire et distribuez les liens
3. **Validations** : validez les dossiers famille qui arrivent (les QR codes partent par email automatiquement)
4. Le jour J : **Scanner** pour pointer les entrées

Voir [QUICK_START.md](QUICK_START.md) pour le guide détaillé.

## 🔧 Structure du plugin

```
qr-kermesse-v3-standalone/
├── assets/                  # CSS, JS
├── includes/                # Classes PHP (admin, public, database, email, security…)
├── languages/               # Traductions
├── templates/               # Vues admin (validations, event-form, families, quota-requests…)
├── tests/                   # Tests de régression PHP
├── update.json              # Métadonnées de mise à jour automatique
└── qr-kermesse.php          # Fichier principal
```

## 🗄️ Base de données

Tables préfixées `qr_kermesse_` : `events`, `participants`, `families`, `family_children`, `family_guests`, `registration_codes`, `participant_requests`, `email_templates`… Les migrations sont automatiques à l'activation et à la mise à jour.

## 🔄 Mise à jour automatique

Le plugin expose `update.json` : les sites WordPress installés via le zip peuvent vérifier les mises à jour depuis la release GitHub.

## 🤝 Contribution

1. Fork le projet
2. Créez une branche pour votre fonctionnalité
3. Commitez vos changements
4. Ouvrez une Pull Request

## 🐛 Support

Les rapports de bugs et suggestions passent par les [Issues GitHub](https://github.com/GregDepan/qr-kermesse-v3-standalone/issues).

## 📄 License

GPL v2 ou supérieure. Voir [LICENSE](LICENSE).

## 🔗 Liens

- **GitHub** : https://github.com/GregDepan/qr-kermesse-v3-standalone
- **Releases** : https://github.com/GregDepan/qr-kermesse-v3-standalone/releases
- **Issues** : https://github.com/GregDepan/qr-kermesse-v3-standalone/issues

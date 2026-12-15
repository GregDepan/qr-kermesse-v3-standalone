# 🚀 Guide de Démarrage Rapide — QR Kermesse V3

## Installation

1. Téléchargez le zip de la dernière [release](https://github.com/GregDepan/qr-kermesse-v3-standalone/releases)
2. WordPress → **Extensions → Ajouter → Téléverser une extension**
3. Activez **QR Kermesse V3 Standalone**
4. Le menu **QR Kermesse** apparaît dans la barre d'administration

> Les tables de base de données sont créées/migrées automatiquement à l'activation.

## Configuration initiale

### 1. Créer l'événement
**QR Kermesse → Événements → Ajouter**
- Nom, dates, lieu
- **Auto-inscription des parents** : cochez pour permettre l'inscription par code d'invitation ; choisissez le type de formulaire (dossier famille ou enfant simple)
- **Reprise des participants** : pour un événement ultérieur, sélectionnez l'événement précédent — les inscrits et dossiers famille sont copiés avec de nouveaux QR codes, et l'inscription reste ouverte

### 2. Distribuer les codes
**QR Kermesse → Codes d'inscription**
- Choisissez l'événement, générez 1 à 50 codes avec un libellé de groupe scolaire, un nombre d'usages max et une expiration
- Copiez le **lien d'invitation** complet (bouton 📋) et distribuez-le aux familles

### 3. Configurer les emails
**QR Kermesse → Config emails**
- Le nom d'expéditeur par défaut est le titre du site ; un SMTP optionnel peut être configuré
- Les templates (bienvenue, validation, quota…) sont éditables par événement depuis **Paramètres**

## Le quotidien : la page « Validations »

**QR Kermesse → Validations** centralise tout ce qui attend une décision :

| Onglet | Contenu |
|---|---|
| 📥 **À valider** | La file unifiée : dossiers famille en attente + modifications proposées par les parents + demandes de quota, du plus récent au plus ancien |
| Dossiers famille | La liste complète des dossiers (tous statuts) avec actions en masse, édition (✏️ Corriger) et diff des propositions |
| Quotas | La page complète des demandes de quota (filtres, modales, actions en masse) |
| 🗂️ Historique | Toutes les décisions passées (dossiers et quotas) |

Dans l'onglet « À valider » :
- **Chevron ›** : déplie le détail (adultes, enfants avec classes, invités, total)
- **✔ Valider / ✔ Appliquer / ✔ Approuver** : la décision en un clic (QR code envoyé par email aux 2 adultes du dossier)
- **✏️ Corriger** : ouvre l'édition admin du dossier (ajouter un enfant oublié, corriger un email)
- **Sélection multiple** : cochez plusieurs lignes de types différents et approuvez tout en un clic

## Participants & QR codes

- **Participants** : liste filtrable par événement, colonnes source (Admin / Self / Famille), école, classe
- Chaque participant a un **QR code unique** et un **lien de modification** valable 1 an (envoyé par email ; renvoi possible depuis la fiche)
- Les parents modifient leur dossier ou demandent un quota via ce lien — la demande arrive dans « Validations »

## Le jour J : le scanner

**QR Kermesse → Scanner** (ou utilisateurs dédiés : **Utilisateurs Scanner**)
- Autorisez la caméra, scannez : validation instantanée et historique des entrées

## Interface « V4 » (optionnelle, beta)

Depuis la 3.0.47, un menu admin simplifié est disponible :

1. **Activer** : `update_option('qrk_v4_enabled', '1')` (phpMyAdmin → wp_options, ou WP-CLI).
   Désactivation : valeur `'0'`.
2. **Menu Kermesse** : Accueil · + Nouvel événement · Événements · Dossiers · Emails ·
   Statistiques · Entrée (scanner).
3. **Créer un événement** : cliquez « + Nouvel événement » → assistant en 3 questions.
   Choisissez le mode d'inscription (code d'invitation, import CSV ou saisie manuelle) ;
   éventuellement « Reprendre les dossiers d'un événement précédent ».
4. **Suivre** : Dossiers → onglets « À valider » (dossiers, modifications, quotas en attente)
   et « Suivi participants » (liste complète + historique de quota par participant).
5. **Emails** : hub « Emails » pour l'expéditeur/SMTP et l'état des templates.
6. **Jour J** : « Entrée (scanner) » ouvre la page publique /scanner (design refait).

Détails : [doc/V4.md](doc/V4.md).

## Permissions

- **Administrateur** : toutes les fonctionnalités
- Les pages « Utilisateurs Scanner » créent des comptes scanner limités

## Support

- 🐛 [Signaler un bug](https://github.com/GregDepan/qr-kermesse-v3-standalone/issues)
- 📖 [README complet](README.md) · 📝 [CHANGELOG](CHANGELOG.md) · 🤝 [CONTRIBUTING](CONTRIBUTING.md)

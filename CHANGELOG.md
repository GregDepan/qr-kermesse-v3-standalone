# Changelog

Toutes les modifications notables de ce projet seront documentées dans ce fichier.

## [3.0.46] - 2026-12-15

### Modifié
- **Onglet Quotas simplifié** : la liste complète des demandes dans le style unifié de la file « À valider » (statut, participant, quota demandé, raison, événement, date, actions) — les cartes de stats et l'ancienne mise en page lourde disparaissent ; l'endpoint AJAX validé est inchangé
- **Nouvel onglet Participants** : la page complète de gestion des participants intégrée dans la vue à onglets (même moteur, bannière restylée en carte claire, sélection d'événement conservée dans l'onglet)
- Navigation unique : les pastilles de l'en-tête sont retirées (les onglets suffisent)

## [3.0.45] - 2026-12-15

### Retiré
- Les notices « 💡 Information » (templates d'emails) et « 🔒 Code validé » ne s'affichent plus sur l'onglet Quotas de la page Validations

## [3.0.44] - 2026-12-15

### Modifié
- **En-tête refait** : bandeau violet supprimé → titre sobre + sous-titre, accès rapides en pastilles à droite, onglets natifs WordPress (plus de doublon de navigation)
- Les titres en majuscules collés dans les onglets Dossiers et Quotas sont retirés
- L'onglet Dossiers signale les participants d'un événement qui n'ont pas de dossier famille (ancien système ou création admin) avec un lien vers Participants

## [3.0.43] - 2026-12-15

### Corrigé / Modifié
- Page « Validations » en **pleine largeur** : la classe « .card » entrait en collision avec le CSS natif de WordPress (max-width 520px) → renommée
- **Présentation unifiée entre onglets** : cartes blanches arrondies, en-têtes de tableaux gris clair, badges de statut pastille, stats harmonisées — file « À valider », Dossiers et Quotas partagent le même style
- Le filtre d'événement de l'onglet Dossiers reste dans la vue à onglets **même si l'URL arrive sans le paramètre d'intégration** (tableau de bord, ancien signet)

## [3.0.42] - 2026-12-15

### Corrigé
- Le filtre d'événement et les actions de l'onglet Dossiers ne sortent plus de la vue à onglets
- En-têtes internes en double masqués dans les onglets Dossiers et Quotas

## [3.0.41] - 2026-12-15

### Ajouté
- **Page unifiée « Validations »** : dossiers famille en attente, modifications proposées par les parents et demandes de quota réunis dans une seule file avec onglets (À valider · Dossiers · Quotas · Historique)
- Actions en masse multi-types dans la file unifiée (dossiers + modifications via POST, quotas via l'endpoint AJAX validé `qr_kermesse_approve_request`)
- Filtres événement / type / recherche dans la file unifiée, aperçu dépliable des dossiers et diff avant/après des modifications
- Historique lisible des dossiers traités et des quotas traités
- Menu : entrée unique « Validations » ; les anciennes pages restent routables (deep-links) mais masquées

## [3.0.40] - 2026-12-15

### Modifié
- Refonte complète du formulaire d'événement : 6 sections correctement imbriquées, JavaScript consolidé
- Suppression du champ « Nombre maximum de participants » (jamais enregistré en base)
- La règle « 30 jours max » ne s'applique plus en édition d'un événement déjà plus long

## [3.0.39] - 2026-12-15

### Ajouté
- **Reprise des participants** d'un événement précédent à la création d'un événement : inscrits + dossiers famille (enfants, invités) copiés, nouveaux QR codes et liens de modification (1 an), emails marqués à renvoyer, inscription du nouvel événement ouverte

## [3.0.38] - 2026-12-15

### Ajouté
- Édition admin des dossiers famille (bouton ✏️ Modifier) : adultes, email titulaire, ajout/retrait d'enfants ; synchronisation automatique du participant famille (nom, email, quota) si le dossier est approuvé
- Garde-fous : proposition parentale en attente à traiter d'abord, email unique par événement

## [3.0.37] - 2026-12-14

### Ajouté
- Envoi du mail de bienvenue avec QR aux deux adresses adultes d'un dossier famille (si distinctes)
- Page « Config emails » : nom d'expéditeur par défaut = titre du site ; corrections de structure du formulaire

## [3.0.0] - 2025-06-19

### Ajouté
- Refonte complète du plugin en version standalone
- Interface d'administration moderne, scanner QR intégré, gestion des événements et participants, QR codes automatiques, statistiques temps réel, support multilingue, API REST

### Sécurité
- Validation et sanitisation de tous les inputs
- Protection contre les attaques XSS et CSRF
- Gestion sécurisée des permissions utilisateur

## [Format]

Le format est basé sur [Keep a Changelog](https://keepachangelog.com/fr/1.0.0/),
et ce projet adhère au [Semantic Versioning](https://semver.org/spec/v2.0.0.html).


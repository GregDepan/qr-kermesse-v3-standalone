# Changelog

Toutes les modifications notables de ce projet seront documentées dans ce fichier.

## [3.0.51] - 2026-12-16

### Modifié
- Scanner : **inchangé** (retour à la version 3.0.49 — la saisie libre de décompte
  introduite en 3.0.50 a été annulée).

## [3.0.50] - 2026-12-16

### Ajouté
- Scanner : **saisie libre du nombre d'invités** quand le quota restant dépasse 10
  (indispensable pour les comptes « bouche-trou » à gros quota : décompte exact
  de n'importe quel nombre via champ + OK ou touche Entrée, en plus des boutons
  1-10 / 15 / 20 / 30 / TOUT).

## [3.0.49] - 2026-12-16

### Ajouté
- **Email facultatif pour les participants** (entrée le jour J sans adresse mail) :
  - Import CSV : la colonne Email devient **optionnelle** — les lignes sans email sont
    importées (email NULL en base, la contrainte UNIQUE (event_id, email) accepte plusieurs
    NULL) ; la colonne Nom devient le minimum requis.
  - Ajout manuel d'un participant : champ Email facultatif (plus de `required`).
  - Migration base 3.5.0 : colonne `email` de `participants` passée en nullable
    (exécutée à l'ouverture de la page Dossiers/Validations).
  - Scanner : recherche par nom inchangée, affichage « sans email » à la place de « null » ;
    décompte d'invités identique (il s'appuie sur le QR, généré même sans email).

## [3.0.48] - 2026-12-15

### Ajouté
- **Bascule d'interface en un clic** : plus besoin de toucher à la base pour activer
  l'interface Kermesse (V4).
  - Interface ancienne active : notice « Nouvelle interface Kermesse disponible » avec
    bouton **Activer l'interface Kermesse** sur toutes les pages QR Kermesse.
  - Interface Kermesse active : lien discret « Revenir à l'ancienne interface » sous le
    titre du tableau de bord.
  - Bascules illimitées dans les deux sens ; le clic redirige directement sur le tableau
    de bord de la nouvelle interface (et inversement). Sécurisé (nonce + capability
    `manage_options`), même option `qrk_v4_enabled` sous le capot.

## [3.0.47] - 2026-12-15

### Refonte « V4 » — administration simplifiée (surcouche beta)
La V4 est une **surcouche d'administration** construite sur le moteur V3 validé : aucune
réécriture de la logique métier (approbations, endpoint AJAX quotas, envoi d'emails, QR codes,
scanner restent inchangés). Elle s'active par option et reste réversible.

#### Ajouté
- **Menu « Kermesse »** simplifié : Accueil · + Nouvel événement · Événements · Dossiers ·
  Emails · Statistiques · Entrée (scanner). L'ancien menu QR Kermesse est masqué en CSS
  quand la V4 est active — toutes les anciennes pages restent accessibles par URL directe
  (deep-links préservés, pas de remove_submenu_page).
- **Assistant de création d'événement** (`page=qr-kermesse-wizard`) en 3 questions :
  ① infos (nom, dates max +30 jours, lieu), ② mode d'inscription :
  *Code d'invitation* (génère les codes + lien copiable `/?inscription_kermesse=CODE`),
  *Import d'une liste* (CSV sur la page Participants), *Sans inscription* (tout en admin) ;
  ③ emails (templates par défaut). Statut créé = `active`, require_approval = 1.
- **Reprise des dossiers** d'un événement précédent dans l'assistant : réutilise le moteur
  `copy_participants()` (3.0.39) — inscrits + dossiers famille (enfants, invités) copiés.
- **Hub Emails** (`qr-kermesse-v4-emails`) : expéditeur/SMTP en tête (toujours visible) +
  état des templates par déclencheur (Personnalisé / Par défaut), éditeurs existants inchangés.
- **Page Événements refaite** : tableau sobre unifié (badges de statut, recherche conservée,
  boutons « assistant » + « formulaire complet »).
- **Page Statistiques** intégrée au menu V4 (déjà existante, auparavant inaccessible dans le
  menu allégé).

#### Modifié
- **Onglets « Validations » réorganisés** : À valider · Dossiers famille · **Suivi participants**
  · Historique. Quotas et Participants sont **fusionnés** en un seul onglet « Suivi participants »
  (les infos communes vivent à un seul endroit) ; la table des participants embarque
  l'historique des demandes de quota par participant (badge 📋 n sur la cellule Quota + modal
  timeline date / ancien→nouveau / motif / statut). Les demandes en attente restent traitées
  dans « À valider » uniquement ; `tab=quotas` reste routable par compat (deep-links) et est
  mappé sur l'onglet participants.
- **Auto-sélection d'événement** sur Suivi participants (comme les autres pages : un seul
  événement en cours actif/brouillon → affichage direct, les terminés ne comptent pas ; le
  sélecteur reste visible).
- **Sélection d'événement en menu déroulant** partout (les grilles de cartes événement sont
  remplacées deux fois à la demande).
- **Design admin unifié** : palette native WordPress (bleu #2271b1 / gris) — tout accent violet
  banni (83 occurrences remplacées) ; classes partagées dans `assets/css/admin.css`
  (`.qrk-pagehead`, `.qrk-card`, `.qrk-tabs`, tables rayées, badges) ; plus de bandeaux à
  dégradés, plus de doublon de navigation ; titre affiché une seule fois.
- **Scanner public refait** : design flat sobre (fond gris neutre, carte blanche, en-tête sombre,
  boutons natifs bleu/rouge, résultats de scan en teintes plates) — fonctionnalités et moteur
  html5-qrcode inchangés ; page de connexion harmonisée.
- **Nettoyage de la suite de tests** : `tests/test-dashboard.php` supprime automatiquement ses
  données à la fin du run (préfixe « Kermesse Dashboard ») — ne pollue plus la base de test.

#### Correction
- Doublon d'accueil (2× H1) sur le menu top-level V4 (sous-page de même slug interdite).
- Menu V4 invisible (« La page demandée n'existe pas ») : la classe V4 doit être chargée dans
  la liste `load_feature_classes()` — l'autoloader seul ne suffit pas pour une classe du menu.
- Contrainte UNIQUE (event_id, email) sur les participants : l'approbation d'un dossier famille
  réutilise le participant existant au lieu d'échouer sur « Duplicate entry ».
- Nom d'expéditeur des emails : vide ou défaut « QR Kermesse » → titre du site ; une config
  personnalisée reste respectée.
- Champ required masqué sur SMTP (validation HTML5 bloquait la sauvegarde) : validation
  serveur à la place ; structure du formulaire email-config rééquilibrée.

#### Activation
- Option `qrk_v4_enabled` (1 = surcouche V4, 0 = admin V3 classique). En 3.0.47 la V4 reste
  désactivée par défaut sur les sites existants : la mise à jour ne change rien tant que
  l'option n'est pas activée. Documentation complète : [doc/V4.md](doc/V4.md).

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


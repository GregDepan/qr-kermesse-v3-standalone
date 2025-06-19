# 🚀 Guide de Démarrage Rapide - QR Kermesse V3

## Installation Rapide

### 1. Téléchargement
```bash
git clone https://github.com/VOTRE-USERNAME/qr-kermesse-v3-standalone.git
cd qr-kermesse-v3-standalone
```

### 2. Installation des dépendances
```bash
# Dépendances PHP
composer install

# Dépendances JavaScript (optionnel)
npm install
```

### 3. Installation WordPress
1. Copiez le dossier dans `/wp-content/plugins/`
2. Activez le plugin dans l'administration WordPress
3. Configurez dans **QR Kermesse** → **Réglages**

## Configuration Initiale

### 1. Première utilisation
1. **Administration** → **QR Kermesse** → **Réglages**
2. Configurez les paramètres de base
3. Créez votre premier événement

### 2. Permissions
- **Administrateur** : Toutes les fonctionnalités
- **Éditeur** : Gestion des événements et participants
- **Auteur** : Consultation des données

### 3. Scanner QR
- Accédez à **QR Kermesse** → **Scanner**
- Autorisez l'accès à la caméra
- Commencez à scanner !

## Fonctionnalités Principales

### 🎪 Gestion d'Événements
- Création d'événements multiples
- Configuration des quotas
- Gestion des places disponibles

### 👥 Participants
- Inscription manuelle ou import CSV
- Génération automatique de QR codes
- Suivi en temps réel

### 📱 Scanner
- Scanner web intégré
- Validation instantanée
- Historique des scans

### 📊 Rapports
- Statistiques en temps réel
- Export des données
- Rapports personnalisés

## Développement

### Structure du code
```
qr-kermesse-v3-standalone/
├── includes/          # Classes PHP principales
├── assets/           # CSS, JS, images
├── templates/        # Templates de vues
└── languages/        # Traductions
```

### Commandes utiles
```bash
# Tests de code
composer run cs

# Correction automatique
composer run cbf

# Tests unitaires
composer run test

# Build assets
npm run build
```

## Support

### 🐛 Problèmes ?
1. Vérifiez les [Issues GitHub](https://github.com/VOTRE-USERNAME/qr-kermesse-v3-standalone/issues)
2. Consultez la [documentation complète](README.md)
3. Créez une nouvelle issue si nécessaire

### 💡 Besoin d'aide ?
- **Documentation** : [README.md](README.md)
- **Contribution** : [CONTRIBUTING.md](CONTRIBUTING.md)
- **Changelog** : [CHANGELOG.md](CHANGELOG.md)

## Liens Rapides

- 📖 [Documentation complète](README.md)
- 🔧 [Guide de contribution](CONTRIBUTING.md)
- 📝 [Historique des versions](CHANGELOG.md)
- 🐛 [Signaler un bug](https://github.com/VOTRE-USERNAME/qr-kermesse-v3-standalone/issues/new?template=bug_report.md)
- ✨ [Demander une fonctionnalité](https://github.com/VOTRE-USERNAME/qr-kermesse-v3-standalone/issues/new?template=feature_request.md)

---

**Prêt à commencer ?** Suivez ces étapes et vous serez opérationnel en quelques minutes ! 🎉

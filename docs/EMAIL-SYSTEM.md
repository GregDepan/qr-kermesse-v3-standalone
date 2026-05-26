# 📧 Système d'Envoi d'Emails - QR Kermesse V3

## 🎉 Version 3.0 - Refonte Complète (19 juin 2025)

Le système d'envoi d'emails de QR Kermesse a été entièrement refondu pour offrir une expérience moderne, fiable et personnalisable.

## ✨ Nouvelles Fonctionnalités

### 🔧 Configuration SMTP Avancée
- **Support multi-providers** : Gmail, Outlook, OVH, et serveurs personnalisés
- **Configuration intuitive** avec presets prédéfinis
- **Test de connexion** intégré avec diagnostic complet
- **Gestion des erreurs** avancée avec retry automatique
- **Chiffrement sécurisé** (TLS/SSL)

### 🎨 Templates HTML Modernes
- **Design responsive** optimisé pour tous les appareils
- **Templates personnalisables** par événement
- **Aperçu en temps réel** avant envoi
- **Variables dynamiques** pour personnalisation
- **3 templates inclus** : Moderne, Simple, Corporate

### 📧 QR Codes en Images
- **Génération automatique** d'images QR codes
- **Intégration directe** dans les emails HTML
- **Fallback textuel** si l'image ne fonctionne pas
- **Qualité optimisée** pour l'impression et l'affichage

### 🔄 Système de Retry Intelligent
- **Tentatives multiples** en cas d'échec
- **Délais progressifs** entre les tentatives
- **Logs détaillés** de chaque tentative
- **Notification des échecs** aux administrateurs

### 📊 Statistiques et Logs Complets
- **Dashboard des envois** avec métriques en temps réel
- **Historique détaillé** de tous les emails
- **Taux de succès** et analyse des erreurs
- **Export des logs** pour analyse externe

## 🚀 Guide d'Installation et Configuration

### 1. Accéder à la Configuration
1. Aller dans **QR Kermesse > Configuration Email**
2. Choisir un preset ou configuration personnalisée
3. Remplir les paramètres SMTP
4. Tester la configuration

### 2. Configuration Gmail (Recommandée)
```
Serveur SMTP : smtp.gmail.com
Port : 587
Chiffrement : TLS
Authentification : Oui
Nom d'utilisateur : votre-email@gmail.com
Mot de passe : [Mot de passe d'application]
```

**⚠️ Important** : Utilisez un mot de passe d'application, pas votre mot de passe Gmail principal.

### 3. Configuration Outlook
```
Serveur SMTP : smtp-mail.outlook.com
Port : 587
Chiffrement : TLS
Authentification : Oui
Nom d'utilisateur : votre-email@outlook.com
Mot de passe : [Votre mot de passe]
```

### 4. Configuration OVH
```
Serveur SMTP : ssl0.ovh.net
Port : 587
Chiffrement : TLS
Authentification : Oui
Nom d'utilisateur : votre-email@votre-domaine.com
Mot de passe : [Mot de passe email]
```

## 📋 Utilisation Avancée

### Envoi d'Emails en Masse
- **Lots optimisés** pour éviter la surcharge
- **Délais configurable** entre les envois
- **Gestion des erreurs** par participant
- **Rapport détaillé** des succès/échecs

### Personnalisation des Templates
Variables disponibles dans tous les templates :
- `{event_name}` - Nom de l'événement
- `{participant_name}` - Nom du participant
- `{location}` - Lieu de l'événement
- `{date_formatted}` - Date formatée
- `{guest_quota}` - Quota d'invités
- `{qr_code_content}` - QR code (image ou texte)
- `{modification_link}` - Lien de modification

### Monitoring et Debug
- **Logs en temps réel** de tous les envois
- **Mode debug** pour le développement
- **Alertes automatiques** en cas de problème
- **Statistiques détaillées** par période

## 🔧 Dépannage

### Problèmes Courants

#### "Échec de connexion SMTP"
- Vérifier les paramètres serveur (host, port)
- Contrôler les identifiants
- Vérifier le chiffrement (TLS/SSL)
- Tester avec un autre port

#### "Authentification échouée"
- Utiliser un mot de passe d'application (Gmail)
- Vérifier les identifiants
- Activer l'accès moins sécurisé (si nécessaire)

#### "Emails en spam"
- Configurer SPF/DKIM sur votre domaine
- Utiliser un email expéditeur cohérent
- Éviter les mots déclencheurs de spam

#### "Timeout de connexion"
- Augmenter le timeout dans les paramètres
- Vérifier la connexion internet
- Contrôler les pare-feux

### Optimisation des Performances

#### Pour de Gros Volumes
- Réduire la taille des lots (batch_size)
- Augmenter les délais entre envois
- Utiliser un serveur SMTP dédié
- Monitorer les limites du provider

#### Amélioration de la Délivrabilité
- Utiliser un domaine vérifié
- Configurer DMARC/SPF/DKIM
- Maintenir une liste propre
- Éviter les bounce rates élevés

## 📈 Métriques et Analyses

### Indicateurs Clés
- **Taux de succès** : Pourcentage d'emails livrés
- **Temps de réponse** : Rapidité du serveur SMTP
- **Tentatives moyennes** : Efficacité du système
- **Erreurs fréquentes** : Points d'amélioration

### Rapports Disponibles
- **Dashboard temps réel** avec graphiques
- **Export CSV** des logs complets
- **Analyses par événement** 
- **Trends sur 30 jours**

## 🔒 Sécurité

### Bonnes Pratiques
- **Mots de passe forts** pour les comptes SMTP
- **Chiffrement activé** (TLS/SSL obligatoire)
- **Limitation des tentatives** pour éviter les abus
- **Logs sécurisés** avec rotation automatique

### Protection des Données
- **Chiffrement en base** des paramètres sensibles
- **Nettoyage automatique** des logs anciens
- **Accès restreint** aux configurations
- **Audit trail** complet

## 🔗 API et Intégrations

### Hooks WordPress Disponibles
```php
// Personnaliser le contenu d'un email avant envoi
add_filter('qr_kermesse_email_content', function($content, $participant) {
    // Votre logique personnalisée
    return $content;
}, 10, 2);

// Modifier la configuration SMTP dynamiquement
add_filter('qr_kermesse_smtp_config', function($config) {
    // Ajustements selon l'environnement
    return $config;
});

// Action après envoi d'email
add_action('qr_kermesse_email_sent', function($participant_id, $success) {
    // Logique post-envoi
}, 10, 2);
```

### API REST
```
GET /wp-json/qr-kermesse/v1/email/stats
POST /wp-json/qr-kermesse/v1/email/send
GET /wp-json/qr-kermesse/v1/email/templates
```

## 🎯 Roadmap Futur

### Version 3.1 (Prochaine)
- [ ] **Templates visuels** avec éditeur drag & drop
- [ ] **A/B Testing** des emails
- [ ] **Programmation d'envois** différés
- [ ] **Intégration MailChimp/Sendinblue**

### Version 3.2
- [ ] **Emails transactionnels** avancés
- [ ] **Newsletters** intégrées
- [ ] **Segmentation** des destinataires
- [ ] **Analytics** avancées avec heatmaps

## 📞 Support et Assistance

### Documentation
- **Wiki complet** : `/docs/email-system.md`
- **FAQ** : `/docs/faq-email.md`
- **Tutoriels vidéo** : disponibles dans l'admin

### Assistance Technique
- **Logs détaillés** pour diagnostics
- **Mode debug** intégré
- **Test de configuration** automatique
- **Support communautaire** actif

---

**📧 QR Kermesse V3 Email System - Développé avec ❤️ pour une communication efficace**

# 📄 Export PDF - Documentation

## Nouvelle fonctionnalité : Export PDF des participants

### 🎯 Objectif
Permettre l'export en PDF des participants sélectionnés avec leurs informations complètes et leurs QR codes en image.

### 🚀 Fonctionnalités

#### ✅ Ce qui a été implémenté :

1. **Bouton "Export PDF" dans l'interface**
   - Ajouté à côté du bouton "Mail de rappel" 
   - Couleur verte (#28a745) pour bien le distinguer
   - Icône 📄 pour une identification rapide

2. **Sélection des participants**
   - Compatible avec la sélection multiple existante
   - Fonctionne avec le système de filtrage/recherche
   - Validation côté client et serveur

3. **Génération du PDF**
   - **Classe dédiée** : `QR_Kermesse_PDF_Generator`
   - **Support TCPDF** : Si disponible, génère un vrai PDF
   - **Fallback HTML** : Sinon, génère un HTML optimisé pour l'impression PDF

4. **Contenu du PDF**
   - Informations complètes de chaque participant
   - QR codes générés dynamiquement 
   - Mise en page professionnelle
   - En-tête et pied de page
   - Design responsive pour l'impression

5. **Sécurité**
   - Vérification des permissions WordPress
   - Validation CSRF avec nonce
   - Nettoyage des données (esc_html)

### 📋 Informations incluses dans le PDF

Pour chaque participant sélectionné :
- **Nom complet** (Prénom + Nom)
- **Email**
- **Téléphone** (si renseigné)
- **Classe** (si renseignée)
- **Quota** et montant utilisé
- **ID unique**
- **Date d'inscription**
- **QR Code image** (100x100px)

### 🔧 Utilisation

#### Pour l'utilisateur :
1. Aller dans "Participants" de l'événement
2. Sélectionner les participants désirés (cases à cocher)
3. Cliquer sur le bouton "📄 Export PDF"
4. Confirmer l'action
5. Le fichier sera téléchargé automatiquement

#### Nom du fichier généré :
`participants_qr_YYYY-MM-DD_HH-mm-ss.pdf`

### 🏗️ Architecture technique

#### Fichiers modifiés/créés :

1. **templates/participants-list.php**
   - ✅ Ajout du bouton "Export PDF" 
   - ✅ JavaScript pour gérer le clic et l'envoi AJAX

2. **includes/class-qr-kermesse-admin.php**
   - ✅ Ajout du hook AJAX `qr_kermesse_export_pdf`
   - ✅ Méthode `ajax_export_pdf()` pour traiter la demande
   - ✅ Validation des données et sécurité

3. **includes/class-qr-kermesse-pdf-generator.php** (NOUVEAU)
   - ✅ Classe dédiée à la génération PDF
   - ✅ Support TCPDF si disponible
   - ✅ Fallback HTML/CSS pour navigateurs
   - ✅ Génération des QR codes via API externe

#### Flux de données :
```
1. Client JS → Collecte IDs participants sélectionnés
2. Formulaire POST → /wp-admin/admin-ajax.php
3. Hook AJAX → qr_kermesse_export_pdf  
4. Validation → Permissions + nonce + données
5. Requête BDD → Récupération infos participants
6. PDF Generator → Génération du contenu
7. Headers HTTP → Force le téléchargement
8. Sortie → Fichier PDF ou HTML
```

### 🎨 QR Codes

- **Source** : API externe `api.qrserver.com`
- **Format** : PNG 150x150px en base64
- **Contenu** : URL de scan `home_url("/qr-scanner/?id=XXX")`
- **Fallback** : Rectangle gris si génération échoue
- **Timeout** : 5 secondes max pour éviter les blocages

### 🔒 Sécurité

#### Vérifications implémentées :
- ✅ `current_user_can('manage_options')` - Permissions admin
- ✅ `verify_admin_nonce()` - Protection CSRF
- ✅ Validation des IDs participants (entiers)
- ✅ Échappement HTML avec `esc_html()`
- ✅ Requêtes préparées pour la BDD

#### Limites de sécurité :
- Pas de limite sur le nombre de participants exportés
- Pas de rate limiting sur les exports
- API externe pour QR codes (dépendance)

### 📱 Responsive & UX

#### Desktop :
- Bouton bien visible dans la barre d'actions
- Feedback visuel pendant la génération
- Téléchargement automatique

#### Mobile :
- Bouton adaptatif
- Interface tactile optimisée
- Instructions d'impression claires

### 🧪 Tests

#### Tests manuels effectués :
- ✅ Sélection d'un seul participant
- ✅ Sélection multiple
- ✅ Validation "aucun participant sélectionné"
- ✅ Génération QR codes
- ✅ Mise en page PDF
- ✅ Téléchargement fichier

#### Tests automatisés créés :
- `test-export-pdf.php` - Test base de données
- `test-export-interface.html` - Test interface utilisateur

### 🚧 Améliorations futures possibles

1. **Performance**
   - Cache des QR codes générés
   - Compression des images
   - Traitement asynchrone pour gros volumes

2. **Fonctionnalités**
   - Options de mise en page (portrait/paysage)
   - Modèles de PDF personnalisables
   - Export en autres formats (CSV, Excel)
   - QR codes plus petits pour économiser l'espace

3. **UX**
   - Prévisualisation avant téléchargement
   - Barre de progression pour gros exports
   - Historique des exports

4. **Technique**
   - Intégration TCPDF native
   - Génération QR codes locale (sans API externe)
   - Support multi-langue pour les PDF

### 🐛 Dépannage

#### Problèmes connus :
1. **QR codes manquants** → Vérifier connexion internet
2. **PDF vide** → Vérifier permissions fichiers
3. **Timeout** → Réduire le nombre de participants

#### Logs à vérifier :
- WordPress Debug Log
- Erreurs PHP dans `/wp-content/debug.log`
- Console navigateur pour erreurs JS

### 📞 Support

Pour tout problème ou amélioration :
1. Vérifier les logs d'erreur
2. Tester avec un seul participant d'abord
3. Vérifier les permissions utilisateur
4. Contacter le développeur avec logs d'erreur

---

**Version :** 1.0  
**Date de création :** 23 juin 2025  
**Dernière mise à jour :** 23 juin 2025  
**Auteur :** GitHub Copilot / Assistant IA

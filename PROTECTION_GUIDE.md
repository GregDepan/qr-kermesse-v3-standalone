# 🛡️ GUIDE DE PROTECTION - QR Kermesse V3 🛡️

## ⚠️ FICHIERS CRITIQUES - NE PAS MODIFIER ⚠️

### 1. SYSTÈME D'EMAILS UNIFIÉ
**Status :** ✅ FONCTIONNEL ET PROTÉGÉ
**Date correction :** 23 juin 2025

#### Fichiers protégés :
- `includes/class-qr-kermesse-admin.php` (lignes 850-1410)
- `includes/class-qr-kermesse-email.php` (entier)
- `includes/class-qr-kermesse-email-template.php` (entier)

#### Fonctionnalités critiques :
✅ Envoi d'emails d'accueil avec QR codes  
✅ Envoi d'emails de quota (approuvé/refusé)  
✅ Système de verrouillage anti-conflit  
✅ Rate limiting (1 minute entre envois)  
✅ Templates personnalisés par événement  
✅ Variables dynamiques ({{nom}}, {{qr_image}}, etc.)  
✅ Logs complets des envois  

### 2. MÉTHODES CRITIQUES PROTÉGÉES

#### Dans class-qr-kermesse-admin.php :
```php
// ⚠️ NE PAS MODIFIER ⚠️
public function ajax_send_participant_email()    // Envoi email d'accueil
public function ajax_approve_request()           // Envoi email de quota
private function can_send_email()               // Rate limiting
private function acquire_email_lock()           // Verrouillage
private function release_email_lock()           // Libération verrou
private function clean_expired_locks()          // Nettoyage auto
```

#### Dans class-qr-kermesse-email.php :
```php
// ⚠️ VISIBILITÉ CRITIQUE - DOIT RESTER PUBLIC ⚠️
public function generate_qr_code_image()        // Génération QR (utilisée par admin)
public function generate_modification_token()   // Tokens sécurisés (utilisée par admin)
public function process_email_variables()       // Variables dynamiques (utilisée par admin)
public function send_email()                    // Envoi unifié (utilisée par admin)
```

### 3. ERREURS CORRIGÉES - NE PAS REPRODUIRE

#### ❌ Erreur 1 - Syntaxe PHP (CORRIGÉE)
**Fichier :** `qr-kermesse.php` ligne 275
**Problème :** `}    }` au lieu de `}`
**Impact :** Empêchait le chargement des classes AJAX
**Solution :** Correction de la syntaxe

#### ❌ Erreur 2 - Visibilité méthodes (CORRIGÉE)
**Fichier :** `class-qr-kermesse-email.php`
**Problème :** Méthodes `private` utilisées par `class-qr-kermesse-admin.php`
**Solution :** Changement en `public` pour :
- `generate_qr_code_image()`
- `generate_modification_token()`

#### ❌ Erreur 3 - Conflits d'envoi (CORRIGÉE)
**Problème :** Envois simultanés d'emails
**Solution :** Système de verrouillage par participant/action

### 4. PROCÉDURE DE MODIFICATION SÉCURISÉE

#### AVANT toute modification :
1. ✅ Sauvegarder les fichiers concernés
2. ✅ Lire cette documentation de protection
3. ✅ Identifier les impacts potentiels
4. ✅ Préparer un environnement de test

#### PENDANT la modification :
1. ✅ Modifier UN fichier à la fois
2. ✅ Tester immédiatement après chaque changement
3. ✅ Vérifier les logs d'erreur PHP (`wp-content/debug.log`)
4. ✅ Tester l'envoi d'emails d'accueil et de quota

#### TESTS OBLIGATOIRES après modification :
1. ✅ Envoi d'email d'accueil individuel (bouton dans liste participants)
2. ✅ Envoi d'email d'accueil en masse (sélection multiple)
3. ✅ Approbation de demande de quota (email automatique)
4. ✅ Refus de demande de quota (email automatique)
5. ✅ Vérification des images QR dans les emails
6. ✅ Vérification des liens de modification
7. ✅ Contrôle des logs d'envoi en base de données

### 5. MONITORING ET LOGS

#### Logs à surveiller :
- `wp-content/debug.log` (erreurs PHP)
- Table `email_logs` (base de données)
- Logs serveur mail (si SMTP configuré)

#### Indicateurs de problème :
- Erreur 500 sur requêtes AJAX
- Emails non reçus
- Images QR cassées dans emails
- Messages d'erreur "method does not exist"
- Blocages permanents d'envoi

### 6. CONTACTS D'URGENCE

En cas de problème critique :
1. Restaurer la sauvegarde
2. Vérifier les logs d'erreur
3. Tester les fonctionnalités de base
4. Documenter le problème rencontré

---

**Dernière mise à jour :** 23 juin 2025  
**Système testé et fonctionnel :** ✅  
**Protection activée :** ✅  

⚠️ **RAPPEL** : Ce système d'emails a été corrigé après plusieurs problèmes critiques.  
Toute modification doit être effectuée avec une extrême prudence.

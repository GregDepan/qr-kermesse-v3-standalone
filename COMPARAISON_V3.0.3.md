# 📊 Comparaison Version Originale → v3.0.3

**Date :** 10 mai 2026  
**Version Originale :** Juin 2025  
**Version Corrigée :** v3.0.3 (10 mai 2026)

---

## 📁 Fichiers modifiés

| Fichier | Statut | Lignes ajoutées | Lignes supprimées |
|---------|--------|-----------------|-------------------|
| `includes/class-qr-kermesse-scanner.php` | ✅ Modifié | +54 | -6 |
| `includes/class-qr-kermesse-public.php` | ✅ Modifié | +48 | -6 |
| `includes/class-qr-kermesse-scanner-public.php` | ✅ Modifié | +45 | -9 |
| `release-notes-v3.0.3.md` | 🆕 Nouveau | +89 | - |

**Total :** 3 fichiers modifiés, 1 fichier ajouté

---

## 🔍 Détail des modifications

### 1. `class-qr-kermesse-scanner.php`

#### Fonction `process_scan()` (ligne ~48)

**Avant :**
```php
// Chercher le participant
$participant = $this->database->get_row(
    "SELECT p.*, e.name as event_name, e.allow_guests 
     FROM {$this->database->get_table_name('participants')} p
     JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
     WHERE p.qr_code = %s",
    [$qr_code]
);
```

**Après :**
```php
// Chercher le participant - PRIORITÉ ÉVÉNEMENT ACTIF
$participant = $this->database->get_row(
    "SELECT p.*, e.name as event_name, e.allow_guests, e.date_start, e.date_end, e.status as event_status
     FROM {$this->database->get_table_name('participants')} p
     JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
     WHERE p.qr_code = %s
       AND e.status = 'active'
       AND e.date_start <= NOW()
       AND e.date_end >= NOW()
     ORDER BY e.date_start DESC
     LIMIT 1",
    [$qr_code]
);

// Fallback : si aucun événement actif, prendre le plus récent
if (!$participant) {
    $participant = $this->database->get_row(
        "SELECT p.*, e.name as event_name, e.allow_guests, e.date_start, e.date_end, e.status as event_status
         FROM {$this->database->get_table_name('participants')} p
         JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
         WHERE p.qr_code = %s
         ORDER BY e.date_start DESC
         LIMIT 1",
        [$qr_code]
    );
}
```

**Impact :** ✅ Le scanner trouve automatiquement l'événement actif, plus de quota hérité

---

#### Fonction `deduct_guests()` (ligne ~135)

**Avant :**
```php
// Chercher le participant
$participant = $this->database->get_row(
    "SELECT p.*, e.name as event_name 
     FROM {$this->database->get_table_name('participants')} p
     JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
     WHERE p.qr_code = %s",
    [$qr_code]
);
```

**Après :**
```php
// Chercher le participant - PRIORITÉ ÉVÉNEMENT ACTIF
$participant = $this->database->get_row(
    "SELECT p.*, e.name as event_name, e.date_start, e.date_end, e.status as event_status
     FROM {$this->database->get_table_name('participants')} p
     JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
     WHERE p.qr_code = %s
       AND e.status = 'active'
       AND e.date_start <= NOW()
       AND e.date_end >= NOW()
     ORDER BY e.date_start DESC
     LIMIT 1",
    [$qr_code]
);

// Fallback : si aucun événement actif, prendre le plus récent
if (!$participant) {
    $participant = $this->database->get_row(
        "SELECT p.*, e.name as event_name
         FROM {$this->database->get_table_name('participants')} p
         JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
         WHERE p.qr_code = %s
         ORDER BY e.date_start DESC
         LIMIT 1",
        [$qr_code]
    );
}
```

**Impact :** ✅ Le décompte se fait sur le bon événement

---

### 2. `class-qr-kermesse-public.php`

#### Fonction `ajax_search_participants()` (ligne ~2089)

**Avant :**
```php
global $wpdb;
$table = QR_Kermesse_Database::get_instance()->get_table_name('participants');
// Recherche partielle sur nom, email, qr_code (insensible à la casse)
$like = '%' . $wpdb->esc_like($search) . '%';
$query = $wpdb->prepare(
    "SELECT id, name, email, qr_code, guest_quota FROM $table 
     WHERE name LIKE %s OR email LIKE %s OR qr_code LIKE %s LIMIT 10",
    $like, $like, $like
);
$results = $wpdb->get_results($query);
```

**Après :**
```php
global $wpdb;
$database = QR_Kermesse_Database::get_instance();
$participants_table = $database->get_table_name('participants');
$events_table = $database->get_table_name('events');

// Recherche partielle sur nom, email, qr_code (insensible à la casse)
// FILTRÉ PAR ÉVÉNEMENT ACTIF pour éviter les doublons
$like = '%' . $wpdb->esc_like($search) . '%';

// Étape 1 : Chercher uniquement dans les événements actifs
// GROUP BY email pour éviter les doublons
$query = $wpdb->prepare(
    "SELECT p.id, p.name, p.email, p.qr_code, p.guest_quota, p.event_id, e.name as event_name
     FROM $participants_table p
     JOIN $events_table e ON p.event_id = e.id
     WHERE (p.name LIKE %s OR p.email LIKE %s OR p.qr_code LIKE %s)
       AND e.status = 'active'
       AND e.date_start <= NOW()
       AND e.date_end >= NOW()
     GROUP BY p.email
     ORDER BY e.date_start DESC, p.name ASC
     LIMIT 10",
    $like, $like, $like
);
$results = $wpdb->get_results($query);

// Étape 2 : Fallback - si aucun résultat actif, chercher dans l'événement le plus récent
if (empty($results)) {
    $query = $wpdb->prepare(
        "SELECT p.id, p.name, p.email, p.qr_code, p.guest_quota, p.event_id, e.name as event_name
         FROM $participants_table p
         JOIN $events_table e ON p.event_id = e.id
         WHERE (p.name LIKE %s OR p.email LIKE %s OR p.qr_code LIKE %s)
         GROUP BY p.email
         ORDER BY e.date_start DESC, p.name ASC
         LIMIT 10",
        $like, $like, $like
    );
    $results = $wpdb->get_results($query);
}
```

**Impact :** ✅ La recherche n'affiche plus les participants en double (1 résultat par email)

---

### 3. `class-qr-kermesse-scanner-public.php`

#### Fonction `ajax_scan_code()` (ligne ~277)

**Avant :**
```php
$qr_code = sanitize_text_field($_POST['qr_code'] ?? '');
$event_id = intval($_POST['event_id'] ?? 0);
$scanner_user_id = get_current_user_id();

if (empty($qr_code) || !$event_id) {
    wp_send_json_error('Données manquantes');
}

// Rechercher le participant
$participant = $this->database->get_row(
    "SELECT p.*, e.name as event_name, e.allow_guests 
     FROM {$this->database->get_table_name('participants')} p
     JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
     WHERE p.qr_code = %s AND p.event_id = %d",
    [$qr_code, $event_id]
);
```

**Après :**
```php
$qr_code = sanitize_text_field($_POST['qr_code'] ?? '');
$event_id = intval($_POST['event_id'] ?? 0);
$scanner_user_id = get_current_user_id();

if (empty($qr_code)) {
    wp_send_json_error('QR code manquant');
}

// Rechercher le participant - PRIORITÉ ÉVÉNEMENT ACTIF (ignore event_id si événement actif trouvé)
$participant = $this->database->get_row(
    "SELECT p.*, e.name as event_name, e.allow_guests, e.date_start, e.date_end, e.status as event_status
     FROM {$this->database->get_table_name('participants')} p
     JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
     WHERE p.qr_code = %s
       AND e.status = 'active'
       AND e.date_start <= NOW()
       AND e.date_end >= NOW()
     ORDER BY e.date_start DESC
     LIMIT 1",
    [$qr_code]
);

// Fallback 1 : Si event_id fourni et pas d'événement actif, utiliser event_id
if (!$participant && $event_id) {
    $participant = $this->database->get_row(
        "SELECT p.*, e.name as event_name, e.allow_guests 
         FROM {$this->database->get_table_name('participants')} p
         JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
         WHERE p.qr_code = %s AND p.event_id = %d",
        [$qr_code, $event_id]
    );
}

// Fallback 2 : Si toujours rien, prendre l'événement le plus récent
if (!$participant) {
    $participant = $this->database->get_row(
        "SELECT p.*, e.name as event_name, e.allow_guests 
         FROM {$this->database->get_table_name('participants')} p
         JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
         WHERE p.qr_code = %s
         ORDER BY e.date_start DESC
         LIMIT 1",
        [$qr_code]
    );
}
```

**Impact :** ✅ Le scan trouve automatiquement le bon événement sans sélection manuelle

---

## 📋 Résumé des corrections

| Bug | Solution | Fichiers impactés |
|-----|----------|-------------------|
| 🐛 Quota hérité entre événements | Filtre par événement actif + fallback récent | `scanner.php`, `scanner-public.php` |
| 🔍 Doublons recherche AJAX | GROUP BY email + filtre événement actif | `public.php` |

---

## ✅ Tests de validation

### Test 1 : Quota hérité
1. Créer 2 événements (2025 et 2026)
2. Inscrire "Famille Toto" avec quota 4 sur chaque événement
3. Scanner le QR code de Toto
4. **Résultat attendu :** Quota affiché = 4 (événement 2026), pas 5

### Test 2 : Recherche AJAX
1. Ouvrir la fenêtre de scan
2. Taper "toto" dans la recherche
3. **Résultat attendu :** 1 seul résultat (événement actif)

### Test 3 : Scan sans sélection d'événement
1. Scanner un QR code sans sélectionner d'événement
2. **Résultat attendu :** Le système trouve automatiquement l'événement actif

---

## 📦 Déploiement

### Fichiers à copier
```
includes/class-qr-kermesse-scanner.php
includes/class-qr-kermesse-public.php
includes/class-qr-kermesse-scanner-public.php
```

### Commande de déploiement
```bash
cd /var/www/ton-site/wp-content/plugins/
rm -rf qr-kermesse/
unzip qr-kermesse-v3.0.3.zip -d qr-kermesse/
systemctl reload php8.3-fpm
```

---

**Version :** v3.0.3  
**Release GitHub :** https://github.com/GregDepan/qr-kermesse-v3-standalone/releases/tag/v3.0.3  
**Date :** 10 mai 2026

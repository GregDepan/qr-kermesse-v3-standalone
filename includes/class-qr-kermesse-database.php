<?php
/**
 * Classe de gestion de la base de données
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_Database
 */
class QR_Kermesse_Database {
    
    private static $instance = null;
    private $wpdb;
    private $tables = [];
    
    private function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        
        // Définir les noms des tables
        $this->tables = [
            'events' => $wpdb->prefix . 'qr_kermesse_events',
            'participants' => $wpdb->prefix . 'qr_kermesse_participants',
            'scans' => $wpdb->prefix . 'qr_kermesse_scans',
            'logs' => $wpdb->prefix . 'qr_kermesse_logs',
            'email_logs' => $wpdb->prefix . 'qr_kermesse_email_logs',
            'email_templates' => $wpdb->prefix . 'qr_kermesse_email_templates',
            'participant_requests' => $wpdb->prefix . 'qr_kermesse_participant_requests',
            'event_settings' => $wpdb->prefix . 'qr_kermesse_event_settings',
            'registration_codes' => $wpdb->prefix . 'qr_kermesse_registration_codes',
            'families' => $wpdb->prefix . 'qr_kermesse_families',
            'family_children' => $wpdb->prefix . 'qr_kermesse_family_children',
            'family_guests' => $wpdb->prefix . 'qr_kermesse_family_guests'
        ];
        
        // NE PAS appeler update_database_structure dans le constructeur
        // Cela sera fait explicitement lors de l'activation
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Obtenir le nom d'une table
     */
    /**
     * Dernière erreur SQL (accesseur public — $wpdb est privé)
     */
    public function get_last_error() {
        return $this->wpdb->last_error;
    }
    
    public function get_table_name($table) {
        return isset($this->tables[$table]) ? $this->tables[$table] : null;
    }
    
    /**
     * Créer toutes les tables
     */
    public function create_tables() {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        global $wpdb;
        $charset_collate = $this->wpdb->get_charset_collate();
        
        // Activer le mode de rapport d'erreurs
        $wpdb->show_errors();
        
        // Nettoyer les tables corrompues avant création
        $this->cleanup_corrupted_tables();
        
        $tables_created = [];
        $errors = [];

        // Table des événements
        $sql_events = "CREATE TABLE {$this->tables['events']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            description text,
            date_start datetime NOT NULL,
            date_end datetime NOT NULL,
            location varchar(255),
            status enum('draft','active','ended','cancelled') DEFAULT 'draft',
            allow_guests tinyint(1) DEFAULT 0,
            default_guest_quota int(11) DEFAULT 0,
            require_approval tinyint(1) DEFAULT 1,
            auto_inscription tinyint(1) DEFAULT 0,
            inscription_deadline datetime NULL,
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY date_start (date_start)
        ) $charset_collate;";
        
        $result = dbDelta($sql_events);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'events: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'events';
        }

        // Table des participants
        $sql_participants = "CREATE TABLE {$this->tables['participants']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            event_id int(11) NOT NULL,
            name varchar(255) NOT NULL,
            first_name varchar(255),
            email varchar(255) NULL,
            phone varchar(50),
            address text,
            postal_code varchar(10),
            city varchar(255),
            status enum('registered','checked_in','cancelled') DEFAULT 'registered',
            guest_quota int(11) DEFAULT 0,
            qr_code varchar(255) NOT NULL,
            modification_token varchar(255),
            token_expires_at datetime,
            school varchar(255) NULL,
            class_name varchar(50) NULL,
            source varchar(20) DEFAULT 'admin',
            email_sent tinyint(1) DEFAULT 0,
            email_sent_at timestamp NULL,
            email_bounce_count int(11) DEFAULT 0,
            last_email_attempt timestamp NULL,
            checked_in_at timestamp NULL,
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY email (email(191)),
            KEY modification_token (modification_token(191)),
            KEY status (status),
            KEY email_sent (email_sent),
            UNIQUE KEY unique_qr_code (qr_code(191)),
            UNIQUE KEY unique_event_email (event_id, email(191))
        ) $charset_collate;";
        
        $result = dbDelta($sql_participants);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'participants: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'participants';
        }

        // Table des scans
        $sql_scans = "CREATE TABLE {$this->tables['scans']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            participant_id int(11) NOT NULL,
            guests_count int(11) NOT NULL DEFAULT 1,
            scan_type varchar(50) DEFAULT 'guest_entry',
            scanned_at timestamp DEFAULT CURRENT_TIMESTAMP,
            scanned_by int(11),
            notes text,
            PRIMARY KEY (id),
            KEY participant_id (participant_id),
            KEY scanned_at (scanned_at),
            KEY scanned_by (scanned_by),
            KEY scan_type (scan_type)
        ) $charset_collate;";
        
        $result = dbDelta($sql_scans);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'scans: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'scans';
        }

        // Table des logs
        $sql_logs = "CREATE TABLE {$this->tables['logs']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            level enum('debug','info','warning','error','critical') NOT NULL,
            message text NOT NULL,
            context longtext,
            event_id int(11),
            user_id int(11),
            ip_address varchar(45),
            user_agent varchar(500),
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY level (level),
            KEY event_id (event_id),
            KEY user_id (user_id),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        $result = dbDelta($sql_logs);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'logs: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'logs';
        }

        // Table des logs d'emails avancée
        $sql_email_logs = "CREATE TABLE {$this->tables['email_logs']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            participant_id BIGINT UNSIGNED NOT NULL,
            event_id BIGINT UNSIGNED NOT NULL,
            type ENUM('welcome','reminder','quota_approved','quota_refused') NOT NULL,
            status ENUM('sent','error','pending') NOT NULL DEFAULT 'pending',
            sent_at DATETIME DEFAULT NULL,
            error_message TEXT,
            PRIMARY KEY (id),
            KEY participant_id (participant_id),
            KEY event_id (event_id),
            KEY type (type),
            KEY status (status)
        ) $charset_collate;";
        
        $result = dbDelta($sql_email_logs);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'email_logs: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'email_logs';
        }

        // Table des templates d'emails avancée
        $sql_email_templates = "CREATE TABLE {$this->tables['email_templates']} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id BIGINT UNSIGNED NOT NULL,
            type ENUM('welcome','reminder','quota_approved','quota_refused') NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body TEXT NOT NULL,
            last_update DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY type (type)
        ) $charset_collate;";
        
        $result = dbDelta($sql_email_templates);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'email_templates: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'email_templates';
        }

        // Table des demandes de modification de quota
        $sql_requests = "CREATE TABLE {$this->tables['participant_requests']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            participant_id int(11) NOT NULL,
            new_quota int(11) NOT NULL,
            old_quota int(11) NOT NULL,
            reason text,
            status enum('pending','approved','rejected') DEFAULT 'pending',
            processed_at timestamp NULL,
            processed_by int(11),
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY participant_id (participant_id),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        $result = dbDelta($sql_requests);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'participant_requests: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'participant_requests';
        }

        // Table des codes d'inscription (auto-inscription des parents)
        $sql_registration_codes = "CREATE TABLE {$this->tables['registration_codes']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            event_id int(11) NOT NULL,
            code varchar(32) NOT NULL,
            label varchar(255) NULL,
            max_uses int(11) DEFAULT 1,
            used_count int(11) DEFAULT 0,
            active tinyint(1) DEFAULT 1,
            expires_at datetime NULL,
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            UNIQUE KEY unique_code (code(32))
        ) $charset_collate;";

        $result = dbDelta($sql_registration_codes);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'registration_codes: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'registration_codes';
        }

        // Table des dossiers famille (auto-inscription famille avec validation admin)
        $sql_families = "CREATE TABLE {$this->tables['families']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            event_id int(11) NOT NULL,
            code_id int(11) NOT NULL,
            email varchar(255) NOT NULL,
            adult1_first_name varchar(255) NOT NULL,
            adult1_last_name varchar(255) NOT NULL,
            adult2_first_name varchar(255) NULL,
            adult2_last_name varchar(255) NULL,
            adult1_guests int(11) DEFAULT 0,
            adult2_guests int(11) DEFAULT 0,
            school varchar(255) NULL,
            status enum('pending','approved','rejected') DEFAULT 'pending',
            participant_id int(11) NULL,
            admin_note varchar(500) NULL,
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            decided_at datetime NULL,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY code_id (code_id),
            KEY email (email(191)),
            KEY participant_id (participant_id)
        ) $charset_collate;";

        $result = dbDelta($sql_families);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'families: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'families';
        }

        // Table des enfants d'un dossier famille
        $sql_family_children = "CREATE TABLE {$this->tables['family_children']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            family_id int(11) NOT NULL,
            first_name varchar(255) NOT NULL,
            last_name varchar(255) NOT NULL,
            class_name varchar(50) NULL,
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY family_id (family_id)
        ) $charset_collate;";

        $result = dbDelta($sql_family_children);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'family_children: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'family_children';
        }

        // Table des paramètres d'événements
        $sql_settings = "CREATE TABLE {$this->tables['event_settings']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            event_id int(11) NOT NULL,
            setting_key varchar(255) NOT NULL,
            setting_value longtext,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY setting_key (setting_key(191)),
            UNIQUE KEY unique_event_setting (event_id, setting_key(191))
        ) $charset_collate;";
        
        $result = dbDelta($sql_settings);
        if (!empty($wpdb->last_error)) {
            $errors[] = 'event_settings: ' . $wpdb->last_error;
        } else {
            $tables_created[] = 'event_settings';
        }

        // Désactiver le mode de rapport d'erreurs
        $wpdb->hide_errors();
        
        // Vérifier le résultat final
        if (!empty($errors)) {
            error_log('QR Kermesse - Erreurs lors de la création des tables: ' . implode(', ', $errors));
            throw new Exception('Erreurs SQL détectées: ' . implode(', ', $errors));
        }
        
        // Vérifier que toutes les tables ont été créées
        $missing_tables = [];
        foreach ($this->tables as $table_key => $table_name) {
            if ($this->wpdb->get_var("SHOW TABLES LIKE '$table_name'") !== $table_name) {
                $missing_tables[] = $table_key;
            }
        }
        
        if (!empty($missing_tables)) {
            error_log('QR Kermesse - Tables manquantes après création: ' . implode(', ', $missing_tables));
            throw new Exception('Tables manquantes après création: ' . implode(', ', $missing_tables));
        }

        update_option('qr_kermesse_db_version', '3.0.0');
        return true;
    }
    
    /**
     * Vérifier si les tables existent
     */
    public function tables_exist() {
        $missing_tables = [];
        
        foreach ($this->tables as $table_key => $table_name) {
            if ($this->wpdb->get_var("SHOW TABLES LIKE '$table_name'") !== $table_name) {
                $missing_tables[] = $table_key;
            }
        }
        
        if (!empty($missing_tables)) {
            error_log('QR Kermesse - Tables manquantes: ' . implode(', ', $missing_tables));
            return false;
        }
        
        return true;
    }
    
    /**
     * Méthodes d'accès à la base de données
     */
    
    public function insert($table, $data, $format = null) {
        $table_name = $this->get_table_name($table);
        if (!$table_name) {
            return false;
        }
        
        $result = $this->wpdb->insert($table_name, $data, $format);
        return $result !== false ? $this->wpdb->insert_id : false;
    }
    
    public function update($table, $data, $where, $format = null, $where_format = null) {
        $table_name = $this->get_table_name($table);
        if (!$table_name) {
            return false;
        }
        
        return $this->wpdb->update($table_name, $data, $where, $format, $where_format);
    }
    
    public function delete($table, $where, $where_format = null) {
        $table_name = $this->get_table_name($table);
        if (!$table_name) {
            return false;
        }
        
        return $this->wpdb->delete($table_name, $where, $where_format);
    }
    
    public function get_results($query, $params = []) {
        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, $params);
        }
        
        return $this->wpdb->get_results($query);
    }
    
    public function get_row($query, $params = []) {
        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, $params);
        }
        
        return $this->wpdb->get_row($query);
    }
    
    public function get_var($query, $params = []) {
        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, $params);
        }
        
        return $this->wpdb->get_var($query);
    }
    
    public function get_col($query, $params = []) {
        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, $params);
        }
        
        return $this->wpdb->get_col($query);
    }
    
    /**
     * Exécuter une requête SQL brute (UPDATE/DELETE avec paramètres préparés)
     * Retourne le nombre de lignes affectées.
     */
    public function query($sql, $params = []) {
        if (!empty($params)) {
            $sql = $this->wpdb->prepare($sql, $params);
        }
        
        $this->wpdb->query($sql);
        return (int) $this->wpdb->rows_affected;
    }
    
    /**
     * Générer un code d'inscription sécurisé (12 caractères, MAJUSCULES,
     * sans caractères ambigus 0/O/1/l/I)
     */
    public function generate_secure_token($length = 12) {
        $length = max(4, min(32, intval($length)));
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // sans 0/O/1/L/I
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $code;
    }
    
    /**
     * UPDATE atomique avec garde (ex: used_count + 1 WHERE used_count < max_uses AND active = 1).
     * Retourne le nombre de lignes affectées (0 = garde non satisfaite).
     */
    public function update_with_count_guard($table, $field, $where_sql, $params = []) {
        $table_name = $this->get_table_name($table);
        if (!$table_name || !preg_match('/^[a-z_]+$/', $field) || empty($where_sql)) {
            return 0;
        }
        
        $query = "UPDATE {$table_name} SET {$field} = {$field} + 1 WHERE {$where_sql}";
        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, $params);
        }
        
        $this->wpdb->query($query);
        return (int) $this->wpdb->rows_affected;
    }
    
    /**
     * Nettoyer les tokens expirés
     */
    public function cleanup_expired_tokens() {
        return $this->wpdb->query("
            UPDATE {$this->tables['participants']} 
            SET modification_token = NULL, token_expires_at = NULL 
            WHERE token_expires_at < NOW()
        ");
    }
    
    /**
     * Obtenir les statistiques générales
     */
    public function get_general_stats() {
        $stats = [];
        
        $stats['events_total'] = (int) $this->get_var("SELECT COUNT(*) FROM {$this->tables['events']}");
        $stats['events_active'] = (int) $this->get_var("SELECT COUNT(*) FROM {$this->tables['events']} WHERE status = 'active'");
        $stats['participants_total'] = (int) $this->get_var("SELECT COUNT(*) FROM {$this->tables['participants']}");
        $stats['participants_checked'] = (int) $this->get_var("SELECT COUNT(*) FROM {$this->tables['participants']} WHERE status = 'checked_in'");
        $stats['scans_today'] = (int) $this->get_var("SELECT COUNT(*) FROM {$this->tables['scans']} WHERE DATE(scanned_at) = CURDATE()");
        
        // Calculer le quota total d'invités autorisés
        $stats['quota_total'] = (int) $this->get_var("SELECT SUM(guest_quota) FROM {$this->tables['participants']}") ?: 0;
        
        return $stats;
    }
    
    /**
     * Méthode de mise à jour de la base de données
     */
    public function maybe_upgrade() {
        $current_version = get_option('qr_kermesse_db_version', '0');
        $plugin_version = '3.0.0';
        
        if (version_compare($current_version, $plugin_version, '<')) {
            $this->create_tables();
        }
    }
    
    /**
     * Mettre à jour la structure de la base de données (pour les installations existantes)
     */
    public function update_database_structure() {
        $current_version = get_option('qr_kermesse_db_version', '1.0.0');
        
        if (version_compare($current_version, '3.2.0', '<')) {
            // Ajouter les nouveaux champs à la table participants
            $table_name = $this->tables['participants'];
            
            // Vérifier si les colonnes existent déjà
            $columns = $this->wpdb->get_col("DESCRIBE {$table_name}");
            
            if (!in_array('first_name', $columns)) {
                $this->wpdb->query("ALTER TABLE {$table_name} ADD COLUMN first_name varchar(255) AFTER name");
            }
            if (!in_array('address', $columns)) {
                $this->wpdb->query("ALTER TABLE {$table_name} ADD COLUMN address text AFTER phone");
            }
            if (!in_array('postal_code', $columns)) {
                $this->wpdb->query("ALTER TABLE {$table_name} ADD COLUMN postal_code varchar(10) AFTER address");
            }
            if (!in_array('city', $columns)) {
                $this->wpdb->query("ALTER TABLE {$table_name} ADD COLUMN city varchar(255) AFTER postal_code");
            }
            
            // Ajouter les nouveaux champs à la table scans pour la gestion des quotas
            $scans_table = $this->tables['scans'];
            $scans_columns = $this->wpdb->get_col("DESCRIBE {$scans_table}");
            
            if (!in_array('guests_count', $scans_columns)) {
                $this->wpdb->query("ALTER TABLE {$scans_table} ADD COLUMN guests_count int(11) NOT NULL DEFAULT 1 AFTER participant_id");
            }
            if (!in_array('scan_type', $scans_columns)) {
                $this->wpdb->query("ALTER TABLE {$scans_table} ADD COLUMN scan_type varchar(50) DEFAULT 'guest_entry' AFTER guests_count");
            }
            
            update_option('qr_kermesse_db_version', '3.2.0');
        }

        // Migration 3.3.0 : auto-inscription par code d'invitation
        if (version_compare($current_version, '3.3.0', '<')) {
            // Ajouter les champs auto-inscription à la table events
            $events_table = $this->tables['events'];
            $events_columns = $this->wpdb->get_col("DESCRIBE {$events_table}");

            if (!in_array('auto_inscription', $events_columns)) {
                $this->wpdb->query("ALTER TABLE {$events_table} ADD COLUMN auto_inscription tinyint(1) DEFAULT 0 AFTER require_approval");
            }
            if (!in_array('inscription_deadline', $events_columns)) {
                $this->wpdb->query("ALTER TABLE {$events_table} ADD COLUMN inscription_deadline datetime NULL AFTER auto_inscription");
            }

            // Ajouter school / class_name / source à la table participants
            $participants_table = $this->tables['participants'];
            $participants_columns = $this->wpdb->get_col("DESCRIBE {$participants_table}");

            if (!in_array('school', $participants_columns)) {
                $this->wpdb->query("ALTER TABLE {$participants_table} ADD COLUMN school varchar(255) NULL AFTER city");
            }
            if (!in_array('class_name', $participants_columns)) {
                $this->wpdb->query("ALTER TABLE {$participants_table} ADD COLUMN class_name varchar(50) NULL AFTER school");
            }
            if (!in_array('source', $participants_columns)) {
                $this->wpdb->query("ALTER TABLE {$participants_table} ADD COLUMN source varchar(20) DEFAULT 'admin' AFTER class_name");
            }

            // Créer la table des codes d'inscription si nécessaire (sans DROP)
            if ($this->wpdb->get_var("SHOW TABLES LIKE '{$this->tables['registration_codes']}'") !== $this->tables['registration_codes']) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                $charset_collate = $this->wpdb->get_charset_collate();
                $sql_codes = "CREATE TABLE {$this->tables['registration_codes']} (
                    id int(11) NOT NULL AUTO_INCREMENT,
                    event_id int(11) NOT NULL,
                    code varchar(32) NOT NULL,
                    label varchar(255) NULL,
                    max_uses int(11) DEFAULT 1,
                    used_count int(11) DEFAULT 0,
                    active tinyint(1) DEFAULT 1,
                    expires_at datetime NULL,
                    created_at timestamp DEFAULT CURRENT_TIMESTAMP,
                    updated_at timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY event_id (event_id),
                    UNIQUE KEY unique_code (code(32))
                ) $charset_collate;";
                dbDelta($sql_codes);
            }

            update_option('qr_kermesse_db_version', '3.3.0');
        }

        // Migration 3.4.0 : dossiers famille (auto-inscription famille avec validation admin)
        if (version_compare($current_version, '3.4.1', '<')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $charset_collate = $this->wpdb->get_charset_collate();

            // Créer la table des dossiers famille si nécessaire (sans DROP)
            if ($this->wpdb->get_var("SHOW TABLES LIKE '{$this->tables['families']}'") !== $this->tables['families']) {
                $sql_families = "CREATE TABLE {$this->tables['families']} (
                    id int(11) NOT NULL AUTO_INCREMENT,
                    event_id int(11) NOT NULL,
                    code_id int(11) NOT NULL,
                    email varchar(255) NOT NULL,
                    adult1_first_name varchar(255) NOT NULL,
                    adult1_last_name varchar(255) NOT NULL,
                    adult2_first_name varchar(255) NULL,
                    adult2_last_name varchar(255) NULL,
                    adult2_email varchar(255) NULL,
                    adult1_guests int(11) DEFAULT 0,
                    adult2_guests int(11) DEFAULT 0,
                    school varchar(255) NULL,
                    status enum('pending','approved','rejected') DEFAULT 'pending',
                    participant_id int(11) NULL,
                    admin_note varchar(500) NULL,
                    created_at timestamp DEFAULT CURRENT_TIMESTAMP,
                    updated_at timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    decided_at datetime NULL,
                    PRIMARY KEY (id),
                    KEY event_id (event_id),
                    KEY code_id (code_id),
                    KEY email (email(191)),
                    KEY participant_id (participant_id)
                ) $charset_collate;";
                dbDelta($sql_families);
            }

            // Créer la table des enfants si nécessaire (sans DROP)
            if ($this->wpdb->get_var("SHOW TABLES LIKE '{$this->tables['family_children']}'") !== $this->tables['family_children']) {
                $sql_children = "CREATE TABLE {$this->tables['family_children']} (
                    id int(11) NOT NULL AUTO_INCREMENT,
                    family_id int(11) NOT NULL,
                    first_name varchar(255) NOT NULL,
                    last_name varchar(255) NOT NULL,
                    class_name varchar(50) NULL,
                    created_at timestamp DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY family_id (family_id)
                ) $charset_collate;";
                dbDelta($sql_children);
            }

            // Étendre l'ENUM type de la table email_templates avec 'family_approved' (additif)
            $templates_table = $this->tables['email_templates'];
            $type_row = $this->wpdb->get_row("SHOW COLUMNS FROM {$templates_table} WHERE Field = 'type'");
            if ($type_row && strpos($type_row->Type, 'family_approved') === false) {
                $this->wpdb->query(
                    "ALTER TABLE {$templates_table} MODIFY type enum('welcome','reminder','quota_approved','quota_refused','family_approved') NOT NULL"
                );
            }

            // Colonne inscription_mode sur events ('family' ou 'simple')
            $events_columns_340 = $this->wpdb->get_col("DESCRIBE {$this->tables['events']}");
            if (!in_array('inscription_mode', $events_columns_340)) {
                $this->wpdb->query("ALTER TABLE {$this->tables['events']} ADD COLUMN inscription_mode varchar(10) NOT NULL DEFAULT 'family' AFTER inscription_deadline");
            }

            update_option('qr_kermesse_db_version', '3.4.1');
        }

        // Migration 3.4.2 : invités nommés du dossier famille + email adulte 2
        if (version_compare($current_version, '3.4.2', '<')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $charset_collate = $this->wpdb->get_charset_collate();

            // Option événement : autoriser les invités supplémentaires nommés
            $events_columns_342 = $this->wpdb->get_col("DESCRIBE {$this->tables['events']}");
            if (!in_array('family_guests_enabled', $events_columns_342)) {
                $this->wpdb->query("ALTER TABLE {$this->tables['events']} ADD COLUMN family_guests_enabled tinyint(1) DEFAULT 0 AFTER inscription_mode");
            }

            // Email de l'adulte 2 sur le dossier famille
            $families_columns_342 = $this->wpdb->get_col("DESCRIBE {$this->tables['families']}");
            if (!in_array('adult2_email', $families_columns_342)) {
                $this->wpdb->query("ALTER TABLE {$this->tables['families']} ADD COLUMN adult2_email varchar(255) NULL AFTER adult2_last_name");
            }

            // Table des invités nommés du dossier famille (même pattern que family_children)
            if ($this->wpdb->get_var("SHOW TABLES LIKE '{$this->tables['family_guests']}'") !== $this->tables['family_guests']) {
                $sql_guests = "CREATE TABLE {$this->tables['family_guests']} (
                    id int(11) NOT NULL AUTO_INCREMENT,
                    family_id int(11) NOT NULL,
                    first_name varchar(255) NOT NULL,
                    last_name varchar(255) NOT NULL,
                    created_at timestamp DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY family_id (family_id)
                ) $charset_collate;";
                dbDelta($sql_guests);
            }

            update_option('qr_kermesse_db_version', '3.4.2');
        }

        // Migration 3.4.3 : propositions de modification de dossier famille (validation admin)
        if (version_compare($current_version, '3.4.3', '<')) {
            $families_columns_343 = $this->wpdb->get_col("DESCRIBE {$this->tables['families']}");
            if (!in_array('pending_changes', $families_columns_343)) {
                $this->wpdb->query("ALTER TABLE {$this->tables['families']} ADD COLUMN pending_changes longtext NULL AFTER admin_note");
            }
            if (!in_array('pending_changes_at', $families_columns_343)) {
                $this->wpdb->query("ALTER TABLE {$this->tables['families']} ADD COLUMN pending_changes_at datetime NULL AFTER pending_changes");
            }

            update_option('qr_kermesse_db_version', '3.4.3');
        }

        // Migration 3.5.0 : email facultatif sur les participants (entrées sans adresse mail)
        // La contrainte UNIQUE (event_id, email) accepte plusieurs NULL — les participants
        // sans email peuvent donc coexister dans le même événement.
        if (version_compare($current_version, '3.5.0', '<')) {
            $email_row_350 = $this->wpdb->get_row("SHOW COLUMNS FROM {$this->tables['participants']} WHERE Field = 'email'");
            if ($email_row_350 && $email_row_350->Null !== 'YES') {
                $this->wpdb->query("ALTER TABLE {$this->tables['participants']} MODIFY email varchar(255) NULL");
            }
            update_option('qr_kermesse_db_version', '3.5.0');
        }
    }

    /**
     * Nettoyer les tables corrompues
     */
    private function cleanup_corrupted_tables() {
        // Liste de toutes les tables à vérifier
        $tables_to_check = array_keys($this->tables);
        
        foreach ($tables_to_check as $table_key) {
            $table_name = $this->get_table_name($table_key);
            
            if ($table_name && $this->wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name) {
                try {
                    // Tenter de décrire la table pour vérifier sa structure
                    $columns = $this->wpdb->get_results("DESCRIBE $table_name");
                    
                    if (empty($columns)) {
                        // Table vide ou corrompue
                        error_log("QR Kermesse: Table corrompue détectée - $table_name - Suppression");
                        $this->wpdb->query("DROP TABLE IF EXISTS $table_name");
                    }
                } catch (Exception $e) {
                    // Erreur lors de la vérification, supprimer la table
                    error_log("QR Kermesse: Erreur lors de la vérification de $table_name - " . $e->getMessage());
                    $this->wpdb->query("DROP TABLE IF EXISTS $table_name");
                }
            }
        }
    }
    
    /**
     * Supprimer toutes les tables (désinstallation)
     */
    public function drop_tables() {
        foreach ($this->tables as $table) {
            $this->wpdb->query("DROP TABLE IF EXISTS $table");
        }
        
        delete_option('qr_kermesse_db_version');
    }
}
?>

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
            'participant_requests' => $wpdb->prefix . 'qr_kermesse_participant_requests',
            'event_settings' => $wpdb->prefix . 'qr_kermesse_event_settings'
        ];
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
    public function get_table_name($table) {
        return isset($this->tables[$table]) ? $this->tables[$table] : null;
    }
    
    /**
     * Créer toutes les tables
     */
    public function create_tables() {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        
        $charset_collate = $this->wpdb->get_charset_collate();
        
        // Nettoyer les tables existantes si elles ont des erreurs
        $this->cleanup_corrupted_tables();
        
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
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY date_start (date_start)
        ) $charset_collate;";
        
        dbDelta($sql_events);
        
        // Table des participants
        $sql_participants = "CREATE TABLE {$this->tables['participants']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            event_id int(11) NOT NULL,
            name varchar(255) NOT NULL,
            first_name varchar(255),
            email varchar(255) NOT NULL,
            phone varchar(50),
            address text,
            postal_code varchar(10),
            city varchar(255),
            status enum('registered','checked_in','cancelled') DEFAULT 'registered',
            guest_quota int(11) DEFAULT 0,
            qr_code varchar(255) UNIQUE NOT NULL,
            modification_token varchar(255),
            token_expires_at datetime,
            checked_in_at timestamp NULL,
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY email (email),
            KEY modification_token (modification_token),
            KEY status (status),
            UNIQUE KEY unique_event_email (event_id, email)
        ) $charset_collate;";
        
        dbDelta($sql_participants);
        
        // Table des scans
        $sql_scans = "CREATE TABLE {$this->tables['scans']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            participant_id int(11) NOT NULL,
            scanned_at timestamp DEFAULT CURRENT_TIMESTAMP,
            scanned_by int(11),
            notes text,
            PRIMARY KEY (id),
            KEY participant_id (participant_id),
            KEY scanned_at (scanned_at),
            KEY scanned_by (scanned_by)
        ) $charset_collate;";
        
        dbDelta($sql_scans);
        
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
        
        dbDelta($sql_logs);
        
        // Table des logs d'emails
        $sql_email_logs = "CREATE TABLE {$this->tables['email_logs']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            participant_id int(11) NOT NULL,
            email_type enum('qr_code','quota_response','reminder') DEFAULT 'qr_code',
            status enum('sent','failed','pending') NOT NULL,
            error_message text,
            sent_at timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY participant_id (participant_id),
            KEY status (status),
            KEY sent_at (sent_at)
        ) $charset_collate;";
        
        dbDelta($sql_email_logs);
        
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
        
        dbDelta($sql_requests);
        
        // Table des paramètres d'événements
        $sql_settings = "CREATE TABLE {$this->tables['event_settings']} (
            id int(11) NOT NULL AUTO_INCREMENT,
            event_id int(11) NOT NULL,
            setting_key varchar(255) NOT NULL,
            setting_value longtext,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY setting_key (setting_key),
            UNIQUE KEY unique_event_setting (event_id, setting_key)
        ) $charset_collate;";
        
        dbDelta($sql_settings);
        
        // Enregistrer la version de la base de données
        update_option('qr_kermesse_db_version', '3.0.0');
        
        // Mettre à jour la structure si nécessaire
        $this->update_database_structure();
        
        return true;
    }
    
    /**
     * Vérifier si les tables existent
     */
    public function tables_exist() {
        foreach ($this->tables as $table) {
            if ($this->wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
                return false;
            }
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
        
        if (version_compare($current_version, '3.1.0', '<')) {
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
            
            update_option('qr_kermesse_db_version', '3.1.0');
        }
    }

    /**
     * Nettoyer les tables corrompues
     */
    private function cleanup_corrupted_tables() {
        // Supprimer les tables qui pourraient avoir des erreurs de structure
        $tables_to_clean = ['participants', 'scans', 'logs', 'email_logs', 'participant_requests'];
        
        foreach ($tables_to_clean as $table) {
            $table_name = $this->get_table_name($table);
            if ($table_name && $this->wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name) {
                // Vérifier si la table a des erreurs de structure
                $create_table = $this->wpdb->get_var("SHOW CREATE TABLE $table_name", 1);
                if (strpos($create_table, 'Duplicate key name') !== false || 
                    strpos($create_table, 'qr_code') === false) {
                    // Supprimer la table corrompue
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

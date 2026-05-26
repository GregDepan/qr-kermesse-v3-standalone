<?php
/**
 * Classe de gestion des logs
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
         ];
        
        // Insérer en base de données
        $result = $database->insert('logs', $data);asse QR_Kermesse_Logger
 * 
 * Système de journalisation pour le plugin
 */
class QR_Kermesse_Logger {
    
    /**
     * Instance unique
     */
    private static $instance = null;
    
    /**
     * Niveaux de log
     */
    const LEVEL_DEBUG = 'debug';
    const LEVEL_INFO = 'info';
    const LEVEL_WARNING = 'warning';
    const LEVEL_ERROR = 'error';
    const LEVEL_CRITICAL = 'critical';
    
    /**
     * Base de données
     */
    private $database;
    
    /**
     * Activer/désactiver les logs
     */
    private $logging_enabled = true;
    
    /**
     * Constructeur privé
     */
    private function __construct() {
        // Ne pas instancier Database dans le constructeur pour éviter les dépendances circulaires
        $this->logging_enabled = get_option('qr_kermesse_logging_enabled', true);
    }
    
    /**
     * Obtenir l'instance de database de manière lazy
     */
    private function get_database() {
        if ($this->database === null && class_exists('QR_Kermesse_Database')) {
            $this->database = QR_Kermesse_Database::get_instance();
        }
        return $this->database;
    }
    
    /**
     * Obtenir l'instance unique
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Log de debug
     */
    public function debug($message, $context = []) {
        $this->log(self::LEVEL_DEBUG, $message, $context);
    }
    
    /**
     * Log d'information
     */
    public function info($message, $context = []) {
        $this->log(self::LEVEL_INFO, $message, $context);
    }
    
    /**
     * Log d'avertissement
     */
    public function warning($message, $context = []) {
        $this->log(self::LEVEL_WARNING, $message, $context);
    }
    
    /**
     * Log d'erreur
     */
    public function error($message, $context = []) {
        $this->log(self::LEVEL_ERROR, $message, $context);
    }
    
    /**
     * Log critique
     */
    public function critical($message, $context = []) {
        $this->log(self::LEVEL_CRITICAL, $message, $context);
    }
    
    /**
     * Enregistrer un log
     */
    public function log($level, $message, $context = []) {
        if (!$this->logging_enabled) {
            return false;
        }
        
        // Informations sur l'utilisateur et la requête
        $user_id = get_current_user_id();
        $ip_address = $this->get_client_ip();
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        
        // Toujours enregistrer dans le log WordPress
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            $log_message = sprintf(
                '[QR Kermesse] [%s] %s %s',
                strtoupper($level),
                $message,
                !empty($context) ? '- Context: ' . json_encode($context) : ''
            );
            error_log($log_message);
        }
        
        // Vérifier si la table de logs existe avant d'essayer d'y écrire
        $database = $this->get_database();
        if (!$database || !$database->tables_exist()) {
            // Si les tables n'existent pas encore, on s'arrête ici (pendant l'activation par exemple)
            return true;
        }
        
        // Préparer les données pour la base
        $data = [
            'level' => $level,
            'message' => $message,
            'context' => !empty($context) ? json_encode($context) : null,
            'event_id' => isset($context['event_id']) ? $context['event_id'] : null,
            'user_id' => $user_id ?: null,
            'ip_address' => $ip_address,
            'user_agent' => $user_agent,
            'created_at' => current_time('mysql')
        ];
        
        // Enregistrer en base de données
        $result = $this->database->insert('logs', $data);
        
        return $result !== false;
    }
    
    /**
     * Obtenir l'adresse IP du client
     */
    private function get_client_ip() {
        $ip_keys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
        
        foreach ($ip_keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
        
        return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
    }
    
    /**
     * Obtenir les logs
     */
    public function get_logs($args = []) {
        $defaults = [
            'level' => null,
            'event_id' => null,
            'user_id' => null,
            'limit' => 100,
            'offset' => 0,
            'order_by' => 'created_at',
            'order' => 'DESC'
        ];
        
        $args = wp_parse_args($args, $defaults);
        
        $where_clauses = [];
        $params = [];
        
        if ($args['level']) {
            $where_clauses[] = 'level = %s';
            $params[] = $args['level'];
        }
        
        if ($args['event_id']) {
            $where_clauses[] = 'event_id = %d';
            $params[] = $args['event_id'];
        }
        
        if ($args['user_id']) {
            $where_clauses[] = 'user_id = %d';
            $params[] = $args['user_id'];
        }
        
        $where_sql = !empty($where_clauses) ? 'WHERE ' . implode(' AND ', $where_clauses) : '';
        
        $database = $this->get_database();
        if (!$database) {
            return [];
        }
        
        $sql = "SELECT * FROM {$database->get_table_name('logs')} 
                {$where_sql} 
                ORDER BY {$args['order_by']} {$args['order']} 
                LIMIT %d OFFSET %d";
        
        $params[] = $args['limit'];
        $params[] = $args['offset'];
        
        return $database->get_results($sql, $params);
    }
    
    /**
     * Compter les logs
     */
    public function count_logs($args = []) {
        $where_clauses = [];
        $params = [];
        
        if (isset($args['level'])) {
            $where_clauses[] = 'level = %s';
            $params[] = $args['level'];
        }
        
        if (isset($args['event_id'])) {
            $where_clauses[] = 'event_id = %d';
            $params[] = $args['event_id'];
        }
        
        if (isset($args['user_id'])) {
            $where_clauses[] = 'user_id = %d';
            $params[] = $args['user_id'];
        }
        
        $where_sql = !empty($where_clauses) ? 'WHERE ' . implode(' AND ', $where_clauses) : '';
        
        $database = $this->get_database();
        if (!$database) {
            return 0;
        }
        
        $sql = "SELECT COUNT(*) FROM {$database->get_table_name('logs')} {$where_sql}";
        
        return (int) $database->get_var($sql, $params);
    }
    
    /**
     * Nettoyer les anciens logs
     */
    public function cleanup_old_logs($days = 30) {
        $database = $this->get_database();
        if (!$database) {
            return;
        }
        
        $date_threshold = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        $deleted = $database->delete('logs', [
            'created_at' => $date_threshold
        ], ['%s']);
        
        if ($deleted !== false) {
            $this->info("Nettoyage des logs : {$deleted} entrées supprimées (plus de {$days} jours)");
        }
        
        return $deleted;
    }
    
    /**
     * Activer/désactiver les logs
     */
    public function set_logging_enabled($enabled) {
        $this->logging_enabled = (bool) $enabled;
        update_option('qr_kermesse_logging_enabled', $this->logging_enabled);
    }
    
    /**
     * Vérifier si les logs sont activés
     */
    public function is_logging_enabled() {
        return $this->logging_enabled;
    }
    
    /**
     * Obtenir les statistiques des logs
     */
    public function get_log_stats() {
        $stats = [];
        
        $levels = [self::LEVEL_DEBUG, self::LEVEL_INFO, self::LEVEL_WARNING, self::LEVEL_ERROR, self::LEVEL_CRITICAL];
        
        foreach ($levels as $level) {
            $stats[$level] = $this->count_logs(['level' => $level]);
        }
        
        $stats['total'] = $this->count_logs();
        
        return $stats;
    }
}

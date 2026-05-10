<?php
/**
 * Classe de gestion de la sécurité
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_Security
 * 
 * Gère tous les aspects sécurité du plugin
 */
class QR_Kermesse_Security {
    
    /**
     * Instance unique
     */
    private static $instance = null;
    
    /**
     * Nonce pour les actions admin
     */
    const ADMIN_NONCE = 'qr_kermesse_admin_nonce';
    
    /**
     * Nonce pour le scanner
     */
    const SCANNER_NONCE = 'qr_kermesse_scanner_nonce';
    
    /**
     * Nonce pour l'API
     */
    const API_NONCE = 'qr_kermesse_api_nonce';
    
    /**
     * Constructeur privé
     */
    private function __construct() {
        // Hooks de sécurité
        add_action('init', [$this, 'init_security']);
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
     * Initialiser la sécurité
     */
    public function init_security() {
        // Désactiver l'édition de fichiers depuis l'admin
        if (!defined('DISALLOW_FILE_EDIT')) {
            define('DISALLOW_FILE_EDIT', true);
        }
    }
    
    /**
     * Créer un nonce
     */
    public function create_nonce($action = self::ADMIN_NONCE) {
        return wp_create_nonce($action);
    }
    
    /**
     * Vérifier un nonce
     */
    public function verify_nonce($nonce, $action = self::ADMIN_NONCE) {
        return wp_verify_nonce($nonce, $action);
    }
    
    /**
     * Vérifier les permissions utilisateur
     */
    public function check_permissions($capability = 'manage_options') {
        return current_user_can($capability);
    }
    
    /**
     * Vérifier si l'utilisateur peut gérer les événements
     */
    public function can_manage_events() {
        return $this->check_permissions('manage_options') || 
               $this->check_permissions('qr_kermesse_manage_events');
    }
    
    /**
     * Vérifier si l'utilisateur peut scanner
     */
    public function can_scan() {
        return $this->check_permissions('manage_options') || 
               $this->check_permissions('qr_kermesse_scan') ||
               $this->check_permissions('qr_kermesse_manage_events');
    }
    
    /**
     * Vérifier si l'utilisateur peut voir les statistiques
     */
    public function can_view_stats() {
        return $this->check_permissions('manage_options') || 
               $this->check_permissions('qr_kermesse_view_stats');
    }
    
    /**
     * Nettoyer et valider les données d'entrée
     */
    public function sanitize_input($data, $type = 'text') {
        switch ($type) {
            case 'text':
                return sanitize_text_field($data);
            
            case 'textarea':
                return sanitize_textarea_field($data);
            
            case 'email':
                return sanitize_email($data);
            
            case 'url':
                return esc_url_raw($data);
            
            case 'int':
                return (int) $data;
            
            case 'float':
                return (float) $data;
            
            case 'bool':
                return (bool) $data;
            
            case 'array':
                return is_array($data) ? array_map([$this, 'sanitize_array_recursive'], $data) : [];
            
            case 'json':
                if (is_string($data)) {
                    $decoded = json_decode($data, true);
                    return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
                }
                return $data;
            
            case 'qr_code':
                return $this->sanitize_qr_code($data);
            
            default:
                return sanitize_text_field($data);
        }
    }
    
    /**
     * Nettoyer récursivement un tableau
     */
    private function sanitize_array_recursive($item) {
        if (is_array($item)) {
            return array_map([$this, 'sanitize_array_recursive'], $item);
        } else {
            return sanitize_text_field($item);
        }
    }
    
    /**
     * Nettoyer un code QR
     */
    private function sanitize_qr_code($code) {
        // Supprimer les espaces et caractères spéciaux dangereux
        $code = trim($code);
        $code = preg_replace('/[^a-zA-Z0-9\-_]/', '', $code);
        return $code;
    }
    
    /**
     * Valider un code QR
     */
    public function validate_qr_code($code) {
        $clean_code = $this->sanitize_qr_code($code);
        
        // Vérifications
        if (empty($clean_code)) {
            return new WP_Error('invalid_qr', 'Code QR vide ou invalide');
        }
        
        if (strlen($clean_code) < 3) {
            return new WP_Error('invalid_qr', 'Code QR trop court (minimum 3 caractères)');
        }
        
        if (strlen($clean_code) > 255) {
            return new WP_Error('invalid_qr', 'Code QR trop long (maximum 255 caractères)');
        }
        
        return $clean_code;
    }
    
    /**
     * Valider un email
     */
    public function validate_email($email) {
        $clean_email = $this->sanitize_input($email, 'email');
        
        if (!is_email($clean_email)) {
            return new WP_Error('invalid_email', 'Adresse email invalide');
        }
        
        return $clean_email;
    }
    
    /**
     * Valider une date depuis un input HTML (datetime-local ou autre)
     */
    public function validate_date($date) {
        // Accepte Y-m-d\TH:i (HTML5) ou Y-m-d H:i:s
        if (empty($date)) {
            return new WP_Error('invalid_date', 'Date vide');
        }
        // Si format HTML5 (Y-m-d\TH:i)
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $date)) {
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $date);
            if ($dt) {
                return $dt->format('Y-m-d H:i:s');
            }
        }
        // Si format SQL (Y-m-d H:i:s)
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date)) {
            $dt = DateTime::createFromFormat('Y-m-d H:i:s', $date);
            if ($dt) {
                return $dt->format('Y-m-d H:i:s');
            }
        }
        // Si format Y-m-d H:i
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $date)) {
            $dt = DateTime::createFromFormat('Y-m-d H:i', $date);
            if ($dt) {
                return $dt->format('Y-m-d H:i:s');
            }
        }
        return new WP_Error('invalid_date', 'Format de date invalide');
    }
    
    /**
     * Échapper des données pour l'affichage
     */
    public function escape_output($data, $context = 'html') {
        switch ($context) {
            case 'html':
                return esc_html($data);
            
            case 'attr':
                return esc_attr($data);
            
            case 'url':
                return esc_url($data);
            
            case 'js':
                return esc_js($data);
            
            case 'textarea':
                return esc_textarea($data);
            
            default:
                return esc_html($data);
        }
    }
    
    /**
     * Générer un token sécurisé
     */
    public function generate_secure_token($length = 32) {
        return wp_generate_password($length, false);
    }
    
    /**
     * Générer un code QR unique
     */
    public function generate_unique_qr_code($prefix = 'QRK', $length = 8) {
        $database = QR_Kermesse_Database::get_instance();
        
        do {
            $random = wp_generate_password($length, false, false);
            $qr_code = $prefix . $random;
            
            // Vérifier l'unicité en base
            $exists = $database->get_var(
                "SELECT id FROM {$database->get_table_name('participants')} WHERE qr_code = %s",
                [$qr_code]
            );
            
        } while ($exists);
        
        return $qr_code;
    }
    
    /**
     * Vérifier la force d'un mot de passe
     */
    public function check_password_strength($password) {
        $score = 0;
        $feedback = [];
        
        // Longueur
        if (strlen($password) >= 8) {
            $score++;
        } else {
            $feedback[] = 'Au moins 8 caractères';
        }
        
        // Majuscules
        if (preg_match('/[A-Z]/', $password)) {
            $score++;
        } else {
            $feedback[] = 'Au moins une majuscule';
        }
        
        // Minuscules
        if (preg_match('/[a-z]/', $password)) {
            $score++;
        } else {
            $feedback[] = 'Au moins une minuscule';
        }
        
        // Chiffres
        if (preg_match('/[0-9]/', $password)) {
            $score++;
        } else {
            $feedback[] = 'Au moins un chiffre';
        }
        
        // Caractères spéciaux
        if (preg_match('/[^A-Za-z0-9]/', $password)) {
            $score++;
        } else {
            $feedback[] = 'Au moins un caractère spécial';
        }
        
        return [
            'score' => $score,
            'max_score' => 5,
            'strength' => $this->get_strength_label($score),
            'feedback' => $feedback
        ];
    }
    
    /**
     * Obtenir le label de force du mot de passe
     */
    private function get_strength_label($score) {
        switch ($score) {
            case 0:
            case 1:
                return 'Très faible';
            case 2:
                return 'Faible';
            case 3:
                return 'Moyen';
            case 4:
                return 'Fort';
            case 5:
                return 'Très fort';
            default:
                return 'Inconnu';
        }
    }
    
    /**
     * Logger les tentatives de sécurité
     */
    public function log_security_event($event, $details = []) {
        $logger = QR_Kermesse_Logger::get_instance();
        
        $context = array_merge($details, [
            'security_event' => $event,
            'user_ip' => $this->get_client_ip(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '',
            'user_id' => get_current_user_id()
        ]);
        
        $logger->warning("Événement de sécurité : {$event}", $context);
    }
    
    /**
     * Obtenir l'IP du client
     */
    private function get_client_ip() {
        $ip_keys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
        
        foreach ($ip_keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        
        return 'unknown';
    }
    
    /**
     * Vérifier si une IP est dans une liste noire
     */
    public function is_ip_blacklisted($ip = null) {
        if ($ip === null) {
            $ip = $this->get_client_ip();
        }
        
        $blacklist = get_option('qr_kermesse_ip_blacklist', []);
        
        return in_array($ip, $blacklist);
    }
    
    /**
     * Ajouter une IP à la liste noire
     */
    public function blacklist_ip($ip, $reason = '') {
        $blacklist = get_option('qr_kermesse_ip_blacklist', []);
        
        if (!in_array($ip, $blacklist)) {
            $blacklist[] = $ip;
            update_option('qr_kermesse_ip_blacklist', $blacklist);
            
            $this->log_security_event('ip_blacklisted', [
                'ip' => $ip,
                'reason' => $reason
            ]);
        }
    }
    
    /**
     * Limiter le taux de requêtes
     */
    public function rate_limit($action, $limit = 10, $window = 300) { // 10 requêtes par 5 minutes
        $ip = $this->get_client_ip();
        $key = "rate_limit_{$action}_{$ip}";
        
        $cache = QR_Kermesse_Cache::get_instance();
        $current_count = $cache->get($key, 0);
        
        if ($current_count >= $limit) {
            $this->log_security_event('rate_limit_exceeded', [
                'action' => $action,
                'ip' => $ip,
                'count' => $current_count,
                'limit' => $limit
            ]);
            
            return false;
        }
        
        $cache->set($key, $current_count + 1, $window);
        
        return true;
    }
    
    /**
     * Vérifier une requête AJAX
     *
     * @param string $nonce Nonce attendu
     * @param string $action Action associée au nonce
     * @return bool True si la requête est valide, sinon false
     */
    public function verify_ajax_request($nonce, $action) {
        if (!isset($_POST[$nonce]) || !wp_verify_nonce($_POST[$nonce], $action)) {
            return false;
        }
        return true;
    }
}

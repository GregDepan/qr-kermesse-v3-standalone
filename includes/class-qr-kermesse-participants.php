<?php
/**
 * Classe de gestion des participants
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_Participants
 */
class QR_Kermesse_Participants {
    
    private static $instance = null;
    private $database;
    private $email;
    
    private function __construct() {
        if (class_exists('QR_Kermesse_Database')) {
            $this->database = QR_Kermesse_Database::get_instance();
        }
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Ajouter un participant
     */
    public function add_participant($data) {
        if (!$this->database) {
            return false;
        }
        
        // Validation des données
        $participant_data = [
            'event_id' => intval($data['event_id'] ?? 0),
            'name' => sanitize_text_field($data['name'] ?? ''),
            'first_name' => sanitize_text_field($data['first_name'] ?? ''),
            'email' => sanitize_email($data['email'] ?? ''),
            'phone' => sanitize_text_field($data['phone'] ?? ''),
            'address' => sanitize_textarea_field($data['address'] ?? ''),
            'postal_code' => sanitize_text_field($data['postal_code'] ?? ''),
            'city' => sanitize_text_field($data['city'] ?? ''),
            'status' => 'registered',
            'guest_quota' => intval($data['guest_quota'] ?? 0),
            'qr_code' => $this->generate_qr_code(),
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql')
        ];
        
        // Validation de base (event_id obligatoire)
        if (!$participant_data['event_id']) {
            return false;
        }
        
        // Récupérer les champs obligatoires pour l'événement et valider
        $required_fields = $this->get_required_fields($participant_data['event_id']);
        foreach ($required_fields as $field) {
            if ($field === 'email' && empty($participant_data['email'])) return false;
            if ($field === 'name' && empty($participant_data['name'])) return false;
            if ($field === 'first_name' && empty($participant_data['first_name'])) return false;
            if ($field === 'phone' && empty($participant_data['phone'])) return false;
            if ($field === 'address' && empty($participant_data['address'])) return false;
            if ($field === 'postal_code' && empty($participant_data['postal_code'])) return false;
            if ($field === 'city' && empty($participant_data['city'])) return false;
        }
        
        // Vérifier si l'email existe déjà pour cet événement
        $existing = $this->database->get_var(
            "SELECT id FROM {$this->database->get_table_name('participants')} 
             WHERE event_id = %d AND email = %s",
            [$participant_data['event_id'], $participant_data['email']]
        );
        
        if ($existing) {
            return false; // Email déjà utilisé
        }
        
        return $this->database->insert('participants', $participant_data);
    }
    
    /**
     * Générer un code QR unique
     */
    private function generate_qr_code() {
        return 'QR_' . time() . '_' . wp_generate_password(10, false);
    }
    
    /**
     * Obtenir les participants d'un événement
     */
    public function get_participants_by_event($event_id, $args = []) {
        if (!$this->database) {
            return [];
        }
        
        $defaults = [
            'limit' => 50,
            'offset' => 0,
            'status' => '',
            'search' => ''
        ];
        
        $args = wp_parse_args($args, $defaults);
        
        $where_clauses = ['event_id = %d'];
        $params = [$event_id];
        
        if (!empty($args['status'])) {
            $where_clauses[] = 'status = %s';
            $params[] = $args['status'];
        }
        
        if (!empty($args['search'])) {
            $where_clauses[] = '(name LIKE %s OR email LIKE %s)';
            $search_term = '%' . $args['search'] . '%';
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        $where_sql = implode(' AND ', $where_clauses);
        
        $sql = "SELECT * FROM {$this->database->get_table_name('participants')} 
                WHERE {$where_sql} 
                ORDER BY created_at DESC 
                LIMIT %d OFFSET %d";
        
        $params[] = $args['limit'];
        $params[] = $args['offset'];
        
        return $this->database->get_results($sql, $params);
    }
    
    /**
     * Compter les participants d'un événement
     */
    public function count_participants($event_id, $status = '') {
        if (!$this->database) {
            return 0;
        }
        
        if ($status) {
            return (int) $this->database->get_var(
                "SELECT COUNT(*) FROM {$this->database->get_table_name('participants')} 
                 WHERE event_id = %d AND status = %s",
                [$event_id, $status]
            );
        } else {
            return (int) $this->database->get_var(
                "SELECT COUNT(*) FROM {$this->database->get_table_name('participants')} 
                 WHERE event_id = %d",
                [$event_id]
            );
        }
    }
    
    /**
     * Mettre à jour le statut d'un participant
     */
    public function update_status($participant_id, $status) {
        if (!$this->database) {
            return false;
        }
        
        return $this->database->update(
            'participants',
            [
                'status' => $status,
                'updated_at' => current_time('mysql')
            ],
            ['id' => $participant_id]
        );
    }
    
    /**
     * Supprimer un participant
     */
    public function delete_participant($participant_id) {
        if (!$this->database) {
            return false;
        }
        
        return $this->database->delete('participants', ['id' => $participant_id]);
    }
    
    /**
     * Récupérer les champs obligatoires pour les participants d'un événement
     */
    public function get_required_fields($event_id) {
        if (!$this->database) return ['email'];
        $row = $this->database->get_row(
            "SELECT setting_value FROM {$this->database->get_table_name('event_settings')} WHERE event_id = %d AND setting_key = 'required_fields'",
            [$event_id]
        );
        if ($row && !empty($row->setting_value)) {
            $fields = json_decode($row->setting_value, true);
            if (is_array($fields) && in_array('email', $fields)) return $fields;
        }
        return ['email'];
    }
}
?>

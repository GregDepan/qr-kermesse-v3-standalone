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
            'school' => sanitize_text_field($data['school'] ?? ''),
            'class_name' => sanitize_text_field($data['class_name'] ?? ''),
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
        // (l'import CSV peut passer 'email_optional' => true pour importer sans adresse mail)
        $email_optional = !empty($data['email_optional']) || empty($participant_data['email']);
        $required_fields = $this->get_required_fields($participant_data['event_id']);
        foreach ($required_fields as $field) {
            if ($field === 'email' && $email_optional) continue;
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
        
        // Email vide → NULL (la contrainte UNIQUE (event_id, email) autorise plusieurs NULL)
        if (empty($participant_data['email'])) {
            $participant_data['email'] = null;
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
     * Obtenir les participants d'un événement avec informations de scan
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
        
        // D'abord, récupérer les participants de base
        $where_clauses = ['p.event_id = %d'];
        $params = [$event_id];
        
        if (!empty($args['status'])) {
            $where_clauses[] = 'p.status = %s';
            $params[] = $args['status'];
        }
        
        if (!empty($args['search'])) {
            $where_clauses[] = '(p.name LIKE %s OR p.email LIKE %s)';
            $search_term = '%' . $args['search'] . '%';
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        $where_sql = implode(' AND ', $where_clauses);
        
        // Requête simplifiée pour éviter les problèmes de JOIN complexe
        global $wpdb;
        $participants_table = $wpdb->prefix . 'qr_kermesse_participants';
        $scans_table = $wpdb->prefix . 'qr_kermesse_scans';
        
        // D'abord récupérer tous les participants
        $participants_sql = "SELECT * FROM {$participants_table} p 
                            WHERE {$where_sql} 
                            ORDER BY p.created_at DESC 
                            LIMIT %d OFFSET %d";
        
        $params[] = $args['limit'];
        $params[] = $args['offset'];
        
        $participants = $wpdb->get_results($wpdb->prepare($participants_sql, $params));
        
        // Ensuite, pour chaque participant, calculer ses statistiques de scan
        if ($participants) {
            foreach ($participants as &$participant) {
                // Compter les scans pour ce participant
                $scan_stats = $wpdb->get_row($wpdb->prepare(
                    "SELECT COUNT(*) as total_scans,
                            COALESCE(SUM(guests_count), 0) as total_guests_scanned,
                            MAX(scanned_at) as last_scan_date
                     FROM {$scans_table} 
                     WHERE participant_id = %d",
                    $participant->id
                ));
                
                if ($scan_stats) {
                    $participant->total_scans = (int)$scan_stats->total_scans;
                    $participant->total_guests_scanned = (int)$scan_stats->total_guests_scanned;
                    $participant->last_scan_date = $scan_stats->last_scan_date;
                    $participant->remaining_quota = max(0, $participant->guest_quota - $participant->total_guests_scanned);
                } else {
                    $participant->total_scans = 0;
                    $participant->total_guests_scanned = 0;
                    $participant->last_scan_date = null;
                    $participant->remaining_quota = $participant->guest_quota;
                }
            }
        }
        
        return $participants ?: [];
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
        if (!$this->database) {
            return ['email'];
        }
        
        $row = $this->database->get_row(
            "SELECT setting_value FROM {$this->database->get_table_name('event_settings')} WHERE event_id = %d AND setting_key = 'required_fields'",
            [$event_id]
        );
        
        if ($row && !empty($row->setting_value)) {
            $fields = json_decode($row->setting_value, true);
            
            if (is_array($fields)) {
                // S'assurer que 'email' est toujours inclus s'il n'y est pas
                if (!in_array('email', $fields)) {
                    $fields[] = 'email';
                }
                return $fields;
            }
        }
        
        // Fallback par défaut
        return ['email'];
    }
    
    /**
     * Obtenir l'historique des scans d'un participant
     */
    public function get_participant_scans($participant_id) {
        if (!$this->database) {
            return [];
        }
        
        global $wpdb;
        $sql = "SELECT s.*, 
                       u.display_name as scanned_by_name
                FROM {$this->database->get_table_name('scans')} s
                LEFT JOIN {$wpdb->users} u ON s.scanned_by = u.ID
                WHERE s.participant_id = %d
                ORDER BY s.scanned_at DESC";
        
        return $this->database->get_results($sql, [$participant_id]);
    }
    
    /**
     * Obtenir un résumé des scans pour tous les participants d'un événement
     */
    public function get_scan_summary_by_event($event_id) {
        if (!$this->database) {
            return [];
        }
        
        $sql = "SELECT p.id as participant_id,
                       p.name,
                       p.email,
                       p.guest_quota,
                       COUNT(s.id) as total_scans,
                       COALESCE(SUM(s.guests_count), 0) as total_guests_scanned,
                       MAX(s.scanned_at) as last_scan_date,
                       (p.guest_quota - COALESCE(SUM(s.guests_count), 0)) as remaining_quota
                FROM {$this->database->get_table_name('participants')} p
                LEFT JOIN {$this->database->get_table_name('scans')} s ON p.id = s.participant_id
                WHERE p.event_id = %d
                GROUP BY p.id
                ORDER BY p.name";
        
        return $this->database->get_results($sql, [$event_id]);
    }
}
?>

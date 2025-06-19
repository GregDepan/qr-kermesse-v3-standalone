<?php
/**
 * Classe Scanner QR
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_Scanner
 */
class QR_Kermesse_Scanner {
    
    private static $instance = null;
    private $database;
    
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
     * Traiter un scan de QR code
     */
    public function process_scan($qr_code) {
        if (!$this->database) {
            return ['success' => false, 'message' => 'Base de données non disponible'];
        }
        
        if (empty($qr_code)) {
            return ['success' => false, 'message' => 'QR Code requis'];
        }
        
        // Chercher le participant
        $participant = $this->database->get_row(
            "SELECT p.*, e.name as event_name, e.allow_guests 
             FROM {$this->database->get_table_name('participants')} p
             JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
             WHERE p.qr_code = %s",
            [$qr_code]
        );
        
        if (!$participant) {
            return ['success' => false, 'message' => 'QR Code invalide'];
        }
        
        // Vérifier le statut
        if ($participant->status === 'checked_in') {
            return [
                'success' => false, 
                'message' => 'Participant déjà scanné',
                'participant' => $participant
            ];
        }
        
        if ($participant->status === 'cancelled') {
            return [
                'success' => false, 
                'message' => 'Participant annulé',
                'participant' => $participant
            ];
        }
        
        // Enregistrer le scan
        $scan_result = $this->record_scan($participant->id);
        
        if ($scan_result) {
            // Mettre à jour le statut du participant
            $this->database->update(
                'participants',
                [
                    'status' => 'checked_in',
                    'checked_in_at' => current_time('mysql')
                ],
                ['id' => $participant->id]
            );
            
            return [
                'success' => true,
                'message' => 'Scan enregistré avec succès',
                'participant' => $participant
            ];
        } else {
            return ['success' => false, 'message' => 'Erreur lors de l\'enregistrement'];
        }
    }
    
    /**
     * Enregistrer un scan
     */
    private function record_scan($participant_id) {
        if (!$this->database) {
            return false;
        }
        
        return $this->database->insert('scans', [
            'participant_id' => $participant_id,
            'scanned_at' => current_time('mysql'),
            'scanned_by' => get_current_user_id()
        ]);
    }
    
    /**
     * Obtenir l'historique des scans
     */
    public function get_recent_scans($limit = 20) {
        if (!$this->database) {
            return [];
        }
        
        return $this->database->get_results(
            "SELECT s.*, p.name, p.email, e.name as event_name
             FROM {$this->database->get_table_name('scans')} s
             JOIN {$this->database->get_table_name('participants')} p ON s.participant_id = p.id
             JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
             ORDER BY s.scanned_at DESC
             LIMIT %d",
            [$limit]
        );
    }
    
    /**
     * Statistiques de scan pour un événement
     */
    public function get_scan_stats($event_id) {
        if (!$this->database) {
            return [];
        }
        
        $total = $this->database->get_var(
            "SELECT COUNT(*) FROM {$this->database->get_table_name('participants')} 
             WHERE event_id = %d",
            [$event_id]
        );
        
        $scanned = $this->database->get_var(
            "SELECT COUNT(*) FROM {$this->database->get_table_name('participants')} 
             WHERE event_id = %d AND status = 'checked_in'",
            [$event_id]
        );
        
        return [
            'total' => (int) $total,
            'scanned' => (int) $scanned,
            'remaining' => (int) ($total - $scanned),
            'percentage' => $total > 0 ? round(($scanned / $total) * 100, 1) : 0
        ];
    }
}
?>

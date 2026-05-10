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
     * Traiter un scan de QR code - Étape 1 : Afficher les infos participant
     */
    public function process_scan($qr_code, $action = 'info') {
        if (!$this->database) {
            return ['success' => false, 'message' => 'Base de données non disponible'];
        }
        
        if (empty($qr_code)) {
            return ['success' => false, 'message' => 'QR Code requis'];
        }
        
        // Chercher le participant - Priorité aux événements actifs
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
        
        // Fallback si aucun événement actif trouvé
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
        
        if (!$participant) {
            return [
                'success' => false, 
                'message' => '❌ QR Code invalide ou participant introuvable'
            ];
        }
        
        // Vérifier le statut du participant
        if ($participant->status === 'cancelled') {
            return [
                'success' => false, 
                'message' => '❌ Participant annulé',
                'participant' => $participant
            ];
        }
        
        // Calculer le quota actuellement utilisé
        $used_quota = $this->database->get_var(
            "SELECT COALESCE(SUM(guests_count), 0) FROM {$this->database->get_table_name('scans')} 
             WHERE participant_id = %d",
            [$participant->id]
        );
        
        $remaining_quota = max(0, $participant->guest_quota - $used_quota);
        
        // Ajouter les informations de quota au participant
        $participant->used_quota = $used_quota;
        $participant->remaining_quota = $remaining_quota;
        
        // Si c'est juste pour obtenir les infos (scan initial)
        if ($action === 'info') {
            $message = "✅ Participant trouvé !\n";
            $message .= "👤 {$participant->email}\n";
            $message .= "🎫 Événement: {$participant->event_name}\n";
            $message .= "📊 Quota: {$used_quota}/{$participant->guest_quota}";
            
            if ($remaining_quota > 0) {
                $message .= "\n🟢 {$remaining_quota} place(s) disponible(s)";
            } else {
                $message .= "\n🔴 Quota épuisé";
            }
            
            return [
                'success' => true,
                'action' => 'show_buttons',
                'message' => $message,
                'participant' => $participant,
                'quota_info' => [
                    'total_quota' => $participant->guest_quota,
                    'used_quota' => $used_quota,
                    'remaining_quota' => $remaining_quota,
                    'can_deduct' => $remaining_quota > 0
                ]
            ];
        }
        
        return ['success' => false, 'message' => 'Action non reconnue'];
    }
    
    /**
     * Décompter un nombre spécifique d'invités du quota
     */
    public function deduct_guests($qr_code, $guests_count) {
        if (!$this->database) {
            return ['success' => false, 'message' => 'Base de données non disponible'];
        }
        
        if (empty($qr_code)) {
            return ['success' => false, 'message' => 'QR Code requis'];
        }
        
        // Valider le nombre d'invités
        $guests_count = max(1, intval($guests_count));
        
        // Chercher le participant - Priorité aux événements actifs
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
        
        // Fallback si aucun événement actif trouvé
        if (!$participant) {
            $participant = $this->database->get_row(
                "SELECT p.*, e.name as event_name, e.date_start, e.date_end, e.status as event_status
                 FROM {$this->database->get_table_name('participants')} p
                 JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
                 WHERE p.qr_code = %s
                 ORDER BY e.date_start DESC
                 LIMIT 1",
                [$qr_code]
            );
        }
        
        if (!$participant) {
            return ['success' => false, 'message' => '❌ Participant introuvable'];
        }
        
        // Calculer le quota actuel
        $used_quota = $this->database->get_var(
            "SELECT COALESCE(SUM(guests_count), 0) FROM {$this->database->get_table_name('scans')} 
             WHERE participant_id = %d",
            [$participant->id]
        );
        
        $remaining_quota = max(0, $participant->guest_quota - $used_quota);
        
        // Vérifier si le décompte est possible
        if ($remaining_quota <= 0) {
            return [
                'success' => false,
                'message' => '⚠️ Quota déjà épuisé !',
                'participant' => $participant
            ];
        }
        
        if ($guests_count > $remaining_quota) {
            return [
                'success' => false,
                'message' => "⚠️ Quota insuffisant ! Demandé: {$guests_count}, Disponible: {$remaining_quota}",
                'participant' => $participant
            ];
        }
        
        // Enregistrer le décompte
        $scan_result = $this->record_scan($participant->id, $guests_count);
        
        if ($scan_result) {
            // Recalculer les quotas après le décompte
            $new_used_quota = $used_quota + $guests_count;
            $new_remaining_quota = max(0, $participant->guest_quota - $new_used_quota);
            
            // Mettre à jour le participant (première fois scanné)
            if ($participant->status === 'registered') {
                $this->database->update(
                    'participants',
                    [
                        'status' => 'checked_in',
                        'checked_in_at' => current_time('mysql')
                    ],
                    ['id' => $participant->id]
                );
            }
            
            // Message de succès adapté
            $success_message = "✅ Décompte effectué ! {$guests_count} place(s) décomptée(s)";
            $success_message .= "\n👤 {$participant->email}";
            $success_message .= "\n📊 Nouveau quota: {$new_used_quota}/{$participant->guest_quota}";
            if ($new_remaining_quota > 0) {
                $success_message .= "\n🟢 Restant: {$new_remaining_quota} place(s)";
            } else {
                $success_message .= "\n🔴 QUOTA ÉPUISÉ";
            }
            
            // Ajouter les infos mises à jour au participant
            $participant->used_quota = $new_used_quota;
            $participant->remaining_quota = $new_remaining_quota;
            
            return [
                'success' => true,
                'action' => 'deduct_complete',
                'message' => $success_message,
                'participant' => $participant,
                'scan_details' => [
                    'guests_deducted' => $guests_count,
                    'total_quota' => $participant->guest_quota,
                    'used_quota' => $new_used_quota,
                    'remaining_quota' => $new_remaining_quota,
                    'scan_time' => current_time('mysql'),
                    'event_name' => $participant->event_name,
                    'quota_exhausted' => ($new_remaining_quota <= 0)
                ]
            ];
        } else {
            return ['success' => false, 'message' => '❌ Erreur lors de l\'enregistrement du décompte'];
        }
    }
    
    /**
     * Enregistrer un scan avec gestion des invités
     */
    private function record_scan($participant_id, $guests_count = 1) {
        if (!$this->database) {
            return false;
        }
        
        return $this->database->insert('scans', [
            'participant_id' => $participant_id,
            'guests_count' => max(1, intval($guests_count)),
            'scanned_at' => current_time('mysql'),
            'scanned_by' => get_current_user_id(),
            'scan_type' => 'guest_entry' // Type de scan pour différencier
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

<?php
/**
 * Classe de gestion des emails
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_Email
 */
class QR_Kermesse_Email {
    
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
     * Envoyer un email avec QR code
     */
    public function send_qr_code_email($participant_id) {
        if (!$this->database) {
            return false;
        }
        
        // Récupérer les données du participant
        $participant = $this->database->get_row(
            "SELECT p.*, e.name as event_name, e.date_start, e.location 
             FROM {$this->database->get_table_name('participants')} p
             JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
             WHERE p.id = %d",
            [$participant_id]
        );
        
        if (!$participant) {
            return false;
        }
        
        // Générer le contenu de l'email
        $subject = "Votre QR Code pour " . $participant->event_name;
        
        $message = "
        <h2>Bonjour {$participant->name},</h2>
        
        <p>Voici votre QR Code pour l'événement : <strong>{$participant->event_name}</strong></p>
        
        <p><strong>Détails de l'événement :</strong></p>
        <ul>
            <li>Date : " . date('d/m/Y', strtotime($participant->date_start)) . "</li>
            <li>Lieu : {$participant->location}</li>
            <li>Quota d'invités : {$participant->guest_quota}</li>
        </ul>
        
        <div style='background: #f5f5f5; padding: 20px; text-align: center; margin: 20px 0;'>
            <h3>Votre QR Code</h3>
            <div style='font-family: monospace; font-size: 18px; background: white; padding: 10px; display: inline-block;'>
                {$participant->qr_code}
            </div>
            <p><small>Présentez ce code à l'entrée</small></p>
        </div>
        
        <p>Vous pouvez modifier votre quota d'invités en suivant ce lien :</p>
        <p><a href='" . home_url("/qr-modify?token=" . $this->generate_modification_token($participant_id)) . "'>Modifier mes informations</a></p>
        
        <p>À bientôt !</p>
        ";
        
        // Headers pour HTML
        $headers = [
            'Content-Type: text/html; charset=UTF-8'
        ];
        
        // Envoyer l'email
        $sent = wp_mail($participant->email, $subject, $message, $headers);
        
        // Enregistrer le log
        $this->log_email($participant_id, $sent ? 'sent' : 'failed');
        
        return $sent;
    }
    
    /**
     * Générer un token de modification sécurisé
     */
    private function generate_modification_token($participant_id) {
        $token = wp_generate_password(32, false);
        
        if ($this->database) {
            // Sauvegarder le token avec expiration
            $this->database->update(
                'participants',
                [
                    'modification_token' => $token,
                    'token_expires_at' => date('Y-m-d H:i:s', strtotime('+7 days'))
                ],
                ['id' => $participant_id]
            );
        }
        
        return $token;
    }
    
    /**
     * Logger les envois d'emails
     */
    private function log_email($participant_id, $status) {
        if (!$this->database) {
            return;
        }
        
        $this->database->insert('email_logs', [
            'participant_id' => $participant_id,
            'status' => $status,
            'sent_at' => current_time('mysql')
        ]);
    }
    
    /**
     * Envoyer des emails en masse
     */
    public function send_bulk_emails($participant_ids) {
        $results = [
            'sent' => 0,
            'failed' => 0
        ];
        
        foreach ($participant_ids as $participant_id) {
            if ($this->send_qr_code_email($participant_id)) {
                $results['sent']++;
            } else {
                $results['failed']++;
            }
        }
        
        return $results;
    }
}
?>

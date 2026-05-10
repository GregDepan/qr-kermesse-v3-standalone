<?php
/**
 * Template pour le scanner QR
 */

if (!defined('ABSPATH')) {
    exit;
}

// Charger les helpers
require_once QR_KERMESSE_PATH . 'templates/admin-helpers.php';

// Les données peuvent être préparées par la classe Admin
$events = [];
$selected_event = null;
$recent_scans = [];

// Récupérer les événements actifs
if (isset($this) && $this->database) {
    $events = $this->database->get_results(
        "SELECT * FROM {$this->database->get_table_name('events')} 
         WHERE status = 'active' ORDER BY date_start ASC"
    );
    
    // Si un événement est sélectionné
    $event_id = $_GET['event_id'] ?? '';
    if ($event_id) {
        $selected_event = $this->database->get_row(
            "SELECT * FROM {$this->database->get_table_name('events')} WHERE id = %d",
            [$event_id]
        );
        
        // Récupérer les scans récents pour cet événement
        if (class_exists('QR_Kermesse_Scanner')) {
            $scanner = QR_Kermesse_Scanner::get_instance();
            $recent_scans = $this->database->get_results(
                "SELECT s.*, p.name, p.email, p.guest_quota, p.status as participant_status
                 FROM {$this->database->get_table_name('scans')} s
                 JOIN {$this->database->get_table_name('participants')} p ON s.participant_id = p.id
                 WHERE p.event_id = %d
                 ORDER BY s.scanned_at DESC
                 LIMIT 20",
                [$event_id]
            );
        }
    }
}

qr_kermesse_admin_header('Scanner QR', 'dashicons-visibility', [
    ['url' => admin_url('admin.php?page=qr-kermesse-events'), 'text' => '← Retour aux événements']
]);
?>

<?php
if (!defined('ABSPATH')) exit;

echo '<div style="display:flex;justify-content:center;align-items:center;height:80vh;font-size:3em;font-family:sans-serif;">';
echo 'Heure du serveur : ' . date('H:i:s');
echo '</div>';
?>

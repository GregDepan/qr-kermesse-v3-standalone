<?php
/**
 * Classe partie publique
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_Public
 */
class QR_Kermesse_Public {
    
    private static $instance = null;
    private $database;
    
    private function __construct() {
        if (class_exists('QR_Kermesse_Database')) {
            $this->database = QR_Kermesse_Database::get_instance();
        }
        
        $this->init();
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Initialisation
     */
    public function init() {
        add_action('init', [$this, 'handle_public_requests']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_public_scripts']);
    }
    
    /**
     * Gérer les requêtes publiques
     */
    public function handle_public_requests() {
        // Gestion des URLs de modification
        if (isset($_GET['qr_modify']) || isset($_GET['token'])) {
            $this->handle_modification_request();
        }
        
        // Traitement des formulaires de modification
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['qr_modify_quota'])) {
            $this->handle_quota_modification();
        }
    }
    
    /**
     * Gérer les demandes de modification
     */
    private function handle_modification_request() {
        $token = sanitize_text_field($_GET['token'] ?? '');
        
        if (empty($token)) {
            wp_die('Token manquant');
        }
        
        // Chercher le participant avec ce token
        $participant = $this->get_participant_by_token($token);
        
        if (!$participant) {
            wp_die('Token invalide ou expiré');
        }
        
        // Afficher le formulaire de modification
        $this->display_modification_form($participant);
        exit;
    }
    
    /**
     * Obtenir un participant par token
     */
    private function get_participant_by_token($token) {
        if (!$this->database) {
            return null;
        }
        
        return $this->database->get_row(
            "SELECT p.*, e.name as event_name, e.allow_guests, e.require_approval
             FROM {$this->database->get_table_name('participants')} p
             JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
             WHERE p.modification_token = %s 
             AND p.token_expires_at > NOW()",
            [$token]
        );
    }
    
    /**
     * Afficher le formulaire de modification
     */
    private function display_modification_form($participant) {
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Modifier mes informations - <?php echo esc_html($participant->event_name); ?></title>
            <style>
                body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background: #f5f5f5; }
                .container { max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
                .header { text-align: center; margin-bottom: 30px; padding-bottom: 20px; border-bottom: 1px solid #eee; }
                .form-group { margin-bottom: 20px; }
                label { display: block; margin-bottom: 5px; font-weight: bold; }
                input, textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }
                .btn { background: #007cba; color: white; padding: 12px 24px; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; }
                .btn:hover { background: #005a87; }
                .qr-display { text-align: center; background: #f9f9f9; padding: 20px; margin: 20px 0; border-radius: 4px; }
                .qr-code { font-family: monospace; font-size: 18px; background: white; padding: 10px; display: inline-block; border: 1px solid #ddd; }
                .info-box { background: #e7f3ff; border-left: 4px solid #007cba; padding: 15px; margin: 20px 0; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>Modifier mes informations</h1>
                    <h2><?php echo esc_html($participant->event_name); ?></h2>
                </div>
                
                <?php if (isset($_GET['success'])): ?>
                    <div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
                        Votre demande a été enregistrée avec succès !
                    </div>
                <?php endif; ?>
                
                <div class="info-box">
                    <strong>Participant :</strong> <?php echo esc_html($participant->name); ?><br>
                    <strong>Email :</strong> <?php echo esc_html($participant->email); ?><br>
                    <strong>Quota actuel :</strong> <?php echo $participant->guest_quota; ?> invité(s)
                </div>
                
                <div class="qr-display">
                    <h3>Votre QR Code</h3>
                    <div class="qr-code"><?php echo esc_html($participant->qr_code); ?></div>
                    <p><small>Présentez ce code à l'entrée</small></p>
                </div>
                
                <?php if ($participant->allow_guests): ?>
                    <form method="post">
                        <div class="form-group">
                            <label for="new_quota">Nouveau quota d'invités :</label>
                            <input type="number" id="new_quota" name="new_quota" value="<?php echo $participant->guest_quota; ?>" min="0" max="10" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="reason">Raison de la modification :</label>
                            <textarea id="reason" name="reason" rows="3" placeholder="Expliquez pourquoi vous souhaitez modifier votre quota..."></textarea>
                        </div>
                        
                        <input type="hidden" name="qr_modify_quota" value="1">
                        <input type="hidden" name="participant_id" value="<?php echo $participant->id; ?>">
                        <input type="hidden" name="token" value="<?php echo esc_attr($_GET['token']); ?>">
                        <?php wp_nonce_field('qr_modify_quota', 'nonce'); ?>
                        
                        <button type="submit" class="btn">
                            <?php echo $participant->require_approval ? 'Demander la modification' : 'Modifier'; ?>
                        </button>
                    </form>
                    
                    <?php if ($participant->require_approval): ?>
                        <p><small><em>Note : Votre demande sera soumise à validation par les organisateurs.</em></small></p>
                    <?php endif; ?>
                <?php else: ?>
                    <p><em>Les invités ne sont pas autorisés pour cet événement.</em></p>
                <?php endif; ?>
            </div>
        </body>
        </html>
        <?php
    }
    
    /**
     * Traiter la modification de quota
     */
    private function handle_quota_modification() {
        // Vérification de sécurité
        if (!wp_verify_nonce($_POST['nonce'], 'qr_modify_quota')) {
            wp_die('Erreur de sécurité');
        }
        
        $participant_id = intval($_POST['participant_id']);
        $token = sanitize_text_field($_POST['token']);
        $new_quota = intval($_POST['new_quota']);
        $reason = sanitize_textarea_field($_POST['reason']);
        
        // Vérifier le participant
        $participant = $this->get_participant_by_token($token);
        if (!$participant || $participant->id !== $participant_id) {
            wp_die('Données invalides');
        }
        
        if ($participant->require_approval) {
            // Créer une demande de modification
            $this->create_quota_request($participant_id, $new_quota, $reason);
        } else {
            // Modifier directement
            $this->update_participant_quota($participant_id, $new_quota);
        }
        
        // Rediriger avec succès
        wp_redirect(add_query_arg(['token' => $token, 'success' => 1], home_url('/qr-modify')));
        exit;
    }
    
    /**
     * Créer une demande de modification de quota
     */
    private function create_quota_request($participant_id, $new_quota, $reason) {
        if (!$this->database) {
            return false;
        }
        
        return $this->database->insert('participant_requests', [
            'participant_id' => $participant_id,
            'new_quota' => $new_quota,
            'reason' => $reason,
            'status' => 'pending',
            'created_at' => current_time('mysql')
        ]);
    }
    
    /**
     * Mettre à jour le quota d'un participant
     */
    private function update_participant_quota($participant_id, $new_quota) {
        if (!$this->database) {
            return false;
        }
        
        return $this->database->update(
            'participants',
            ['guest_quota' => $new_quota, 'updated_at' => current_time('mysql')],
            ['id' => $participant_id]
        );
    }
    
    /**
     * Charger les scripts publics
     */
    public function enqueue_public_scripts() {
        // Scripts pour les pages de modification si nécessaire
        if (isset($_GET['token'])) {
            wp_enqueue_style('qr-kermesse-public', QR_KERMESSE_URL . 'assets/css/public.css', [], QR_KERMESSE_VERSION);
        }
    }
}
?>

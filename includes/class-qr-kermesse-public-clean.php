<?php
/**
 * Classe partie publique (sans scanner)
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
        
        // Traitement immédiat des requêtes POST pour éviter les problèmes de timing
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['qr_modify_quota'])) {
            error_log('QR Kermesse: Traitement POST immédiat détecté');
            add_action('init', [$this, 'handle_quota_modification'], 5);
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
        add_action('init', [$this, 'handle_public_requests'], 20); // Priorité plus élevée
        add_action('wp_enqueue_scripts', [$this, 'enqueue_public_scripts']);
        
        // Actions AJAX pour le public (non scanner)
        add_action('wp_ajax_qr_kermesse_process_scan', [$this, 'ajax_process_scan']);
        add_action('wp_ajax_nopriv_qr_kermesse_process_scan', [$this, 'ajax_process_scan']);
        add_action('wp_ajax_qr_kermesse_deduct_guests', [$this, 'ajax_deduct_guests']);
        add_action('wp_ajax_nopriv_qr_kermesse_deduct_guests', [$this, 'ajax_deduct_guests']);
    }
    
    /**
     * Gérer les requêtes publiques
     */
    public function handle_public_requests() {
        // Debug : Log de toutes les requêtes publiques
        if (isset($_GET['token'])) {
            error_log('QR Kermesse: Requête publique détectée - GET: ' . print_r($_GET, true));
        }
        
        // Gestion des URLs de modification
        if (isset($_GET['qr_modify']) || isset($_GET['token'])) {
            $this->handle_modification_request();
        }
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
    
    /**
     * Générer une image QR code
     */
    private function generate_qr_code_image($qr_text) {
        // Configuration de l'API QR
        $qr_api_url = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&format=png&data=' . urlencode($qr_text);
        
        // Créer le répertoire QR s'il n'existe pas
        $upload_dir = wp_upload_dir();
        $qr_dir = $upload_dir['basedir'] . '/qr-codes';
        
        if (!file_exists($qr_dir)) {
            wp_mkdir_p($qr_dir);
        }
        
        // Nom de fichier basé sur un hash du QR text pour éviter les doublons
        $filename = 'qr_' . md5($qr_text) . '.png';
        $file_path = $qr_dir . '/' . $filename;
        $file_url = $upload_dir['baseurl'] . '/qr-codes/' . $filename;
        
        // Vérifier si le fichier existe déjà
        if (file_exists($file_path)) {
            return [
                'type' => 'url',
                'url' => $file_url,
                'alt' => 'QR Code: ' . $qr_text
            ];
        }
        
        // Télécharger et sauvegarder l'image
        $response = wp_remote_get($qr_api_url, [
            'timeout' => 30,
            'user-agent' => 'QR Kermesse WordPress Plugin'
        ]);
        
        if (is_wp_error($response)) {
            // Fallback : retourner l'URL externe
            return [
                'type' => 'external_url',
                'url' => $qr_api_url,
                'alt' => 'QR Code: ' . $qr_text
            ];
        }
        
        $image_data = wp_remote_retrieve_body($response);
        
        if (empty($image_data)) {
            // Fallback : retourner l'URL externe
            return [
                'type' => 'external_url', 
                'url' => $qr_api_url,
                'alt' => 'QR Code: ' . $qr_text
            ];
        }
        
        // Sauvegarder le fichier
        $saved = file_put_contents($file_path, $image_data);
        
        if ($saved === false) {
            // Fallback : utiliser l'URL externe
            return [
                'type' => 'external_url', 
                'url' => $qr_api_url,
                'alt' => 'QR Code: ' . $qr_text
            ];
        }
        
        // Retourner l'URL locale
        return [
            'type' => 'url',
            'url' => $file_url,
            'alt' => 'QR Code: ' . $qr_text
        ];
    }
    
    /**
     * Traiter les scans AJAX
     */
    public function ajax_process_scan() {
        // Vérification de sécurité
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'qr_kermesse_scan')) {
            wp_send_json_error('Nonce invalide');
            return;
        }
        
        // Vérifier les permissions
        if (!is_user_logged_in() || (!current_user_can('manage_options') && !current_user_can('qr_kermesse_scan') && !in_array('qr_scanner', wp_get_current_user()->roles))) {
            wp_send_json_error('Permissions insuffisantes');
            return;
        }
        
        $qr_code = sanitize_text_field($_POST['qr_code'] ?? '');
        
        if (empty($qr_code)) {
            wp_send_json_error('Code QR manquant');
            return;
        }
        
        try {
            $database = QR_Kermesse_Database::get_instance();
            
            // Rechercher le participant
            $participant = $database->get_row(
                "SELECT * FROM {$database->get_table_name('participants')} WHERE qr_code = %s",
                [$qr_code]
            );
            
            if (!$participant) {
                wp_send_json_error('Participant non trouvé');
                return;
            }
            
            // Calculer le quota utilisé
            $scans = $database->get_results(
                "SELECT * FROM {$database->get_table_name('scans')} WHERE participant_id = %d",
                [$participant->id]
            );
            
            $used_quota = array_sum(array_column($scans, 'guests_count'));
            $remaining_quota = max(0, $participant->guest_quota - $used_quota);
            
            // Enrichir les données participant
            $participant->used_quota = $used_quota;
            $participant->remaining_quota = $remaining_quota;
            
            wp_send_json_success([
                'participant' => $participant,
                'message' => 'Participant trouvé'
            ]);
            
        } catch (Exception $e) {
            error_log('QR Kermesse AJAX process_scan error: ' . $e->getMessage());
            wp_send_json_error('Erreur lors du scan: ' . $e->getMessage());
        }
    }
    
    /**
     * Décompter les invités via AJAX
     */
    public function ajax_deduct_guests() {
        // Vérification de sécurité
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'qr_kermesse_scan')) {
            wp_send_json_error('Nonce invalide');
            return;
        }
        
        // Vérifier les permissions
        if (!is_user_logged_in() || (!current_user_can('manage_options') && !current_user_can('qr_kermesse_scan') && !in_array('qr_scanner', wp_get_current_user()->roles))) {
            wp_send_json_error('Permissions insuffisantes');
            return;
        }
        
        $qr_code = sanitize_text_field($_POST['qr_code'] ?? '');
        $guests_count = intval($_POST['guests_count'] ?? 1);
        
        if (empty($qr_code)) {
            wp_send_json_error('Code QR manquant');
            return;
        }
        
        if ($guests_count <= 0) {
            wp_send_json_error('Nombre d\'invités invalide');
            return;
        }
        
        try {
            $database = QR_Kermesse_Database::get_instance();
            
            // Rechercher le participant
            $participant = $database->get_row(
                "SELECT * FROM {$database->get_table_name('participants')} WHERE qr_code = %s",
                [$qr_code]
            );
            
            if (!$participant) {
                wp_send_json_error('Participant non trouvé');
                return;
            }
            
            // Calculer le quota utilisé
            $scans = $database->get_results(
                "SELECT * FROM {$database->get_table_name('scans')} WHERE participant_id = %d",
                [$participant->id]
            );
            
            $used_quota = array_sum(array_column($scans, 'guests_count'));
            $remaining_quota = max(0, $participant->guest_quota - $used_quota);
            
            if ($guests_count > $remaining_quota) {
                wp_send_json_error("Quota insuffisant. Reste: {$remaining_quota}");
                return;
            }
            
            // Enregistrer le scan
            $current_user = wp_get_current_user();
            $scan_data = [
                'participant_id' => $participant->id,
                'scanned_by' => $current_user->ID,
                'scanned_at' => current_time('mysql'),
                'scan_type' => 'entry',
                'guests_count' => $guests_count
            ];
            
            $scan_id = $database->insert('scans', $scan_data);
            
            if (!$scan_id) {
                wp_send_json_error('Erreur lors de l\'enregistrement du scan');
                return;
            }
            
            // Calculer le nouveau quota restant
            $new_remaining = $remaining_quota - $guests_count;
            
            wp_send_json_success([
                'message' => "Entrée confirmée ! {$guests_count} invité(s) décompté(s). Reste: {$new_remaining}",
                'scan_id' => $scan_id,
                'remaining_quota' => $new_remaining
            ]);
            
        } catch (Exception $e) {
            error_log('QR Kermesse AJAX deduct_guests error: ' . $e->getMessage());
            wp_send_json_error('Erreur lors du décompte: ' . $e->getMessage());
        }
    }

    /**
     * Traiter les demandes de modification
     */
    private function handle_modification_request() {
        // Code existant pour la modification des participants...
        // Cette partie n'est pas liée au scanner et reste inchangée
        
        // Debug : Log de toutes les données POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            error_log('QR Kermesse: Données POST reçues - ' . print_r($_POST, true));
        }
        
        // Vérifier si nous avons un token
        $token = sanitize_text_field($_GET['token'] ?? '');
        
        if (empty($token)) {
            wp_die('Token manquant', 'Erreur', ['response' => 400]);
            return;
        }
        
        // Valider le token et récupérer les données
        if (!$this->database) {
            wp_die('Base de données non disponible', 'Erreur', ['response' => 500]);
            return;
        }
        
        // Récupérer le participant associé au token
        $participant = $this->database->get_row(
            "SELECT * FROM {$this->database->get_table_name('participants')} WHERE modification_token = %s",
            [$token]
        );
        
        if (!$participant) {
            wp_die('Token invalide ou expiré', 'Erreur', ['response' => 404]);
            return;
        }
        
        // Vérifier l'expiration du token (24h)
        $token_created = strtotime($participant->modification_token_created);
        if (time() - $token_created > 24 * 3600) {
            wp_die('Token expiré', 'Erreur', ['response' => 410]);
            return;
        }
        
        // Traitement du formulaire de modification
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['qr_modify_quota'])) {
            $this->handle_quota_modification();
            return;
        }
        
        // Afficher le formulaire
        $this->display_modification_form($participant);
        exit;
    }
    
    /**
     * Traiter la modification de quota
     */
    public function handle_quota_modification() {
        error_log('QR Kermesse: handle_quota_modification called');
        
        // Vérification de sécurité
        if (!wp_verify_nonce($_POST['qr_modify_nonce'] ?? '', 'qr_modify_quota')) {
            error_log('QR Kermesse: Nonce invalide');
            wp_die('Sécurité : Nonce invalide', 'Erreur', ['response' => 403]);
            return;
        }
        
        $token = sanitize_text_field($_POST['token'] ?? '');
        $new_quota = intval($_POST['guest_quota'] ?? 0);
        
        error_log("QR Kermesse: Token=$token, New quota=$new_quota");
        
        if (empty($token)) {
            error_log('QR Kermesse: Token manquant');
            wp_die('Token manquant', 'Erreur', ['response' => 400]);
            return;
        }
        
        if ($new_quota <= 0) {
            error_log('QR Kermesse: Quota invalide');
            wp_die('Quota invalide', 'Erreur', ['response' => 400]);
            return;
        }
        
        if (!$this->database) {
            error_log('QR Kermesse: Base de données non disponible');
            wp_die('Base de données non disponible', 'Erreur', ['response' => 500]);
            return;
        }
        
        // Récupérer le participant
        $participant = $this->database->get_row(
            "SELECT * FROM {$this->database->get_table_name('participants')} WHERE modification_token = %s",
            [$token]
        );
        
        if (!$participant) {
            error_log('QR Kermesse: Participant non trouvé');
            wp_die('Participant non trouvé', 'Erreur', ['response' => 404]);
            return;
        }
        
        error_log("QR Kermesse: Participant trouvé - ID: {$participant->id}, Email: {$participant->email}");
        
        // Mettre à jour le quota
        $updated = $this->database->update(
            'participants',
            ['guest_quota' => $new_quota],
            ['id' => $participant->id]
        );
        
        if ($updated === false) {
            error_log('QR Kermesse: Erreur lors de la mise à jour');
            wp_die('Erreur lors de la mise à jour', 'Erreur', ['response' => 500]);
            return;
        }
        
        error_log("QR Kermesse: Quota mis à jour avec succès pour le participant {$participant->id}");
        
        // Redirection avec message de succès
        $redirect_url = add_query_arg([
            'token' => $token,
            'success' => 'quota_updated'
        ], get_site_url() . '/qr-modify/');
        
        error_log("QR Kermesse: Redirection vers: $redirect_url");
        
        wp_redirect($redirect_url);
        exit;
    }
    
    /**
     * Afficher le formulaire de modification
     */
    private function display_modification_form($participant) {
        $success_message = '';
        if (isset($_GET['success']) && $_GET['success'] === 'quota_updated') {
            $success_message = 'Votre quota d\'invités a été mis à jour avec succès !';
        }
        
        // Générer le QR code
        $qr_code_data = $this->generate_qr_code_image($participant->qr_code);
        
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Modification - <?php echo esc_html($participant->name); ?></title>
            <?php wp_head(); ?>
            <style>
                body {
                    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
                    line-height: 1.6;
                    margin: 0;
                    padding: 20px;
                    background: #f5f5f5;
                }
                .container {
                    max-width: 600px;
                    margin: 0 auto;
                    background: white;
                    padding: 30px;
                    border-radius: 10px;
                    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                }
                .header {
                    text-align: center;
                    margin-bottom: 30px;
                    padding-bottom: 20px;
                    border-bottom: 2px solid #eee;
                }
                .participant-info {
                    background: #f8f9fa;
                    padding: 20px;
                    border-radius: 8px;
                    margin-bottom: 30px;
                }
                .form-group {
                    margin-bottom: 20px;
                }
                .form-group label {
                    display: block;
                    margin-bottom: 5px;
                    font-weight: bold;
                }
                .form-group input {
                    width: 100%;
                    padding: 10px;
                    border: 1px solid #ddd;
                    border-radius: 5px;
                    font-size: 16px;
                }
                .submit-btn {
                    background: #007cba;
                    color: white;
                    padding: 12px 30px;
                    border: none;
                    border-radius: 5px;
                    font-size: 16px;
                    cursor: pointer;
                    width: 100%;
                }
                .submit-btn:hover {
                    background: #005a87;
                }
                .success-message {
                    background: #d4edda;
                    color: #155724;
                    padding: 15px;
                    border-radius: 5px;
                    margin-bottom: 20px;
                    border: 1px solid #c3e6cb;
                }
                .qr-code {
                    text-align: center;
                    margin: 20px 0;
                }
                .qr-code img {
                    max-width: 200px;
                    border: 2px solid #ddd;
                    border-radius: 8px;
                }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>🎫 Modification de votre inscription</h1>
                    <p>Ajustez votre quota d'invités selon vos besoins</p>
                </div>
                
                <?php if ($success_message): ?>
                <div class="success-message">
                    ✅ <?php echo esc_html($success_message); ?>
                </div>
                <?php endif; ?>
                
                <div class="participant-info">
                    <h3>📋 Vos informations</h3>
                    <p><strong>Nom :</strong> <?php echo esc_html($participant->name); ?></p>
                    <p><strong>Email :</strong> <?php echo esc_html($participant->email); ?></p>
                    <p><strong>Quota actuel :</strong> <?php echo intval($participant->guest_quota); ?> invité(s)</p>
                    <p><strong>Événement :</strong> <?php echo esc_html($participant->event_name ?? 'Non spécifié'); ?></p>
                </div>
                
                <form method="post">
                    <?php wp_nonce_field('qr_modify_quota', 'qr_modify_nonce'); ?>
                    <input type="hidden" name="token" value="<?php echo esc_attr($_GET['token']); ?>" />
                    
                    <div class="form-group">
                        <label for="guest_quota">👥 Nouveau quota d'invités :</label>
                        <input type="number" 
                               id="guest_quota" 
                               name="guest_quota" 
                               value="<?php echo intval($participant->guest_quota); ?>" 
                               min="1" 
                               max="50" 
                               required />
                    </div>
                    
                    <button type="submit" name="qr_modify_quota" class="submit-btn">
                        💾 Mettre à jour le quota
                    </button>
                </form>
                
                <div class="qr-code">
                    <h4>📱 Votre QR Code</h4>
                    <?php if ($qr_code_data['type'] === 'url'): ?>
                        <img src="<?php echo esc_url($qr_code_data['url']); ?>" 
                             alt="<?php echo esc_attr($qr_code_data['alt']); ?>" />
                    <?php else: ?>
                        <p>QR Code temporairement indisponible</p>
                    <?php endif; ?>
                    <p><small>Présentez ce QR code à l'entrée de l'événement</small></p>
                </div>
            </div>
            
            <?php wp_footer(); ?>
        </body>
        </html>
        <?php
    }
}
?>

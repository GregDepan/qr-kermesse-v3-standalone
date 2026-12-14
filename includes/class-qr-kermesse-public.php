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
        
        // Actions AJAX pour le scanner
        add_action('wp_ajax_qr_kermesse_process_scan', [$this, 'ajax_process_scan']);
        add_action('wp_ajax_nopriv_qr_kermesse_process_scan', [$this, 'ajax_process_scan']);
        add_action('wp_ajax_qr_kermesse_deduct_guests', [$this, 'ajax_deduct_guests']);
        add_action('wp_ajax_nopriv_qr_kermesse_deduct_guests', [$this, 'ajax_deduct_guests']);
        add_action('wp_ajax_qr_kermesse_search_participants', [ $this, 'ajax_search_participants' ]);
        add_action('wp_ajax_nopriv_qr_kermesse_search_participants', [ $this, 'ajax_search_participants' ]);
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
        
        // Gestion de la page scanner
        if ($this->is_scanner_page()) {
            $this->handle_scanner_page();
        }
        
        // Gestion de l'auto-inscription par code d'invitation
        if (isset($_GET['inscription_kermesse'])) {
            $this->handle_self_registration();
        }
    }
    
    /**
     * Vérifier si on est sur la page scanner
     */
    private function is_scanner_page() {
        $request_uri = $_SERVER['REQUEST_URI'] ?? '';
        return (strpos($request_uri, '/scanner') !== false) || isset($_GET['page']) && $_GET['page'] === 'scanner';
    }
    
    /**
     * Gérer la page scanner
     */
    private function handle_scanner_page() {
        // Si l'utilisateur n'est pas connecté, afficher la page de connexion
        if (!is_user_logged_in()) {
            $this->display_scanner_login_page();
            exit;
        }
        
        // Vérifier les permissions pour les utilisateurs connectés (administrateur ou QR_Scanner)
        if (!current_user_can('manage_options') && !current_user_can('qr_kermesse_scan') && !in_array('qr_scanner', wp_get_current_user()->roles)) {
            $this->display_scanner_access_denied();
            exit;
        }
        
        // Inclure le template scanner
        $this->display_scanner_page();
        exit;
    }
    
    /**
     * Afficher la page scanner
     */
    private function display_scanner_page() {
        $current_user = wp_get_current_user();
        
        // Récupérer les statistiques de scan récentes
        $recent_scans = [];
        if ($this->database) {
            $recent_scans = $this->database->get_results(
                "SELECT p.email, p.guest_quota, s.scanned_at, s.scan_type as action_type, s.guests_count
                FROM " . $this->database->get_table_name('scans') . " s
                JOIN " . $this->database->get_table_name('participants') . " p ON s.participant_id = p.id
                WHERE s.scanned_at > (NOW() - INTERVAL 1 HOUR)
                ORDER BY s.scanned_at DESC
                LIMIT 20"
            );
        }
        
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex, nofollow">
            <meta name="format-detection" content="telephone=no, email=no, address=no">
            <title>Scanner QR - Contrôle d'accès</title>
            
            <!-- Bibliothèque QR Scanner -->
            <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
            
            <?php wp_head(); ?>
            
            <style>
                * {
                    margin: 0;
                    padding: 0;
                    box-sizing: border-box;
                }
                
                body {
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                    line-height: 1.6;
                    color: #333;
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    min-height: 100vh;
                    padding: 10px;
                }
                
                .scanner-container {
                    max-width: 700px;
                    margin: 0 auto;
                    background: white;
                    border-radius: 15px;
                    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
                    overflow: hidden;
                }
                
                .scanner-header {
                    background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
                    color: white;
                    padding: 20px;
                    text-align: center;
                    position: relative;
                }
                
                .scanner-header h1 {
                    font-size: 1.8em;
                    margin: 0 0 5px 0;
                    font-weight: 600;
                }
                
                .scanner-header p {
                    margin: 0;
                    opacity: 0.9;
                    font-size: 1em;
                }
                
                .user-info {
                    background: rgba(255,255,255,0.1);
                    padding: 10px 15px;
                    border-radius: 8px;
                    margin-top: 15px;
                    font-size: 0.9em;
                }
                
                .scanner-content {
                    padding: 30px;
                }
                
                .scan-section {
                    text-align: center;
                    margin-bottom: 30px;
                }
                
                .scan-form {
                    background: #f8f9fa;
                    padding: 25px;
                    border-radius: 15px;
                    margin-bottom: 25px;
                }
                
                .scan-input-group {
                    margin-bottom: 20px;
                    position: relative;
                }
                
                .guests-selector {
                    background: #e8f5e8;
                    padding: 20px;
                    border-radius: 12px;
                    margin-bottom: 20px;
                    border: 2px solid #28a745;
                }
                
                .guests-selector h4 {
                    margin: 0 0 15px 0;
                    color: #155724;
                    font-size: 1.1em;
                }
                
                .guests-buttons {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 10px;
                    justify-content: center;
                }
                
                .guest-btn {
                    width: 50px;
                    height: 50px;
                    border: 2px solid #28a745;
                    background: white;
                    color: #28a745;
                    border-radius: 10px;
                    font-size: 18px;
                    font-weight: bold;
                    cursor: pointer;
                    transition: all 0.3s ease;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                
                .guest-btn:hover {
                    background: #28a745;
                    color: white;
                    transform: translateY(-2px);
                }
                
                .guest-btn.active {
                    background: #28a745;
                    color: white;
                    box-shadow: 0 0 0 3px rgba(40,167,69,0.3);
                }
                
                .guest-custom {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    margin-top: 15px;
                }
                
                .guest-custom input {
                    width: 80px;
                    padding: 8px;
                    border: 2px solid #28a745;
                    border-radius: 6px;
                    text-align: center;
                    font-size: 16px;
                }
                
                .participant-info-card {
                    background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
                    padding: 25px;
                    border-radius: 15px;
                    margin: 20px 0;
                    border: 2px solid #007cba;
                }
                
                .participant-info-card h3 {
                    color: #1565c0;
                    margin-bottom: 15px;
                }
                
                .deduct-selector {
                    background: #e8f5e8;
                    padding: 25px;
                    border-radius: 15px;
                    margin: 20px 0;
                    border: 2px solid #28a745;
                }
                
                .deduct-selector h4 {
                    color: #155724;
                    margin-bottom: 20px;
                    text-align: center;
                    font-size: 1.2em;
                }
                
                .deduct-buttons {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 10px;
                    justify-content: center;
                    margin-bottom: 20px;
                }
                
                .deduct-btn {
                    min-width: 60px;
                    height: 60px;
                    border: 3px solid #28a745;
                    background: white;
                    color: #28a745;
                    border-radius: 12px;
                    font-size: 20px;
                    font-weight: bold;
                    cursor: pointer;
                    transition: all 0.3s ease;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    position: relative;
                }
                
                .deduct-btn:hover {
                    background: #28a745;
                    color: white;
                    transform: translateY(-3px);
                    box-shadow: 0 5px 15px rgba(40,167,69,0.3);
                }
                
                .deduct-btn:active {
                    transform: translateY(-1px);
                }
                
                .quota-exhausted {
                    background: #f8d7da;
                    border: 2px solid #dc3545;
                    color: #721c24;
                    padding: 20px;
                    border-radius: 15px;
                    text-align: center;
                    font-size: 1.1em;
                    font-weight: 600;
                }
                
                .scan-input {
                    width: 100%;
                    padding: 15px;
                    font-size: 18px;
                    border: 2px solid #ddd;
                    border-radius: 10px;
                    transition: border-color 0.3s ease;
                }
                
                .scan-input:focus {
                    outline: none;
                    border-color: #28a745;
                    box-shadow: 0 0 0 3px rgba(40,167,69,0.1);
                }
                
                .scan-button {
                    width: 100%;
                    padding: 15px;
                    font-size: 16px;
                    font-weight: 600;
                    border: none;
                    border-radius: 10px;
                    cursor: pointer;
                    transition: all 0.3s ease;
                    text-transform: uppercase;
                    letter-spacing: 1px;
                }
                
                .btn-primary {
                    background: #28a745;
                    color: white;
                }
                
                .btn-primary:hover {
                    background: #1e7e34;
                    transform: translateY(-2px);
                }
                
                .btn-camera {
                    background: #007bff;
                    color: white;
                    margin-top: 15px;
                }
                
                .btn-camera:hover {
                    background: #0056b3;
                    transform: translateY(-2px);
                }
                
                .btn-stop {
                    background: #dc3545;
                    color: white;
                }
                
                .btn-stop:hover {
                    background: #c82333;
                }
                
                .camera-section {
                    background: #f8f9fa;
                    padding: 20px;
                    border-radius: 15px;
                    margin: 20px 0;
                    text-align: center;
                }
                
                #qr-reader {
                    margin: 0 auto;
                    max-width: 100%;
                }
                
                .scan-result {
                    margin-top: 20px;
                    padding: 20px;
                    border-radius: 10px;
                    font-size: 16px;
                    font-weight: 500;
                }
                
                .scan-success {
                    background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
                    border: 2px solid #28a745;
                    color: #155724;
                }
                
                .scan-error {
                    background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
                    border: 2px solid #dc3545;
                    color: #721c24;
                }
                
                .scan-warning {
                    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
                    border: 2px solid #ffc107;
                    color: #856404;
                }
                
                .participant-details {
                    background: #e7f3ff;
                    padding: 20px;
                    border-radius: 15px;
                    margin: 20px 0;
                    border-left: 4px solid #007cba;
                }
                
                .participant-email {
                    font-size: 1.2em;
                    font-weight: 600;
                    color: #007cba;
                    margin-bottom: 15px;
                }
                
                .quota-info {
                    display: flex;
                    justify-content: space-around;
                    margin: 20px 0;
                    flex-wrap: wrap;
                    gap: 15px;
                }
                
                .quota-item {
                    background: white;
                    padding: 15px;
                    border-radius: 10px;
                    text-align: center;
                    flex: 1;
                    min-width: 100px;
                    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
                }
                
                .quota-label {
                    font-size: 0.9em;
                    color: #666;
                    margin-bottom: 5px;
                }
                
                .quota-value {
                    font-size: 1.5em;
                    font-weight: bold;
                    color: #28a745;
                }
                
                .recent-scans {
                    background: #f8f9fa;
                    padding: 20px;
                    border-radius: 15px;
                    margin-top: 30px;
                }
                
                .recent-scans h3 {
                    color: #333;
                    margin-bottom: 15px;
                    font-size: 1.1em;
                }
                
                .scan-item {
                    background: white;
                    padding: 12px;
                    border-radius: 8px;
                    margin-bottom: 8px;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
                }
                
                .scan-email {
                    font-weight: 500;
                    color: #333;
                }
                
                .scan-time {
                    font-size: 0.8em;
                    color: #666;
                }
                
                .instructions {
                    background: #e7f3ff;
                    padding: 20px;
                    border-radius: 15px;
                    margin: 20px 0;
                    border-left: 4px solid #007cba;
                }
                
                /* Cacher les instructions du haut - elles sont maintenant en bas */
                .scanner-content > .instructions:first-of-type {
                    display: none !important;
                }
                
                .instructions h3 {
                    color: #007cba;
                    margin-bottom: 10px;
                }
                
                .instructions ol {
                    margin-left: 20px;
                }
                
                .instructions li {
                    margin: 8px 0;
                }
                
                .status-bar {
                    background: #28a745;
                    color: white;
                    padding: 10px 15px;
                    border-radius: 25px;
                    margin: 15px 0;
                    text-align: center;
                    font-size: 0.9em;
                    font-weight: 500;
                }
                
                .hidden {
                    display: none !important;
                }
                
                @media (max-width: 768px) {
                    .scanner-container {
                        margin: 5px;
                        border-radius: 10px;
                    }
                    
                    .scanner-content {
                        padding: 20px;
                    }
                    
                    .quota-info {
                        flex-direction: column;
                        gap: 10px;
                    }
                    
                    .quota-item {
                        min-width: auto;
                    }
                }
                
                .search-results {
                    background: #fff;
                    border: 1px solid #28a745;
                    border-radius: 8px;
                    margin-top: 5px;
                    box-shadow: 0 2px 8px rgba(40,167,69,0.08);
                    z-index: 10;
                    position: static;
                }
                .search-result-item {
                    padding: 10px 15px;
                    cursor: pointer;
                    border-bottom: 1px solid #f1f1f1;
                    transition: background 0.2s;
                }
                .search-result-item:last-child { border-bottom: none; }
                .search-result-item:hover {
                    background: #e7f3ff;
                }
                .no-result {
                    color: #888;
                    padding: 12px;
                    text-align: center;
                }
                
                .logout-btn {
                    position: absolute;
                    top: 18px;
                    right: 18px;
                    background: rgba(0,0,0,0.08);
                    border: none;
                    color: #fff;
                    opacity: 0.5;
                    font-size: 1.6em;
                    cursor: pointer;
                    border-radius: 50%;
                    width: 38px;
                    height: 38px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    transition: opacity 0.2s, background 0.2s;
                    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
                }
                .logout-btn:hover {
                    opacity: 1;
                    background: rgba(0,0,0,0.18);
                }
                
                /* --- Améliorations Responsive & Pro --- */
                @media (max-width: 480px) {
                    .scanner-container {
                        max-width: 100vw;
                        margin: 0;
                        border-radius: 0;
                        box-shadow: none;
                    }
                    .scanner-header {
                        padding: 12px 5px 10px 5px;
                        font-size: 1em;
                    }
                    .scanner-header h1 {
                        font-size: 1.2em;
                        margin-right: 0;
                    }
                    .user-info {
                        font-size: 0.95em;
                        margin-top: 8px;
                        padding: 7px 8px;
                    }
                    .scanner-content {
                        padding: 10px 3vw;
                    }
                    .scan-form {
                        padding: 10px 2vw;
                        margin-bottom: 15px;
                    }
                    .scan-input {
                        padding: 12px;
                        font-size: 1em;
                    }
                    .scan-button, .btn-stop, .btn-primary, .btn-camera {
                        padding: 13px;
                        font-size: 1em;
                        border-radius: 8px;
                    }
                    .camera-section {
                        padding: 10px 2vw;
                        margin: 10px 0;
                    }
                    .instructions {
                        padding: 10px 2vw;
                        font-size: 0.98em;
                    }
                    .status-bar {
                        font-size: 0.95em;
                        padding: 8px 5px;
                    }
                    .quota-info {
                        flex-direction: column;
                        gap: 7px;
                    }
                    .quota-item {
                        min-width: 0;
                        padding: 10px 5px;
                    }
                    .participant-info-card, .deduct-selector, .participant-details, .recent-scans {
                        padding: 10px 2vw;
                        margin: 10px 0;
                    }
                }
                /* Modernisation couleurs et boutons */
                .scanner-header {
                    background: linear-gradient(135deg, #1e90ff 0%, #00b894 100%);
                }
                .scan-form, .camera-section {
                    background: #f4f6fb;
                }
                .scan-button, .btn-primary {
                    background: #00b894;
                    color: #fff;
                    box-shadow: 0 2px 8px rgba(0,185,148,0.08);
                }
                .scan-button:hover, .btn-primary:hover {
                    background: #00997a;
                }
                .btn-stop {
                    background: #ff7675;
                    color: #fff;
                }
                .btn-stop:hover {
                    background: #d63031;
                }
                .btn-camera {
                    background: #0984e3;
                    color: #fff;
                }
                .btn-camera:hover {
                    background: #0652dd;
                }
                .scan-input {
                    border: 2px solid #00b894;
                }
                .scan-input:focus {
                    border-color: #0984e3;
                    box-shadow: 0 0 0 2px #81ecec;
                }
                .status-bar {
                    background: #00b894;
                }
                .instructions {
                    background: #e3f9f6;
                    border-left: 4px solid #00b894;
                }
                .logout-btn {
                    background: rgba(0,0,0,0.10);
                    color: #fff;
                }
                .logout-btn:hover {
                    background: rgba(0,0,0,0.18);
                }
                /* Amélioration accessibilité boutons */
                .scan-button, .btn-stop, .btn-primary, .btn-camera {
                    min-width: 44px;
                    min-height: 44px;
                }
            </style>
        </head>
        <body>
            <div class="scanner-container">
                <div class="scanner-header" style="position:relative;">
                    <form method="post" action="<?php echo esc_url( wp_logout_url( home_url('/scanner') ) ); ?>" style="display:inline;">
                        <button type="submit" class="logout-btn" title="Déconnexion" aria-label="Déconnexion">
                            <span style="font-size:1.2em;">🚪</span>
                        </button>
                    </form>
                    <h1 style="margin-right:48px;">🎫 Scanner QR Kermesse</h1>
                    <p>Contrôle d'accès - Interface scanner</p>
                    <div class="user-info">
                        👤 Connecté en tant que <strong><?php echo esc_html($current_user->display_name); ?></strong>
                    </div>
                </div>
                
                <div class="scanner-content">
                    <!-- Instructions supprimées - déplacées en bas -->
                    <div class="instructions">
                        <h3>📋 Instructions d'utilisation</h3>
                        <ol>
                            <li>�📱 <strong>Scanner avec caméra :</strong> Cliquez sur "Scanner avec caméra" et pointez vers le QR code</li>
                            <li>� <strong>Sélectionner invités :</strong> Choisissez le nombre d'invités à décompter</li>
                            <li>⌨️ <strong>Saisie manuelle :</strong> Tapez ou collez le code dans le champ ci-dessous</li>
                            <li>✅ <strong>Validation :</strong> Le système vérifie automatiquement et met à jour les quotas</li>
                            <li>� <strong>Scans multiples :</strong> Scannez le même QR plusieurs fois jusqu'à épuisement du quota</li>
                        </ol>
                    </div>
                    
                    <!-- Statut -->
                    <div class="status-bar">
                        🟢 Scanner opérationnel - Prêt à scanner les QR codes
                    </div>
                    
                    <!-- Formulaire de scan -->
                    <div class="scan-section">
    <form id="scan-form" class="scan-form">
        <div class="scan-input-group">
            <div id="camera-section" class="camera-section" style="margin-bottom: 0; margin-top: 10px;">
                <h3 style="margin-top:0;">📷 Scanner QR avec caméra</h3>
                <div id="qr-reader"></div>
                <button type="button" id="stop-camera" class="scan-button btn-stop">
                    ⏹️ Arrêter la caméra
                </button>
            </div>
            <input type="text" 
                   id="qr-input" 
                   class="scan-input" 
                   placeholder="🔎 Rechercher un participant (nom, email ou QR)..." 
                   autocomplete="off" 
                   autofocus>
            <div id="search-results" class="search-results" style="display:none"></div>
        </div>
    </form>
</div>
                    
                    <!-- Résultat du scan -->
                    <div id="scan-result"></div>
                    
                    <!-- Section pour afficher les boutons de décompte -->
                    <div id="deduct-section" class="hidden">
                        <div class="deduct-selector">
                            <h4>👥 Nombre de places à décompter</h4>
                            <div id="deduct-buttons" class="deduct-buttons">
                                <!-- Boutons générés dynamiquement -->
                            </div>
                            <div style="text-align: center; margin-top: 15px;">
                                <button type="button" id="new-scan-btn" class="scan-button btn-camera">
                                    🔄 Scanner un autre QR code
                                </button>
                            </div>
                        </div>
                        <div class="participant-info-card">
                            <h3>👤 Informations participant</h3>
                            <div id="participant-details"></div>
                        </div>
                    </div>
                    
                    <!-- Historique des scans récents -->
                    <?php if (!empty($recent_scans)): ?>
                    <div class="recent-scans">
                        <h3>📊 Derniers scans (1h)</h3>
                        <?php foreach ($recent_scans as $scan): ?>
                        <div class="scan-item">
                            <span class="scan-email">👤 <?php echo esc_html($scan->email); ?></span>
                            <span class="scan-time"><?php echo date('H:i', strtotime($scan->scanned_at)); ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Instructions d'utilisation (en bas de page) -->
                    <div class="instructions">
                        <h3>📋 Instructions d'utilisation</h3>
                        <ol>
                            <li>📱 <strong>Scanner avec caméra :</strong> Cliquez sur "Scanner avec caméra" et pointez vers le QR code</li>
                            <li>👥 <strong>Sélectionner invités :</strong> Choisissez le nombre d'invités à décompter</li>
                            <li>⌨️ <strong>Recherche manuelle :</strong> la recherche se fait sur les 3 premieres lettres du nom ou du mail ou une partie du code</li>
                            <li>✅ <strong>Validation :</strong> Le système vérifie automatiquement et met à jour les quotas</li>
                            
                        </ol>
                    </div>
                </div>
            </div>
            
            <script>
            let html5QrcodeScanner = null;
            let isScanning = false;
            let currentParticipant = null;
            let currentQrCode = null;
            let searchTimeout = null;
            const searchResultsDiv = document.getElementById('search-results');
            const qrInput = document.getElementById('qr-input');
            qrInput.addEventListener('input', function(e) {
                const value = qrInput.value.trim();
                clearTimeout(searchTimeout);
                if (value.length >= 2) {
                    searchTimeout = setTimeout(() => {
                        searchParticipants(value);
                    }, 250);
                } else {
                    searchResultsDiv.style.display = 'none';
                    showInstructions(true);
                }
            });

            function searchParticipants(query) {
                fetch(qr_kermesse_scanner.ajaxurl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=qr_kermesse_search_participants&search=' + encodeURIComponent(query) + '&nonce=' + encodeURIComponent(qr_kermesse_scanner.nonce)
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success && data.data.results.length > 0) {
                        renderSearchResults(data.data.results);
                        showInstructions(false);
                    } else {
                        renderSearchResults([]);
                        showInstructions(true);
                    }
                });
            }

            function renderSearchResults(results) {
                if (!results || results.length === 0) {
                    searchResultsDiv.innerHTML = '<div class="no-result">Aucun participant trouvé</div>';
                    searchResultsDiv.style.display = 'block';
                    return;
                }
                searchResultsDiv.innerHTML = results.map(p => `
                    <div class="search-result-item" data-qr="${p.qr_code}">
                        <strong>${(p.name || '').toUpperCase()}</strong> <span style="color:#888;">${p.email}</span>
                    </div>
                `).join('');
                searchResultsDiv.style.display = 'block';
                // Ajout du clic sur chaque résultat
                Array.from(searchResultsDiv.querySelectorAll('.search-result-item')).forEach(item => {
                    item.addEventListener('click', function() {
                        const qr = this.getAttribute('data-qr');
                        searchResultsDiv.style.display = 'none';
                        // Déclenchement automatique du scan
                        scanParticipant(qr);
                    });
                });
            }

            function showInstructions(show) {
                const instructions = document.querySelectorAll('.instructions');
                instructions.forEach(el => {
                    el.style.display = show ? '' : 'none';
                });
            }
            
            document.addEventListener('DOMContentLoaded', function() {
                const qrInput = document.getElementById('qr-input');
                const scanForm = document.getElementById('scan-form');
                const stopCameraBtn = document.getElementById('stop-camera');
                const cameraSection = document.getElementById('camera-section');
                const resultDiv = document.getElementById('scan-result');
                const deductSection = document.getElementById('deduct-section');
                const newScanBtn = document.getElementById('new-scan-btn');
                
                // Gestionnaire de soumission du formulaire (scan initial)
                scanForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const qrCode = qrInput.value.trim();
                    if (qrCode) {
                        scanParticipant(qrCode);
                    }
                });
                
                // Nouveau scan
                if (newScanBtn) {
                    newScanBtn.addEventListener('click', function() {
                        resetScanner();
                    });
                }
                
                // Démarrage automatique de la caméra au chargement de la page
                if (typeof Html5QrcodeScanner !== 'undefined') {
                    const cameraSection = document.getElementById('camera-section');
                    cameraSection.classList.remove('hidden');
                    html5QrcodeScanner = new Html5QrcodeScanner(
                        "qr-reader",
                        {
                            fps: 10,
                            qrbox: { width: 250, height: 250 },
                            aspectRatio: 1.0
                        },
                        false
                    );
                    html5QrcodeScanner.render(
                        function(decodedText) {
                            console.log('✅ QR Code scanné:', decodedText);
                            // Ne pas remplir l'input, ne pas déclencher de submit
                            // Appeler directement scanParticipant
                            scanParticipant(decodedText.trim());
                            // Arrêter la caméra
                            stopCamera();
                        },
                        function(error) {
                            // Erreur normale de scan, on continue
                        }
                    );
                    isScanning = true;
                }
                
                // Arrêter la caméra
                if (stopCameraBtn) {
                    stopCameraBtn.addEventListener('click', stopCamera);
                }
                
                function stopCamera() {
                    if (html5QrcodeScanner) {
                        html5QrcodeScanner.clear();
                        html5QrcodeScanner = null;
                    }
                    if (cameraSection) {
                        cameraSection.classList.add('hidden');
                    }
                    startCameraBtn.style.display = 'inline-block';
                    isScanning = false;
                }
                
                // Définition globale de la fonction scanParticipant pour tous les scénarios
                window.scanParticipant = function(qrCode) {
                    const resultDiv = document.getElementById('scan-result');
                    const deductSection = document.getElementById('deduct-section');
                    const participantDetails = document.getElementById('participant-details');
                    const scanSection = document.querySelector('.scan-section');

                    resultDiv.innerHTML = '<div class="scan-result">🔄 Recherche du participant...</div>';

                    fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'action=qr_kermesse_process_scan&qr_code=' + encodeURIComponent(qrCode) + '&nonce=<?php echo wp_create_nonce('qr_kermesse_scan'); ?>'
                })
                    .then(response => response.json())
                    .then(data => {
                        console.log('Réponse AJAX scan:', data); // Debug
                        qrInput.value = '';
                        if (data.success && data.data && data.data.action === 'show_buttons') {
                            // Masquer le formulaire de scan et afficher la section de décompte
                            if (scanSection) scanSection.style.display = 'none';
                            deductSection.classList.remove('hidden');
                            // Afficher les infos participant et quota
                            showParticipantInfo(data.data, qrCode);
                        } else {
                            if (scanSection) scanSection.style.display = 'block';
                            deductSection.classList.add('hidden');
                            showResult('error', data.data && data.data.message ? data.data.message : 'Erreur de scan');
                        }
                        // Refocus sur l'input si erreur
                        setTimeout(() => qrInput.focus(), 100);
                    })
                    .catch(error => {
                        console.error('Erreur:', error);
                        showResult('error', 'Erreur de connexion');
                        if (scanSection) scanSection.style.display = 'block';
                        deductSection.classList.add('hidden');
                        setTimeout(() => qrInput.focus(), 100);
                    });
                };
                
                // Afficher les informations du participant et les boutons de décompte
                window.showParticipantInfo = function(data, qrCode) {
                    currentParticipant = data.participant;
                    currentQrCode = qrCode;
                    const participant = data.participant;
                    const quotaInfo = data.quota_info;
                    // Masquer le formulaire de scan et afficher la section de décompte
                    document.querySelector('.scan-section').style.display = 'none';
                    deductSection.classList.remove('hidden');
                    // Afficher les informations du participant
                    const detailsDiv = document.getElementById('participant-details');
                    detailsDiv.innerHTML = `
                        <div class="participant-email">📧 ${participant.email}</div>
                        <div class="quota-info">
                            <div class="quota-item">
                                <div class="quota-label">Quota total</div>
                                <div class="quota-value">${quotaInfo.total_quota}</div>
                            </div>
                            <div class="quota-item">
                                <div class="quota-label">Utilisé</div>
                                <div class="quota-value">${quotaInfo.used_quota}</div>
                            </div>
                            <div class="quota-item">
                                <div class="quota-label">Restant</div>
                                <div class="quota-value">${quotaInfo.remaining_quota}</div>
                            </div>
                        </div>
                    `;
                    // Générer les boutons de décompte
                    generateDeductButtons(quotaInfo.remaining_quota);
                    // Afficher un message de succès
                    resultDiv.innerHTML = `<div class="scan-result scan-success">${data.message}</div>`;
                };
                
                // Générer les boutons de décompte dynamiques
                window.generateDeductButtons = function(remainingQuota) {
                    const buttonsDiv = document.getElementById('deduct-buttons');
                    if (remainingQuota <= 0) {
                        buttonsDiv.innerHTML = '<div class="quota-exhausted">🔴 Quota épuisé - Aucun décompte possible</div>';
                        return;
                    }
                    let buttonsHTML = '';
                    // Générer les boutons selon le quota restant
                    for (let i = 1; i <= Math.min(remainingQuota, 10); i++) {
                        buttonsHTML += `<button type="button" class="deduct-btn" onclick="deductGuests(${i})">${i}</button>`;
                    }
                    // Si le quota restant est > 10, ajouter des boutons pour les grands nombres
                    if (remainingQuota > 10) {
                        if (remainingQuota >= 15) buttonsHTML += `<button type="button" class="deduct-btn" onclick="deductGuests(15)">15</button>`;
                        if (remainingQuota >= 20) buttonsHTML += `<button type="button" class="deduct-btn" onclick="deductGuests(20)">20</button>`;
                        if (remainingQuota >= 30) buttonsHTML += `<button type="button" class="deduct-btn" onclick="deductGuests(30)">30</button>`;
                        // Bouton pour tout le quota restant
                        buttonsHTML += `<button type="button" class="deduct-btn" style="background: #ff6b6b; border-color: #ff6b6b;" onclick="deductGuests(${remainingQuota})">TOUT (${remainingQuota})</button>`;
                    }
                    buttonsDiv.innerHTML = buttonsHTML;
                }
                
                // Fonction globale pour décompter les invités (doit être définie AVANT tout appel)
                window.deductGuests = function(guestsCount) {
                    if (!currentQrCode) return;
                    resultDiv.innerHTML = '<div class="scan-result">🔄 Décompte en cours...</div>';
                    fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'action=qr_kermesse_deduct_guests&qr_code=' + encodeURIComponent(currentQrCode) + '&guests_count=' + guestsCount + '&nonce=<?php echo wp_create_nonce('qr_kermesse_scan'); ?>'
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            showResult('success', data.data.message);
                            // Mettre à jour les informations affichées
                            if (data.data.participant) {
                                showParticipantInfo({
                                    participant: data.data.participant,
                                    quota_info: data.data.scan_details,
                                    message: data.data.message
                                }, currentQrCode);
                            }
                            // Régénérer les boutons avec le nouveau quota
                            const newRemaining = data.data.scan_details ? data.data.scan_details.remaining_quota : 0;
                            generateDeductButtons(newRemaining);
                        } else {
                            showResult('error', data.data || 'Erreur lors du décompte');
                        }
                    })
                    .catch(error => {
                        console.error('Erreur:', error);
                        showResult('error', 'Erreur de connexion');
                    });
                }
                
                // Fonction globale pour réinitialiser l'interface du scanner
                window.resetScanner = function() {
                    // Réinitialiser l'input QR
                    if (qrInput) qrInput.value = '';
                    // Réafficher la section scan
                    const scanSection = document.querySelector('.scan-section');
                    if (scanSection) scanSection.style.display = 'block';
                    // Cacher la section de décompte
                    if (deductSection) deductSection.classList.add('hidden');
                    // Vider les détails participant
                    const detailsDiv = document.getElementById('participant-details');
                    if (detailsDiv) detailsDiv.innerHTML = '';
                    // Vider les boutons de décompte
                    const buttonsDiv = document.getElementById('deduct-buttons');
                    if (buttonsDiv) buttonsDiv.innerHTML = '';
                    // Vider le résultat
                    if (resultDiv) resultDiv.innerHTML = '';
                    // Remettre le focus sur l'input
                    if (qrInput) qrInput.focus();
                    // Afficher les instructions
                    showInstructions(true);
                    // Redémarrer la caméra automatiquement
                    if (typeof Html5QrcodeScanner !== 'undefined') {
                        const cameraSection = document.getElementById('camera-section');
                        cameraSection.classList.remove('hidden');
                        html5QrcodeScanner = new Html5QrcodeScanner(
                            "qr-reader",
                            {
                                fps: 10,
                                qrbox: { width: 250, height: 250 },
                                aspectRatio: 1.0
                            },
                            false
                        );
                        html5QrcodeScanner.render(
                            function(decodedText) {
                                console.log('✅ QR Code scanné:', decodedText);
                                scanParticipant(decodedText.trim());
                                stopCamera();
                            },
                            function(error) {
                                // Erreur normale de scan, on continue
                            }
                        );
                        isScanning = true;
                    }
                };
                
                // Démarrer la caméra au chargement si nécessaire (pour les tests)
                /* setTimeout(() => {
                    if (!isScanning) {
                        startCameraBtn.click();
                    }
                }, 1000); */
                
                // Afficher les résultats
                function showResult(type, message, participant = null) {
                    let className = 'scan-result ';
                    let icon = '';
                    
                    switch(type) {
                        case 'success':
                            className += 'scan-success';
                            icon = '✅';
                            break;
                        case 'error':
                            className += 'scan-error';
                            icon = '❌';
                            break;
                        case 'warning':
                            className += 'scan-warning';
                            icon = '⚠️';
                            break;
                    }
                    
                    resultDiv.innerHTML = `<div class="${className}">${icon} ${message}</div>`;
                    
                    // Auto-clear après 5 secondes pour les messages de succès
                    if (type === 'success') {
                        setTimeout(() => {
                            if (resultDiv.innerHTML.includes(message)) {
                                resultDiv.innerHTML = '';
                            }
                        }, 5000);
                    }
                }
            });
            </script>
            
            <?php wp_footer(); ?>
        </body>
        </html>
        <?php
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
        
        // POST : traitement de la modification famille
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['family_modify_submit'])) {
            wp_redirect($this->process_family_modification($participant, $token));
            exit;
        }
        
        // Participant de type famille → formulaire famille dédié
        if ($this->is_family_participant($participant)) {
            $this->display_family_modification_form($participant);
            exit;
        }
        
        // Afficher le formulaire de modification
        $this->display_modification_form($participant);
        exit;
    }
    
    /**
     * Déterminer si un participant est un dossier famille
     */
    private function is_family_participant($participant) {
        if (!empty($participant->source) && $participant->source === 'self_family') {
            return true;
        }
        $family = $this->database->get_row(
            "SELECT id FROM {$this->database->get_table_name('families')} WHERE participant_id = %d",
            [$participant->id]
        );
        return !empty($family);
    }
    
    /**
     * Récupérer le dossier famille d'un participant
     */
    private function get_family_for_participant($participant_id) {
        return $this->database->get_row(
            "SELECT * FROM {$this->database->get_table_name('families')} WHERE participant_id = %d",
            [$participant_id]
        );
    }
    
    /**
     * Récupérer les enfants d'un dossier famille
     */
    private function get_family_children($family_id) {
        return $this->database->get_results(
            "SELECT * FROM {$this->database->get_table_name('family_children')} WHERE family_id = %d ORDER BY id ASC",
            [$family_id]
        );
    }
    
    /**
     * Calculer le total de personnes d'un dossier famille
     * (adultes présents + enfants + invités cumulés des adultes présents)
     */
    private function compute_family_total($family, $children_count = null) {
        $adults = (!empty($family->adult2_first_name) || !empty($family->adult2_last_name)) ? 2 : 1;
        if ($children_count === null) {
            $children_count = (int) $this->database->get_var(
                "SELECT COUNT(*) FROM {$this->database->get_table_name('family_children')} WHERE family_id = %d",
                [$family->id]
            );
        }
        $guests = (int) $this->database->get_var(
            "SELECT COUNT(*) FROM {$this->database->get_table_name('family_guests')} WHERE family_id = %d",
            [$family->id]
        );
        return $adults + $children_count + $guests;
    }
    
    /**
     * Afficher le formulaire de modification d'un dossier famille
     */
    private function display_family_modification_form($participant) {
        $family = $this->get_family_for_participant($participant->id);
        if (!$family) {
            // Repli : flux participant classique
            $this->display_modification_form($participant);
            exit;
        }
        $children = $this->get_family_children($family->id);
        $guests = $this->database->get_results(
            "SELECT * FROM {$this->database->get_table_name('family_guests')} WHERE family_id = %d ORDER BY id ASC",
            [$family->id]
        );
        $guests_enabled = !empty($participant->family_guests_enabled);
        $self_url = home_url('/qr-modify?token=' . urlencode($participant->modification_token));
        $has_adult2 = (!empty($family->adult2_first_name) || !empty($family->adult2_last_name));
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Modifier mon dossier famille - <?php echo esc_html($participant->event_name); ?></title>
            <style>
                * { box-sizing: border-box; margin: 0; padding: 0; }
                body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
                       background: #f0f2f5; color: #333; line-height: 1.6; padding: 20px; }
                .container { max-width: 640px; margin: 0 auto; background: #fff; border-radius: 10px;
                             box-shadow: 0 2px 12px rgba(0,0,0,0.08); padding: 30px; }
                h1 { font-size: 1.4em; margin-bottom: 5px; color: #222; }
                .event-name { color: #0073aa; font-weight: 600; margin-bottom: 20px; }
                .form-group { margin-bottom: 16px; }
                label { display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.95em; }
                input[type=text], input[type=number], input[type=email] { width: 100%; padding: 10px 12px; border: 1px solid #ccd0d4;
                                                      border-radius: 5px; font-size: 15px; }
                .qr-display { text-align: center; background: #f6f8fa; padding: 20px; margin: 20px 0; border-radius: 8px; }
                .child-row { display: grid; grid-template-columns: 1fr 1fr 1fr auto; gap: 8px; margin-bottom: 10px; align-items: end; }
                .child-row button { background: #d63638; color: #fff; border: none; padding: 9px 12px; border-radius: 5px; cursor: pointer; }
                .guest-row { display: grid; grid-template-columns: 1fr 1fr auto; gap: 8px; margin-bottom: 10px; align-items: end; }
                .guest-row button { background: #d63638; color: #fff; border: none; padding: 9px 12px; border-radius: 5px; cursor: pointer; }
                .btn { display: inline-block; background: #0073aa; color: #fff; border: none; padding: 12px 24px;
                       border-radius: 5px; font-size: 16px; font-weight: 600; cursor: pointer; width: 100%; }
                .btn-secondary { background: #f0f0f1; color: #2271b1; border: 1px solid #2271b1; padding: 8px 14px;
                                 border-radius: 5px; cursor: pointer; margin-bottom: 16px; }
                .note { font-size: 0.9em; color: #555; }
                @media (max-width: 520px) { .child-row { grid-template-columns: 1fr 1fr; } .guest-row { grid-template-columns: 1fr 1fr; } }
            </style>
        </head>
        <body>
            <div class="container">
                <h1>Modifier mon dossier famille</h1>
                <p class="event-name"><?php echo esc_html($participant->event_name); ?></p>
                
                <?php if (!empty($family->pending_changes)): ?>
                    <div style="background:#fff3cd;color:#664d03;padding:12px;border-radius:6px;margin-bottom:16px;">
                        Des modifications sont en attente de validation ; une nouvelle soumission remplacera la proposition.
                    </div>
                <?php endif; ?>
                <?php if (isset($_GET['success'])): ?>
                    <?php if (isset($_GET['changes_saved'])): ?>
                    <div style="background:#d4edda;color:#155724;padding:12px;border-radius:6px;margin-bottom:16px;">
                        Vos modifications ont été enregistrées. Elles seront appliquées après validation par l'organisateur.
                    </div>
                    <?php elseif (isset($_GET['nochange'])): ?>
                    <div style="background:#e2e3e5;color:#383d41;padding:12px;border-radius:6px;margin-bottom:16px;">
                        Aucun changement détecté.
                    </div>
                    <?php else: ?>
                    <div style="background:#d4edda;color:#155724;padding:12px;border-radius:6px;margin-bottom:16px;">
                        Votre dossier famille a été mis à jour.
                    </div>
                    <?php endif; ?>
                <?php elseif (isset($_GET['error'])): ?>
                    <div style="background:#f8d7da;color:#721c24;padding:12px;border-radius:6px;margin-bottom:16px;">
                        Une erreur est survenue. Veuillez réessayer.
                    </div>
                <?php endif; ?>
                
                <div class="qr-display">
                    <h3>Votre QR Code famille</h3>
                    <?php
                    $qr_image = $this->generate_qr_code_image($participant->qr_code);
                    if ($qr_image): ?>
                        <img src="<?php echo esc_url($qr_image['url']); ?>" alt="<?php echo esc_attr($qr_image['alt']); ?>"
                             style="max-width:300px;height:auto;border:1px solid #ddd;">
                        <p><small>Code : <?php echo esc_html($participant->qr_code); ?></small></p>
                    <?php else: ?>
                        <p style="font-family:monospace;font-size:18px;"><?php echo esc_html($participant->qr_code); ?></p>
                    <?php endif; ?>
                    <p><small>Présentez ce code unique à l'entrée pour toute la famille
                    (<?php echo esc_html($participant->guest_quota); ?> personnes).</small></p>
                </div>
                
                <form method="post" action="<?php echo esc_url($self_url); ?>">
                    <?php wp_nonce_field('qr_modify_family', 'nonce'); ?>
                    <input type="hidden" name="family_modify_submit" value="1">
                    
                    <?php if ($guests_enabled): ?>
                    <h3 style="margin:20px 0 10px 0;">Invités supplémentaires</h3>
                    <div id="guest-rows">
                        <?php foreach ($guests as $guest): ?>
                        <div class="guest-row">
                            <div><input type="text" name="guest_first_name[]" value="<?php echo esc_attr($guest->first_name); ?>" maxlength="100" placeholder="Prénom de l'invité"></div>
                            <div><input type="text" name="guest_last_name[]" value="<?php echo esc_attr($guest->last_name); ?>" maxlength="100" placeholder="Nom de l'invité"></div>
                            <div><button type="button" onclick="removeGuestRow(this)">✖</button></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn-secondary" onclick="addGuestRow()">+ Ajouter un invité</button>
                    <p class="note" style="margin:-8px 0 16px 0;">L'adulte 1 se porte garant de chaque invité.</p>
                    <?php endif; ?>
                    <?php if ($has_adult2): ?>
                    <div class="form-group">
                        <label>Adulte 2 — <?php echo esc_html($family->adult2_first_name . ' ' . $family->adult2_last_name); ?> — email</label>
                        <input type="email" name="adult2_email" value="<?php echo esc_attr($family->adult2_email ?? ''); ?>">
                    </div>
                    <?php endif; ?>

                    <h3 style="margin:20px 0 10px 0;">Enfants</h3>
                    <div id="children-rows">
                        <?php foreach ($children as $child): ?>
                        <div class="child-row">
                            <div><input type="text" name="child_first_name[]" value="<?php echo esc_attr($child->first_name); ?>" maxlength="100" placeholder="Prénom"></div>
                            <div><input type="text" name="child_last_name[]" value="<?php echo esc_attr($child->last_name); ?>" maxlength="100" placeholder="Nom"></div>
                            <div><input type="text" name="child_class_name[]" value="<?php echo esc_attr($child->class_name); ?>" maxlength="50" placeholder="Classe"></div>
                            <div><button type="button" onclick="removeChildRow(this)">✖</button></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn-secondary" onclick="addChildRow()">+ Ajouter un autre enfant</button>
                    
                    <p class="note">Toute modification sera enregistrée puis appliquée après validation
                    par l'organisateur ; votre QR code famille reste valable en attendant.</p>
                    
                    <button type="submit" class="btn">Enregistrer les modifications</button>
                </form>
            </div>
            <script>
            function addChildRow() {
                var rows = document.querySelectorAll('#children-rows .child-row');
                if (rows.length >= 10) { alert('Maximum 10 enfants.'); return; }
                var div = document.createElement('div');
                div.className = 'child-row';
                div.innerHTML = '<div><input type="text" name="child_first_name[]" maxlength="100" placeholder="Prénom"></div>' +
                    '<div><input type="text" name="child_last_name[]" maxlength="100" placeholder="Nom"></div>' +
                    '<div><input type="text" name="child_class_name[]" maxlength="50" placeholder="Classe"></div>' +
                    '<div><button type="button" onclick="removeChildRow(this)">✖</button></div>';
                document.getElementById('children-rows').appendChild(div);
            }
            function removeChildRow(btn) {
                btn.closest('.child-row').remove();
            }
            function addGuestRow() {
                var rows = document.querySelectorAll('#guest-rows .guest-row');
                if (rows.length >= 10) { alert('Maximum 10 invités.'); return; }
                var div = document.createElement('div');
                div.className = 'guest-row';
                div.innerHTML = '<div><input type="text" name="guest_first_name[]" maxlength="100" placeholder="Prénom de l\'invité"></div>' +
                    '<div><input type="text" name="guest_last_name[]" maxlength="100" placeholder="Nom de l\'invité"></div>' +
                    '<div><button type="button" onclick="removeGuestRow(this)">✖</button></div>';
                document.getElementById('guest-rows').appendChild(div);
            }
            function removeGuestRow(btn) {
                btn.closest('.guest-row').remove();
            }
            </script>
        </body>
        </html>
        <?php
    }
    
    /**
     * Traiter la soumission de modification d'un dossier famille.
     * Retourne l'URL de redirection après traitement.
     */
    private function process_family_modification($participant, $token) {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'qr_modify_family')) {
            wp_die('Erreur de sécurité (nonce invalide).');
        }
        // Vérifier que le participant appartient bien au token fourni
        $family = $this->get_family_for_participant($participant->id);
        if (!$family) {
            wp_die('Dossier famille introuvable.');
        }
        
        $guests_enabled = !empty($participant->family_guests_enabled);

        // Invités nommés : uniquement si l'événement autorise l'option
        $guest_first = array_map('sanitize_text_field', (array) ($_POST['guest_first_name'] ?? []));
        $guest_last = array_map('sanitize_text_field', (array) ($_POST['guest_last_name'] ?? []));
        $guests = [];
        $gcount = min(count($guest_first), count($guest_last));
        for ($i = 0; $i < $gcount; $i++) {
            if ($guest_first[$i] === '' && $guest_last[$i] === '') {
                continue; // ligne vide ignorée
            }
            if ($guest_first[$i] === '' || $guest_last[$i] === '') {
                wp_die('Chaque invité doit avoir un prénom et un nom.');
            }
            if (count($guests) >= 10) {
                wp_die('Maximum 10 invités par dossier famille.');
            }
            $guests[] = [
                'first_name' => $guest_first[$i],
                'last_name' => $guest_last[$i]
            ];
        }
        if (!$guests_enabled && count($guests) > 0) {
            wp_die('Les invités supplémentaires ne sont pas autorisés pour cet événement.');
        }

        // Email adulte 2 : validé is_email s'il est présent
        $adult2_email_raw = trim((string) ($_POST['adult2_email'] ?? ''));
        $adult2_email = sanitize_email($adult2_email_raw);
        if ($adult2_email === '' && $adult2_email_raw !== '') {
            wp_die('L\'adresse email de l\'adulte 2 n\'est pas valide.');
        }
        if ($adult2_email !== '' && !is_email($adult2_email)) {
            wp_die('L\'adresse email de l\'adulte 2 n\'est pas valide.');
        }

        // Enfants : au moins 1, maximum 10, noms obligatoires
        $first_names = array_map('sanitize_text_field', (array) ($_POST['child_first_name'] ?? []));
        $last_names = array_map('sanitize_text_field', (array) ($_POST['child_last_name'] ?? []));
        $class_names = array_map('sanitize_text_field', (array) ($_POST['child_class_name'] ?? []));
        $children = [];
        $count = min(count($first_names), count($last_names));
        for ($i = 0; $i < $count; $i++) {
            if ($first_names[$i] === '' && $last_names[$i] === '') {
                continue; // ligne vide ignorée
            }
            if ($first_names[$i] === '' || $last_names[$i] === '') {
                wp_die('Chaque enfant doit avoir un prénom et un nom.');
            }
            if (count($children) >= 10) {
                wp_die('Maximum 10 enfants par dossier famille.');
            }
            $children[] = [
                'first_name' => $first_names[$i],
                'last_name' => $last_names[$i],
                'class_name' => mb_substr($class_names[$i] ?? '', 0, 50)
            ];
        }
        if (count($children) < 1) {
            wp_die('Le dossier famille doit comporter au moins un enfant.');
        }
        
        // Le nombre d'invités de l'adulte 2 n'est pris en compte que si l'adulte 2 est présent
        $has_adult2 = (!empty($family->adult2_first_name) || !empty($family->adult2_last_name));

        // Dossier approuvé → les changements sont enregistrés comme PROPOSITION en attente :
        // les données validées (enfants, invités, quota, QR) restent actives jusqu'à validation admin.
        if ($family->status === 'approved') {
            $normalize = function ($list, $with_class) {
                $out = [];
                foreach ($list as $item) {
                    $row = ['first_name' => trim($item['first_name']), 'last_name' => trim($item['last_name'])];
                    if ($with_class) {
                        $row['class_name'] = trim((string) ($item['class_name'] ?? ''));
                    }
                    $out[] = $row;
                }
                return $out;
            };

            $current_children = $normalize(array_map(function ($c) {
                return ['first_name' => (string) $c->first_name, 'last_name' => (string) $c->last_name, 'class_name' => (string) $c->class_name];
            }, $this->get_family_children($family->id)), true);
            $current_guests = $normalize(array_map(function ($g) {
                return ['first_name' => (string) $g->first_name, 'last_name' => (string) $g->last_name];
            }, $this->database->get_results(
                "SELECT * FROM {$this->database->get_table_name('family_guests')} WHERE family_id = %d ORDER BY id ASC",
                [$family->id]
            )), false);

            // Si l'événement n'autorise pas les invités, la proposition conserve les invités actuels
            $proposal_guests = $guests_enabled ? $guests : $current_guests;

            $current_adult2_email = trim((string) ($family->adult2_email ?? ''));
            $proposal_adult2_email = $has_adult2 ? $adult2_email : $current_adult2_email;

            $changed = ($proposal_adult2_email !== $current_adult2_email)
                || ($normalize($children, true) !== $current_children)
                || ($normalize($proposal_guests, false) !== $current_guests);

            if (!$changed) {
                return add_query_arg(['token' => $token, 'success' => 1, 'nochange' => 1], home_url('/qr-modify'));
            }

            $proposal = [
                'adult2_first_name' => (string) $family->adult2_first_name,
                'adult2_last_name' => (string) $family->adult2_last_name,
                'adult2_email' => $proposal_adult2_email,
                'children' => $children,
                'guests' => $proposal_guests
            ];
            // Une nouvelle soumission REMPLACE la proposition précédente
            $this->database->update('families', [
                'pending_changes' => wp_json_encode($proposal),
                'pending_changes_at' => current_time('mysql'),
                'updated_at' => current_time('mysql')
            ], ['id' => $family->id]);

            return add_query_arg(['token' => $token, 'success' => 1, 'changes_saved' => 1], home_url('/qr-modify'));
        }

        // Dossier jamais approuvé : même logique que la première demande (application directe)
        // Mise à jour du dossier
        $family_data = [
            'updated_at' => current_time('mysql')
        ];
        if ($has_adult2) {
            $family_data['adult2_email'] = $adult2_email !== '' ? $adult2_email : null;
        }
        $this->database->update('families', $family_data, ['id' => $family->id]);

        // Remplacer les enfants (suppression + réinsertion)
        $this->database->delete('family_children', ['family_id' => $family->id]);
        foreach ($children as $child) {
            $this->database->insert('family_children', [
                'family_id' => $family->id,
                'first_name' => $child['first_name'],
                'last_name' => $child['last_name'],
                'class_name' => $child['class_name'],
                'created_at' => current_time('mysql')
            ]);
        }

        // Remplacer les invités nommés (suppression + réinsertion)
        $this->database->delete('family_guests', ['family_id' => $family->id]);
        foreach ($guests as $guest) {
            $this->database->insert('family_guests', [
                'family_id' => $family->id,
                'first_name' => $guest['first_name'],
                'last_name' => $guest['last_name'],
                'created_at' => current_time('mysql')
            ]);
        }

        // Recalcul du quota total du participant famille (adultes + enfants + invités nommés)
        $adults = $has_adult2 ? 2 : 1;
        $total = $adults + count($children) + count($guests);
        $this->database->update('participants', [
            'guest_quota' => $total,
            'updated_at' => current_time('mysql')
        ], ['id' => $participant->id]);
        
        return add_query_arg(['token' => $token, 'success' => 1], home_url('/qr-modify'));
    }
    
    /**
     * Obtenir un participant par token
     */
    private function get_participant_by_token($token) {
        if (!$this->database) {
            error_log('QR Kermesse: Database non disponible');
            return null;
        }
        
        // Debug: log du token recherché
        error_log('QR Kermesse: Recherche participant avec token: ' . $token);
        
        $participant = $this->database->get_row(
            "SELECT p.id, p.event_id, p.name, p.first_name, p.email, p.phone, p.status, p.guest_quota, p.qr_code, p.modification_token, p.token_expires_at, p.created_at, p.updated_at, p.source,
             e.name as event_name, e.allow_guests, e.require_approval, e.family_guests_enabled
             FROM {$this->database->get_table_name('participants')} p
             JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
             WHERE p.modification_token = %s 
             AND p.token_expires_at > NOW()",
            [$token]
        );
        
        // Debug: log du résultat
        if ($participant) {
            error_log('QR Kermesse: Participant trouvé - ID: ' . $participant->id . ', Email: ' . $participant->email);
        } else {
            error_log('QR Kermesse: Aucun participant trouvé avec ce token');
            
            // Debug supplémentaire: vérifier si le token existe mais est expiré
            $expired_participant = $this->database->get_row(
                "SELECT p.id, p.modification_token, p.token_expires_at, NOW() as current_time
                 FROM {$this->database->get_table_name('participants')} p
                 WHERE p.modification_token = %s",
                [$token]
            );
            
            if ($expired_participant) {
                error_log('QR Kermesse: Token trouvé mais expiré - Expiration: ' . $expired_participant->token_expires_at . ', Maintenant: ' . $expired_participant->current_time);
            } else {
                error_log('QR Kermesse: Token inexistant dans la base de données');
            }
        }
        
        return $participant;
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
                
                <?php if (isset($_GET['error'])): ?>
                    <div style="background: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
                        Une erreur est survenue lors du traitement de votre demande. Veuillez réessayer.
                    </div>
                <?php endif; ?>
                
                <div class="info-box">
                    <strong>Participant :</strong> <?php echo esc_html($participant->name); ?><br>
                    <strong>Email :</strong> <?php echo esc_html($participant->email); ?><br>
                    <strong>Quota actuel :</strong> <?php echo $participant->guest_quota; ?> invité(s)
                </div>
                
                <div class="qr-display">
                    <h3>Votre QR Code</h3>
                    <?php 
                    $qr_image = $this->generate_qr_code_image($participant->qr_code);
                    if ($qr_image): ?>
                        <img src="<?php echo esc_url($qr_image['url']); ?>" 
                             alt="<?php echo esc_attr($qr_image['alt']); ?>" 
                             style="max-width: 300px; height: auto; border: 1px solid #ddd;">
                        <p><small>Code: <?php echo esc_html($participant->qr_code); ?></small></p>
                    <?php else: ?>
                        <div class="qr-code"><?php echo esc_html($participant->qr_code); ?></div>
                    <?php endif; ?>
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
    public function handle_quota_modification() {
        try {
            // Debug : Log de la requête POST
            error_log('QR Kermesse: Traitement de modification de quota - POST reçu');
            error_log('QR Kermesse: POST data: ' . print_r($_POST, true));
            
            // Vérifier que nous avons toutes les données nécessaires
            if (!isset($_POST['nonce']) || !isset($_POST['participant_id']) || !isset($_POST['token']) || !isset($_POST['new_quota'])) {
                error_log('QR Kermesse: Données POST manquantes');
                wp_die('Données de formulaire incomplètes');
            }
            
            // Vérification de sécurité
            if (!wp_verify_nonce($_POST['nonce'], 'qr_modify_quota')) {
                error_log('QR Kermesse: Échec de vérification du nonce');
                wp_die('Erreur de sécurité');
            }
            
            $participant_id = intval($_POST['participant_id']);
            $token = sanitize_text_field($_POST['token']);
            $new_quota = intval($_POST['new_quota']);
            $reason = sanitize_textarea_field($_POST['reason'] ?? '');
            
            // Vérifier le participant
            $participant = $this->get_participant_by_token($token);
            
            // Debug: afficher les types et valeurs pour la comparaison
            error_log('QR Kermesse: Comparaison IDs - participant->id: ' . var_export($participant->id ?? 'NULL', true) . ' (type: ' . gettype($participant->id ?? 'NULL') . ')');
            error_log('QR Kermesse: Comparaison IDs - participant_id: ' . var_export($participant_id, true) . ' (type: ' . gettype($participant_id) . ')');
            
            if (!$participant || intval($participant->id) !== intval($participant_id)) {
                error_log('QR Kermesse: Participant invalide - ID participant: ' . ($participant ? $participant->id : 'NULL') . ', ID attendu: ' . $participant_id . ', Token: ' . $token);
                wp_die('Données invalides');
            }
            
            error_log('QR Kermesse: Validation participant OK - continuons...');
            
            $success = false;
            
            if ($participant->require_approval) {
                // Créer une demande de modification
                error_log('QR Kermesse: Création d\'une demande de modification (approbation requise)');
                $success = $this->create_quota_request($participant_id, $new_quota, $reason);
                error_log('QR Kermesse: Résultat création demande: ' . ($success ? 'succès' : 'échec'));
            } else {
                // Modifier directement
                error_log('QR Kermesse: Modification directe du quota');
                $success = $this->update_participant_quota($participant_id, $new_quota);
                error_log('QR Kermesse: Résultat modification: ' . ($success ? 'succès' : 'échec'));
            }
            
        } catch (Exception $e) {
            error_log('QR Kermesse: Erreur lors du traitement de modification de quota: ' . $e->getMessage());
            wp_die('Une erreur est survenue lors du traitement de votre demande. Veuillez réessayer.');
        }
        
        if ($success) {
            // Rediriger avec succès vers la page actuelle avec le token
            $current_url = $_SERVER['REQUEST_URI'];
            $current_url = strtok($current_url, '?'); // Supprimer les paramètres existants
            wp_redirect(add_query_arg(['token' => $token, 'success' => 1], home_url($current_url)));
            exit;
        } else {
            // En cas d'erreur, rediriger avec un message d'erreur
            $current_url = $_SERVER['REQUEST_URI'];
            $current_url = strtok($current_url, '?');
            wp_redirect(add_query_arg(['token' => $token, 'error' => 1], home_url($current_url)));
            exit;
        }
    }
    
    /**
     * Créer une demande de modification de quota
     */
    private function create_quota_request($participant_id, $new_quota, $reason) {
        if (!$this->database) {
            error_log('QR Kermesse: Database non disponible pour create_quota_request');
            return false;
        }
        
        try {
            // Récupérer le quota actuel du participant
            $current_participant = $this->database->get_row(
                "SELECT guest_quota FROM {$this->database->get_table_name('participants')} WHERE id = %d",
                [$participant_id]
            );
            
            $old_quota = $current_participant ? $current_participant->guest_quota : 0;
            
            error_log('QR Kermesse: Création demande - participant_id: ' . $participant_id . ', old_quota: ' . $old_quota . ', new_quota: ' . $new_quota);
            
            $result = $this->database->insert('participant_requests', [
                'participant_id' => $participant_id,
                'old_quota' => $old_quota,
                'new_quota' => $new_quota,
                'reason' => $reason,
                'status' => 'pending',
                'created_at' => current_time('mysql')
            ]);
            
            error_log('QR Kermesse: Insertion demande - Résultat: ' . ($result ? 'succès' : 'échec'));
            if (!$result) {
                global $wpdb;
                error_log('QR Kermesse: Erreur database lors de l\'insertion: ' . $wpdb->last_error);
            }
            
            return $result;
        } catch (Exception $e) {
            error_log('QR Kermesse: Exception lors de create_quota_request: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Mettre à jour le quota d'un participant
     */
    private function update_participant_quota($participant_id, $new_quota) {
        if (!$this->database) {
            error_log('QR Kermesse: Database non disponible pour update_participant_quota');
            return false;
        }
        
        try {
            $result = $this->database->update(
                'participants',
                ['guest_quota' => $new_quota, 'updated_at' => current_time('mysql')],
                ['id' => $participant_id]
            );
            
            error_log('QR Kermesse: Update participant - Résultat: ' . ($result !== false ? 'succès' : 'échec'));
            if ($result === false) {
                global $wpdb;
                error_log('QR Kermesse: Erreur database lors de la mise à jour: ' . $wpdb->last_error);
            }
            
            return $result !== false;
        } catch (Exception $e) {
            error_log('QR Kermesse: Exception lors de update_participant_quota: ' . $e->getMessage());
            return false;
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
        
        // Scripts pour la page scanner
        if ($this->is_scanner_page()) {
            wp_enqueue_script('jquery');
            wp_enqueue_style('qr-kermesse-admin', QR_KERMESSE_URL . 'assets/css/admin.css', [], QR_KERMESSE_VERSION);
            
            // Passer les données AJAX au JavaScript
            wp_localize_script('jquery', 'qr_kermesse_scanner', [
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('qr_kermesse_scan')
            ]);
        }
    }
    
    /**
     * Générer une image QR code
     */
    private function generate_qr_code_image($qr_text) {
        // Créer le dossier uploads/qr-codes s'il n'existe pas
        $upload_dir = wp_upload_dir();
        $qr_dir = $upload_dir['basedir'] . '/qr-codes/';
        $qr_url_dir = $upload_dir['baseurl'] . '/qr-codes/';
        
        if (!file_exists($qr_dir)) {
            wp_mkdir_p($qr_dir);
            
            // Créer un fichier .htaccess pour sécuriser le dossier
            $htaccess_content = "# QR Codes Security
<Files *.png>
    Order Allow,Deny
    Allow from all
</Files>

# Empêcher l'exécution de scripts
<Files *.php>
    Order Allow,Deny 
    Deny from all
</Files>

# Cache des images QR pour de meilleures performances
<IfModule mod_expires.c>
    ExpiresActive On
    ExpiresByType image/png \"access plus 1 month\"
</IfModule>

# Protection contre l'indexation
<IfModule mod_headers.c>
    Header set X-Robots-Tag \"noindex, nofollow\"
</IfModule>";
            
            file_put_contents($qr_dir . '.htaccess', $htaccess_content);
        }
        
        // Nom de fichier unique basé sur le hash du QR code
        $filename = 'qr_' . md5($qr_text) . '.png';
        $file_path = $qr_dir . $filename;
        $file_url = $qr_url_dir . $filename;
        
        // Si le fichier existe déjà, retourner l'URL
        if (file_exists($file_path)) {
            return [
                'type' => 'url',
                'url' => $file_url,
                'alt' => 'QR Code: ' . $qr_text
            ];
        }
        
        // Générer le QR code via API
        $qr_api_url = 'https://api.qrserver.com/v1/create-qr-code/?' . http_build_query([
            'size' => '300x300',
            'data' => $qr_text,
            'format' => 'png',
            'margin' => 10,
            'qzone' => 1,
            'color' => '000000',
            'bgcolor' => 'ffffff'
        ]);
        
        // Récupérer l'image
        $qr_data = wp_remote_get($qr_api_url, [
            'timeout' => 15,
            'headers' => [
                'User-Agent' => 'QR Kermesse WordPress Plugin'
            ]
        ]);
        
        if (is_wp_error($qr_data) || wp_remote_retrieve_response_code($qr_data) !== 200) {
            // Fallback : utiliser un QR code via URL directe (sans téléchargement)
            return [
                'type' => 'external_url',
                'url' => $qr_api_url,
                'alt' => 'QR Code: ' . $qr_text
            ];
        }
        
        // Sauvegarder l'image localement
        $image_data = wp_remote_retrieve_body($qr_data);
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
     * Afficher la page de connexion scanner
     */
    private function display_scanner_login_page() {
        // Traitement du formulaire de connexion
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['log'])) {
            $username = sanitize_user($_POST['log']);
            $password = $_POST['pwd'];
            $remember = isset($_POST['rememberme']);
            
            $creds = array(
                'user_login'    => $username,
                'user_password' => $password,
                'remember'      => $remember
            );
            
            $user = wp_signon($creds, false);
            
            if (is_wp_error($user)) {
                $login_error = $user->get_error_message();
            } else {
                // Connexion réussie, rediriger vers la page scanner
                wp_redirect($_SERVER['REQUEST_URI']);
                exit;
            }
        }
        
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Connexion Scanner - <?php bloginfo('name'); ?></title>
            <?php wp_head(); ?>
            <style>
                body { 
                    font-family: Arial, sans-serif; 
                    margin: 0; 
                    padding: 20px; 
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                .login-container { 
                    max-width: 400px; 
                    width: 100%;
                    background: white; 
                    padding: 40px; 
                    border-radius: 12px; 
                    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
                }
                .login-header { 
                    text-align: center; 
                    margin-bottom: 30px; 
                    color: #333;
                }
                .login-header h1 {
                    margin: 0 0 10px 0;
                    font-size: 28px;
                    color: #667eea;
                }
                .login-header p {
                    margin: 0;
                    color: #666;
                    font-size: 16px;
                }
                .form-group { 
                    margin-bottom: 20px; 
                }
                .form-group label {
                    display: block;
                    margin-bottom: 8px;
                    font-weight: 600;
                    color: #333;
                }
                .form-input { 
                    width: 100%; 
                    padding: 15px; 
                    font-size: 16px; 
                    border: 2px solid #ddd; 
                    border-radius: 8px; 
                    margin-bottom: 10px;
                    box-sizing: border-box;
                    transition: border-color 0.3s ease;
                }
                .form-input:focus {
                    outline: none;
                    border-color: #667eea;
                }
                .login-btn { 
                    background: #667eea; 
                    color: white; 
                    padding: 15px 30px; 
                    border: none; 
                    border-radius: 8px; 
                    font-size: 16px; 
                    cursor: pointer; 
                    width: 100%;
                    transition: background 0.3s ease;
                }
                .login-btn:hover { 
                    background: #5a67d8; 
                }
                .login-error { 
                    background: #f8d7da; 
                    border: 1px solid #f5c6cb; 
                    color: #721c24; 
                    padding: 12px; 
                    border-radius: 6px; 
                    margin-bottom: 20px;
                }
                .remember-me {
                    display: flex;
                    align-items: center;
                    margin-bottom: 20px;
                }
                .remember-me input {
                    margin-right: 8px;
                }
                .scanner-info {
                    background: #e3f2fd;
                    border: 1px solid #bbdefb;
                    color: #1565c0;
                    padding: 15px;
                    border-radius: 8px;
                    margin-bottom: 25px;
                    text-align: center;
                }
                .scanner-info h3 {
                    margin: 0 0 10px 0;
                    font-size: 18px;
                }
                .scanner-info p {
                    margin: 0;
                    font-size: 14px;
                }
            </style>
        </head>
        <body>
            <div class="login-container">
                <div class="login-header">
                    <h1>🎫 Scanner QR</h1>
                    <p>Connexion requise</p>
                </div>
                
                <div class="scanner-info">
                    <h3>🔐 Accès Sécurisé</h3>
                    <p>Cette page est réservée aux utilisateurs autorisés à scanner les QR codes d'entrée.</p>
                </div>
                
                <?php if (isset($login_error)): ?>
                    <div class="login-error">
                        ❌ <?php echo esc_html($login_error); ?>
                    </div>
                <?php endif; ?>
                
                <form method="post">
                    <div class="form-group">
                        <label for="log">Nom d'utilisateur</label>
                        <input type="text" id="log" name="log" class="form-input" required 
                               value="<?php echo isset($_POST['log']) ? esc_attr($_POST['log']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="pwd">Mot de passe</label>
                        <input type="password" id="pwd" name="pwd" class="form-input" required>
                    </div>
                    
                    <div class="remember-me">
                        <input type="checkbox" id="rememberme" name="rememberme" value="forever">
                        <label for="rememberme">Se souvenir de moi</label>
                    </div>
                    
                    <button type="submit" class="login-btn">🔓 Se connecter</button>
                </form>
                
                <div style="text-align: center; margin-top: 20px; color: #666; font-size: 14px;">
                    <p>💡 Contactez un administrateur si vous n'avez pas d'accès</p>
                </div>
            </div>
            
            <?php wp_footer(); ?>
        </body>
        </html>
        <?php
    }
    
    /**
     * Afficher la page d'accès refusé
     */
    private function display_scanner_access_denied() {
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Accès refusé - Scanner</title>
            <?php wp_head(); ?>
            <style>
                body { 
                    font-family: Arial, sans-serif; 
                    margin: 0; 
                    padding: 20px; 
                    background: #f5f5f5;
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                .access-denied-container { 
                    max-width: 500px; 
                    width: 100%;
                    background: white; 
                    padding: 40px; 
                    border-radius: 12px; 
                    box-shadow: 0 4px 20px rgba(0,0,0,0.1);
                    text-align: center;
                }
                .access-denied-header h1 {
                    color: #d63384;
                    font-size: 32px;
                    margin-bottom: 20px;
                }
                .user-info {
                    background: #f8f9fa;
                    padding: 20px;
                    border-radius: 8px;
                    margin: 20px 0;
                }
                .logout-btn {
                    background: #6c757d;
                    color: white;
                    padding: 12px 24px;
                    border: none;
                    border-radius: 6px;
                    text-decoration: none;
                    display: inline-block;
                    margin-top: 20px;
                }
                .contact-admin {
                    background: #e3f2fd;
                    padding: 20px;
                    border-radius: 8px;
                    margin-top: 20px;
                }
            </style>
        </head>
        <body>
            <div class="access-denied-container">
                <div class="access-denied-header">
                    <h1>🚫 Accès Refusé</h1>
                    <p>Vous n'avez pas les permissions pour accéder au scanner QR.</p>
                </div>
                
                <div class="user-info">
                    <h3>👤 Utilisateur connecté</h3>
                    <p><strong><?php echo wp_get_current_user()->display_name; ?></strong></p>
                    <p>Email: <?php echo wp_get_current_user()->user_email; ?></p>
                    <p>Rôle: <?php echo implode(', ', wp_get_current_user()->roles); ?></p>
                </div>
                
                <div class="contact-admin">
                    <h4>💡 Pour obtenir l'accès</h4>
                    <p>Contactez un administrateur pour qu'il vous assigne le rôle <strong>"QR Scanner"</strong>.</p>
                </div>
                
                <a href="<?php echo wp_logout_url($_SERVER['REQUEST_URI']); ?>" class="logout-btn">
                    🔐 Se déconnecter et changer d'utilisateur
                </a>
            </div>
            
            <?php wp_footer(); ?>
        </body>
        </html>
        <?php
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
            // Rechercher le participant par code QR
            $participant = $database->get_row(
                "SELECT * FROM {$database->get_table_name('participants')} WHERE qr_code = %s",
                [$qr_code]
            );
            if (!$participant) {
                wp_send_json_error('Participant non trouvé');
                return;
            }
            // Calculer les informations de quota
            $scans = $database->get_results(
                "SELECT * FROM {$database->get_table_name('scans')} WHERE participant_id = %d",
                [$participant->id]
            );
            $used_quota = array_sum(array_column($scans, 'guests_count'));
            $remaining_quota = max(0, $participant->guest_quota - $used_quota);
            // Ajouter les informations de quota calculées à l'objet participant
            $participant->used_quota = $used_quota;
            $participant->remaining_quota = $remaining_quota;
            $participant->total_quota = (int)$participant->guest_quota;
            $quota_info = [
                'total_quota' => (int)$participant->guest_quota,
                'used_quota' => $used_quota,
                'remaining_quota' => $remaining_quota
            ];
            wp_send_json_success([
                'action' => 'show_buttons',
                'message' => 'Participant trouvé',
                'participant' => $participant,
                'quota_info' => $quota_info
            ]);
        } catch (Exception $e) {
            error_log('QR Kermesse AJAX process_scan error: ' . $e->getMessage());
            wp_send_json_error('Erreur lors du traitement: ' . $e->getMessage());
        }
    }
    
    /**
     * Traiter le décompte d'invités AJAX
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
        $guests_count = (int)($_POST['guests_count'] ?? 0);
        if (empty($qr_code) || $guests_count <= 0) {
            wp_send_json_error('Paramètres invalides');
            return;
        }
        try {
            $database = QR_Kermesse_Database::get_instance();
            // Récupérer le participant
            $participant = $database->get_row(
                "SELECT * FROM {$database->get_table_name('participants')} WHERE qr_code = %s",
                [$qr_code]
            );
            if (!$participant) {
                wp_send_json_error('Participant non trouvé');
                return;
            }
            // Vérifier le quota disponible
            $scans = $database->get_results(
                "SELECT * FROM {$database->get_table_name('scans')} WHERE participant_id = %d",
                [$participant->id]
            );
            $used_quota = array_sum(array_column($scans, 'guests_count'));
            $remaining_quota = max(0, $participant->guest_quota - $used_quota);
            if ($guests_count > $remaining_quota) {
                wp_send_json_error("Quota insuffisant. Restant: {$remaining_quota}");
                return;
            }
            // Enregistrer le scan
            $scan_data = [
                'participant_id' => $participant->id,
                'scanned_at' => current_time('mysql'),
                'scanned_by' => get_current_user_id(),
                'guests_count' => $guests_count,
                'scan_type' => 'deduct'
            ];
            $scan_id = $database->insert('scans', $scan_data);
            if (!$scan_id) {

                wp_send_json_error('Erreur lors de l\'enregistrement du scan');
                return;
            }
            // Recalculer les quotas
            $new_used_quota = $used_quota + $guests_count;
            $new_remaining_quota = max(0, $participant->guest_quota - $new_used_quota);
            // Ajouter les informations de quota calculées à l'objet participant
           
            $participant->used_quota = $new_used_quota;
            $participant->remaining_quota = $new_remaining_quota;
            $participant->total_quota = (int)$participant->guest_quota;
            wp_send_json_success([
                'message' => "Décompte effectué: {$guests_count} invité(s)",
                'participant' => $participant,
                'scan_details' => [
                    'total_quota' => (int)$participant->guest_quota,
                    'used_quota' => $new_used_quota,
                    'remaining_quota' => $new_remaining_quota
                ]
            ]);
        } catch (Exception $e) {
            error_log('QR Kermesse AJAX deduct_guests error: ' . $e->getMessage());
            wp_send_json_error('Erreur lors du décompte: ' . $e->getMessage());
        }
    }
    
    /**
     * Recherche AJAX de participants (nom, email ou QR)
     */
    public function ajax_search_participants() {
        error_log('QR Kermesse: Début ajax_search_participants');
        error_log('QR Kermesse: POST = ' . print_r($_POST, true));
        // Vérification de sécurité
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'qr_kermesse_scan')) {
            error_log('QR Kermesse: Nonce invalide');
            wp_send_json_error('Nonce invalide');
            return;
        }
        // Vérifier les permissions
        if (!is_user_logged_in() || (!current_user_can('manage_options') && !current_user_can('qr_kermesse_scan') && !in_array('qr_scanner', wp_get_current_user()->roles))) {
            error_log('QR Kermesse: Permissions insuffisantes');
            wp_send_json_error('Permissions insuffisantes');
            return;
        }
        $search = sanitize_text_field($_POST['search'] ?? '');
        if (strlen($search) < 2) {
            error_log('QR Kermesse: Recherche trop courte');
            wp_send_json_success(['results' => []]);
            return;
        }
        global $wpdb;
        $database = QR_Kermesse_Database::get_instance();
        $participants_table = $database->get_table_name('participants');
        $events_table = $database->get_table_name('events');
        
        // Recherche partielle sur nom, email, qr_code (insensible à la casse)
        // FILTRÉ PAR ÉVÉNEMENT ACTIF pour éviter les doublons
        $like = '%' . $wpdb->esc_like($search) . '%';
        
        // Chercher UNIQUEMENT dans les événements actifs (pas de fallback)
        // SANS GROUP BY pour afficher TOUS les participants (même email sur événements différents)
        $query = $wpdb->prepare(
            "SELECT p.id, p.name, p.email, p.qr_code, p.guest_quota, p.event_id, e.name as event_name, e.status as event_status
             FROM $participants_table p
             JOIN $events_table e ON p.event_id = e.id
             WHERE (p.name LIKE %s OR p.email LIKE %s OR p.qr_code LIKE %s)
               AND e.status = 'active'
             ORDER BY e.id DESC, p.name ASC
             LIMIT 20",
            $like, $like, $like
        );
        $results = $wpdb->get_results($query);
        
 // Si aucun événement actif → retourne tableau vide (pas de fallback)
        // Pour chaque participant, calculer le quota utilisé/restant
        $database = QR_Kermesse_Database::get_instance();
        foreach ($results as &$participant) {
            $scans = $database->get_results(
                "SELECT guests_count FROM {$database->get_table_name('scans')} WHERE participant_id = %d",
                [$participant->id]
            );
            $used_quota = array_sum(array_column($scans, 'guests_count'));
            $participant->used_quota = $used_quota;
            $participant->remaining_quota = max(0, $participant->guest_quota - $used_quota);
        }
        error_log('QR Kermesse: Résultats trouvés = ' . count($results));
        wp_send_json_success(['results' => $results]);
    }
    
    /**
     * Auto-inscription des parents via code d'invitation
     * URL : ?inscription_kermesse=CODE (GET = formulaire, POST = traitement)
     */
    public function handle_self_registration() {
        if (!$this->database) {
            wp_die('Service momentanément indisponible. Veuillez réessayer plus tard.');
        }
        
        // Protection anti-abus : 5 tentatives / 10 minutes par IP
        if (!QR_Kermesse_Security::get_instance()->rate_limit('self_register', 5, 600)) {
            wp_die('Trop de tentatives. Veuillez patienter quelques minutes avant de réessayer.');
        }
        
        $code_input = strtoupper(sanitize_text_field($_GET['inscription_kermesse'] ?? ''));
        if (empty($code_input)) {
            wp_die('Code d\'inscription manquant.');
        }
        
        // POST : traitement de l'inscription
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['family_submit'])) {
            $this->process_family_registration($code_input);
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscription_submit'])) {
            $this->process_self_registration($code_input);
            exit;
        }
        
        // GET : affichage du formulaire (formulaire dossier famille par défaut,
        // ancien formulaire simple conservé via &simple=1)
        $code_row = $this->get_registration_code($code_input);
        if (!$code_row) {
            wp_die('Code d\'inscription inconnu ou invalide. Veuillez vérifier le code communiqué par l\'école.');
        }
        
        $event = $this->get_event_for_registration($code_row);
        if (!$event || !$this->is_event_open_for_registration($event)) {
            wp_die('Les inscriptions ne sont pas ouvertes pour cet événement.');
        }
        
        // Le réglage de l'événement décide du type de formulaire (défaut : dossier famille).
        // &simple=1 force le formulaire simple (régréssez le mode dans l'événement pour changer le lien partagé).
        $mode = !empty($event->inscription_mode) && $event->inscription_mode === 'simple' ? 'simple' : 'family';
        if (isset($_GET['simple'])) {
            $mode = 'simple';
        }
        if ($mode === 'simple') {
            $this->display_self_registration_form($code_row, $event);
        } else {
            $this->display_family_registration_form($code_row, $event);
        }
        exit;
    }
    
    /**
     * Récupérer un code d'inscription valide (actif, non expiré, non épuisé)
     */
    private function get_registration_code($code) {
        return $this->database->get_row(
            "SELECT * FROM {$this->database->get_table_name('registration_codes')}
             WHERE UPPER(code) = %s AND active = 1
             AND (expires_at IS NULL OR expires_at > NOW())
             AND used_count < max_uses",
            [$code]
        );
    }
    
    /**
     * Récupérer l'événement lié à un code d'inscription
     */
    private function get_event_for_registration($code_row) {
        return $this->database->get_row(
            "SELECT * FROM {$this->database->get_table_name('events')} WHERE id = %d",
            [$code_row->event_id]
        );
    }
    
    /**
     * Vérifier que l'événement accepte l'auto-inscription
     */
    private function is_event_open_for_registration($event) {
        if (!$event) {
            return false;
        }
        // Événement actif (date de fin non passée)
        if (strtotime($event->date_end) < time()) {
            return false;
        }
        // Auto-inscription activée
        if (empty($event->auto_inscription)) {
            return false;
        }
        // Date limite d'inscription non dépassée
        if (!empty($event->inscription_deadline) && strtotime($event->inscription_deadline) < time()) {
            return false;
        }
        return true;
    }
    
    /**
     * Traiter la soumission du formulaire d'auto-inscription
     */
    private function process_self_registration($code_input) {
        // Honeypot : les bots remplissent le champ caché
        if (!empty($_POST['website_url'])) {
            wp_die('Une erreur est survenue. Veuillez réessayer.');
        }
        
        // Token de formulaire à usage unique (15 min)
        $form_token = sanitize_text_field($_POST['form_token'] ?? '');
        $token_key = 'qrk_reg_token_' . $form_token;
        if (empty($form_token) || !get_transient($token_key)) {
            wp_die('Formulaire expiré. Veuillez recharger la page et réessayer.');
        }
        delete_transient($token_key); // usage unique
        
        // Le code doit toujours être valide au moment de la soumission
        $code_row = $this->get_registration_code($code_input);
        if (!$code_row) {
            wp_die('Ce code d\'inscription n\'est plus utilisable (invalide, expiré ou épuisé).');
        }
        
        $event = $this->get_event_for_registration($code_row);
        if (!$this->is_event_open_for_registration($event)) {
            wp_die('Les inscriptions ne sont pas ouvertes (ou plus ouvertes) pour cet événement.');
        }
        
        // Champs du formulaire
        $first_name = sanitize_text_field($_POST['child_first_name'] ?? '');
        $last_name = sanitize_text_field($_POST['child_last_name'] ?? '');
        $class_name = sanitize_text_field($_POST['class_name'] ?? '');
        $guests = max(0, min(10, intval($_POST['guests'] ?? 0)));
        $email = sanitize_email($_POST['email'] ?? '');
        $email_confirm = sanitize_email($_POST['email_confirm'] ?? '');
        $consent = isset($_POST['rgpd_consent']);
        
        if ($first_name === '' || $last_name === '') {
            wp_die('Le prénom et le nom de l\'enfant sont obligatoires.');
        }
        if (mb_strlen($class_name) > 50) {
            $class_name = mb_substr($class_name, 0, 50);
        }
        if (!$email || !is_email($email)) {
            wp_die('Veuillez saisir une adresse email valide.');
        }
        if (strtolower($email) !== strtolower($email_confirm)) {
            wp_die('Les deux adresses email ne correspondent pas.');
        }
        if (!$consent) {
            wp_die('Le consentement pour le traitement des données est obligatoire.');
        }
        
        // Email unique sur l'événement (pas de levée d'unicité SQL)
        $existing = $this->database->get_var(
            "SELECT id FROM {$this->database->get_table_name('participants')} WHERE event_id = %d AND email = %s",
            [$code_row->event_id, $email]
        );
        if ($existing) {
            wp_die('Un accès existe déjà avec cet email — utilisez le lien de modification reçu par email.');
        }
        
        // Incrément atomique du compteur du code (protection contre les courses)
        $affected = $this->database->update_with_count_guard(
            'registration_codes',
            'used_count',
            'id = %d AND used_count < max_uses AND active = 1',
            [$code_row->id]
        );
        if ($affected <= 0) {
            wp_die('Ce code d\'inscription n\'est plus utilisable (invalide, expiré ou épuisé).');
        }
        
        // Création du participant
        $security = QR_Kermesse_Security::get_instance();
        $participant_data = [
            'event_id' => intval($code_row->event_id),
            'name' => $last_name,
            'first_name' => $first_name,
            'email' => $email,
            'school' => $code_row->label,
            'class_name' => $class_name,
            'status' => 'registered',
            'guest_quota' => $guests,
            'qr_code' => $security->generate_unique_qr_code('QRK', 10),
            'modification_token' => $security->generate_secure_token(32),
            'token_expires_at' => date('Y-m-d H:i:s', strtotime('+1 year')),
            'source' => 'self',
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql')
        ];
        
        $participant_id = $this->database->insert('participants', $participant_data);
        if (!$participant_id) {
            error_log('QR Kermesse: Échec insertion auto-inscription - ' . $this->database->get_last_error());
            wp_die('Une erreur est survenue lors de l\'enregistrement. Veuillez contacter l\'organisateur.');
        }
        
        // Envoi de l'email de bienvenue avec QR code
        $email_sent = false;
        if (class_exists('QR_Kermesse_Email')) {
            try {
                $result = QR_Kermesse_Email::get_instance()->send_qr_code_email($participant_id);
                $email_sent = !empty($result['success']);
            } catch (Exception $e) {
                error_log('QR Kermesse: Exception envoi email auto-inscription - ' . $e->getMessage());
            }
        }
        
        $this->display_self_registration_confirmation($participant_data, $event, $guests, $email_sent);
    }
    
    /**
     * Afficher le formulaire d'auto-inscription
     */
    private function display_self_registration_form($code_row, $event) {
        $form_token = wp_generate_password(20, false, false);
        set_transient('qrk_reg_token_' . $form_token, 1, 15 * MINUTE_IN_SECONDS);
        $self_url = esc_url(add_query_arg('inscription_kermesse', $code_row->code, home_url('/')));
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Inscription - <?php echo esc_html($event->name); ?></title>
            <style>
                * { box-sizing: border-box; margin: 0; padding: 0; }
                body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
                       background: #f0f2f5; color: #333; line-height: 1.6; padding: 20px; }
                .container { max-width: 560px; margin: 0 auto; background: #fff; border-radius: 10px;
                             box-shadow: 0 2px 12px rgba(0,0,0,0.08); padding: 30px; }
                h1 { font-size: 1.4em; margin-bottom: 5px; color: #222; }
                .event-name { color: #0073aa; font-weight: 600; margin-bottom: 20px; }
                .form-group { margin-bottom: 16px; }
                label { display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.95em; }
                input[type=text], input[type=email], input[type=number] {
                    width: 100%; padding: 10px 12px; border: 1px solid #ccd0d4; border-radius: 5px; font-size: 15px; }
                input:focus { outline: none; border-color: #0073aa; box-shadow: 0 0 0 2px rgba(0,115,170,0.15); }
                .btn { display: inline-block; background: #0073aa; color: #fff; border: none; padding: 12px 24px;
                       border-radius: 5px; font-size: 16px; font-weight: 600; cursor: pointer; width: 100%; }
                .btn:hover { background: #005e8d; }
                .hp-field { position: absolute; left: -9999px; height: 0; overflow: hidden; }
                .rgpd-box { background: #f6f8fa; border-left: 4px solid #0073aa; padding: 12px 15px;
                            margin: 18px 0; font-size: 0.88em; color: #555; border-radius: 0 5px 5px 0; }
                .code-display { font-size: 0.9em; color: #777; margin-bottom: 20px; }
                @media (max-width: 480px) { .container { padding: 20px; } }
            </style>
        </head>
        <body>
            <div class="container">
                <h1>Inscription à la kermesse</h1>
                <p class="event-name"><?php echo esc_html($event->name); ?></p>
                <p class="code-display">Code d'inscription : <strong><?php echo esc_html($code_row->code); ?></strong><?php if ($code_row->label): ?> — <?php echo esc_html($code_row->label); ?><?php endif; ?></p>
                
                <form method="post" action="<?php echo esc_url($self_url); ?>">
                    <input type="hidden" name="form_token" value="<?php echo esc_attr($form_token); ?>">
                    
                    <div class="form-group">
                        <label for="child-first-name">Prénom de l'enfant</label>
                        <input type="text" id="child-first-name" name="child_first_name" required maxlength="100">
                    </div>
                    <div class="form-group">
                        <label for="child-last-name">Nom de l'enfant</label>
                        <input type="text" id="child-last-name" name="child_last_name" required maxlength="100">
                    </div>
                    <div class="form-group">
                        <label for="class-name">Classe</label>
                        <input type="text" id="class-name" name="class_name" maxlength="50" placeholder="Ex : CE2 A">
                    </div>
                    <div class="form-group">
                        <label for="guests">Nombre d'invités (0 à 10)</label>
                        <input type="number" id="guests" name="guests" value="0" min="0" max="10">
                    </div>
                    <div class="form-group">
                        <label for="email">Votre adresse email</label>
                        <input type="email" id="email" name="email" required>
                    </div>
                    <div class="form-group">
                        <label for="email-confirm">Confirmez votre adresse email</label>
                        <input type="email" id="email-confirm" name="email_confirm" required>
                    </div>
                    
                    <div class="rgpd-box">
                        <label style="font-weight:400;">
                            <input type="checkbox" name="rgpd_consent" value="1" required>
                            J'accepte que les informations saisies (nom et prénom de l'enfant, classe, adresse email,
                            nombre d'invités) soient utilisées uniquement pour la gestion de l'accès à la kermesse.
                        </label>
                        <p style="margin-top:8px;">Vous pouvez demander la suppression de vos données à tout moment
                        auprès de l'organisateur : <?php echo esc_html(get_bloginfo('admin_email')); ?>.</p>
                    </div>
                    
                    <div class="hp-field" aria-hidden="true">
                        <label>Ne pas remplir ce champ</label>
                        <input type="text" name="website_url" tabindex="-1" autocomplete="off">
                    </div>
                    
                    <button type="submit" name="inscription_submit" value="1" class="btn">Valider l'inscription</button>
                </form>
            </div>
        </body>
        </html>
        <?php
    }
    
    /**
     * Afficher la page de confirmation d'auto-inscription
     */
    private function display_self_registration_confirmation($participant_data, $event, $guests, $email_sent) {
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Inscription confirmée - <?php echo esc_html($event->name); ?></title>
            <style>
                * { box-sizing: border-box; margin: 0; padding: 0; }
                body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
                       background: #f0f2f5; color: #333; line-height: 1.6; padding: 20px; }
                .container { max-width: 560px; margin: 0 auto; background: #fff; border-radius: 10px;
                             box-shadow: 0 2px 12px rgba(0,0,0,0.08); padding: 30px; }
                h1 { font-size: 1.4em; margin-bottom: 15px; color: #00a32a; }
                .recap { background: #f6f8fa; border-radius: 6px; padding: 15px 18px; margin-bottom: 18px; }
                .recap p { margin: 4px 0; }
                .note { font-size: 0.92em; color: #555; }
                .warning { background: #fff3cd; border-left: 4px solid #dba617; padding: 12px 15px;
                           margin-top: 15px; font-size: 0.92em; color: #664d03; border-radius: 0 5px 5px 0; }
                @media (max-width: 480px) { .container { padding: 20px; } }
            </style>
        </head>
        <body>
            <div class="container">
                <h1>✔ Inscription enregistrée</h1>
                <div class="recap">
                    <p><strong>Enfant :</strong> <?php echo esc_html($participant_data['first_name'] . ' ' . $participant_data['name']); ?></p>
                    <p><strong>Événement :</strong> <?php echo esc_html($event->name); ?></p>
                    <?php if (!empty($participant_data['school'])): ?>
                        <p><strong>École :</strong> <?php echo esc_html($participant_data['school']); ?></p>
                    <?php endif; ?>
                    <p><strong>Invités :</strong> <?php echo esc_html($guests); ?></p>
                </div>
                <?php if ($email_sent): ?>
                    <p class="note">Votre QR code d'entrée vient de vous être envoyé par email.
                    Vérifiez vos emails (et votre dossier de courriers indésirables).
                    Conservez ce message : il contient le lien permettant de modifier vos informations.</p>
                <?php else: ?>
                    <p class="note">Votre inscription est enregistrée, mais l'envoi de l'email a échoué.
                    Veuillez contacter l'organisateur pour recevoir votre QR code d'entrée.</p>
                    <div class="warning">Contact : <?php echo esc_html(get_bloginfo('admin_email')); ?></div>
                <?php endif; ?>
            </div>
        </body>
        </html>
        <?php
    }
    
    /**
     * Afficher le formulaire d'auto-inscription FAMILLE
     * (adulte titulaire + conjoint optionnel + 1..N enfants + validation admin)
     */
    private function display_family_registration_form($code_row, $event) {
        $form_token = wp_generate_password(20, false, false);
        set_transient('qrk_reg_token_' . $form_token, 1, 15 * MINUTE_IN_SECONDS);
        $self_url = esc_url(add_query_arg('inscription_kermesse', $code_row->code, home_url('/')));
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Inscription famille - <?php echo esc_html($event->name); ?></title>
            <style>
                * { box-sizing: border-box; margin: 0; padding: 0; }
                body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
                       background: #f0f2f5; color: #333; line-height: 1.6; padding: 20px; }
                .container { max-width: 580px; margin: 0 auto; background: #fff; border-radius: 10px;
                             box-shadow: 0 2px 12px rgba(0,0,0,0.08); padding: 30px; }
                h1 { font-size: 1.4em; margin-bottom: 5px; color: #222; }
                h3 { font-size: 1.05em; margin: 22px 0 10px 0; color: #0073aa; }
                .event-name { color: #0073aa; font-weight: 600; margin-bottom: 20px; }
                .form-group { margin-bottom: 16px; }
                label { display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.95em; }
                input[type=text], input[type=email], input[type=number] {
                    width: 100%; padding: 10px 12px; border: 1px solid #ccd0d4; border-radius: 5px; font-size: 15px; }
                input:focus { outline: none; border-color: #0073aa; box-shadow: 0 0 0 2px rgba(0,115,170,0.15); }
                .two-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
                .child-row { display: grid; grid-template-columns: 1fr 1fr 1fr auto; gap: 8px; margin-bottom: 10px; align-items: end; }
                .child-row button { background: #d63638; color: #fff; border: none; padding: 9px 12px; border-radius: 5px; cursor: pointer; }
                .btn { display: inline-block; background: #0073aa; color: #fff; border: none; padding: 12px 24px;
                       border-radius: 5px; font-size: 16px; font-weight: 600; cursor: pointer; width: 100%; }
                .btn:hover { background: #005e8d; }
                .btn-secondary { background: #f0f0f1; color: #2271b1; border: 1px solid #2271b1; padding: 8px 14px;
                                 border-radius: 5px; cursor: pointer; margin-bottom: 16px; }
                .hp-field { position: absolute; left: -9999px; height: 0; overflow: hidden; }
                .rgpd-box { background: #f6f8fa; border-left: 4px solid #0073aa; padding: 12px 15px;
                            margin: 18px 0; font-size: 0.88em; color: #555; border-radius: 0 5px 5px 0; }
                .code-display { font-size: 0.9em; color: #777; margin-bottom: 20px; }
                .note-validation { background: #fff3cd; border-left: 4px solid #dba617; padding: 10px 14px;
                                   font-size: 0.88em; color: #664d03; border-radius: 0 5px 5px 0; margin-bottom: 18px; }
                .guest-row { display: grid; grid-template-columns: 1fr 1fr auto; gap: 8px; margin-bottom: 10px; align-items: end; }
                .guest-row button { background: #d63638; color: #fff; border: none; padding: 9px 12px; border-radius: 5px; cursor: pointer; }
                @media (max-width: 480px) { .container { padding: 20px; } .child-row { grid-template-columns: 1fr 1fr; } .guest-row { grid-template-columns: 1fr 1fr; } }
            </style>
        </head>
        <body>
            <div class="container">
                <h1>Inscription à la kermesse</h1>
                <p class="event-name"><?php echo esc_html($event->name); ?></p>
                <p class="code-display">Code d'inscription : <strong><?php echo esc_html($code_row->code); ?></strong><?php if ($code_row->label): ?> — <?php echo esc_html($code_row->label); ?><?php endif; ?></p>
                <div class="note-validation">Votre dossier sera validé par l'organisateur. Vous recevrez votre QR code famille par email après validation.</div>
                
                <form method="post" action="<?php echo esc_url($self_url); ?>">
                    <input type="hidden" name="form_token" value="<?php echo esc_attr($form_token); ?>">
                    
                    <h3>Adulte 1 (titulaire du dossier)</h3>
                    <div class="two-cols">
                        <div class="form-group">
                            <label for="adult1-first-name">Prénom</label>
                            <input type="text" id="adult1-first-name" name="adult1_first_name" required maxlength="100">
                        </div>
                        <div class="form-group">
                            <label for="adult1-last-name">Nom</label>
                            <input type="text" id="adult1-last-name" name="adult1_last_name" required maxlength="100">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="email">Votre adresse email</label>
                        <input type="email" id="email" name="email" required>
                    </div>
                    <div class="form-group">
                        <label for="email-confirm">Confirmez votre adresse email</label>
                        <input type="email" id="email-confirm" name="email_confirm" required>
                    </div>
                    <?php if (!empty($event->family_guests_enabled)): ?>
                    <h3>Invités supplémentaires (facultatif)</h3>
                    <div id="guest-rows"></div>
                    <button type="button" class="btn-secondary" onclick="addGuestRow()">+ Ajouter un invité</button>
                    <p class="note" style="font-size:0.88em;color:#555;margin:-8px 0 16px 0;">L'adulte 1 se porte garant de chaque invité.</p>
                    <?php endif; ?>

                    <h3>Adulte 2 (optionnel)</h3>
                    <div class="two-cols">
                        <div class="form-group">
                            <label for="adult2-first-name">Prénom</label>
                            <input type="text" id="adult2-first-name" name="adult2_first_name" maxlength="100">
                        </div>
                        <div class="form-group">
                            <label for="adult2-last-name">Nom</label>
                            <input type="text" id="adult2-last-name" name="adult2_last_name" maxlength="100">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="adult2-email">Email de l'adulte 2 <span id="adult2-email-required" style="display:none;">(obligatoire si adulte 2 renseigné)</span></label>
                        <input type="email" id="adult2-email" name="adult2_email">
                    </div>
                    
                    <h3>Enfants</h3>
                    <div id="children-rows">
                        <div class="child-row">
                            <div><input type="text" name="child_first_name[]" maxlength="100" placeholder="Prénom" required></div>
                            <div><input type="text" name="child_last_name[]" maxlength="100" placeholder="Nom" required></div>
                            <div><input type="text" name="child_class_name[]" maxlength="50" placeholder="Classe (ex : CE2 A)"></div>
                            <div><button type="button" onclick="removeChildRow(this)">✖</button></div>
                        </div>
                    </div>
                    <button type="button" class="btn-secondary" onclick="addChildRow()">+ Ajouter un autre enfant</button>
                    
                    <div class="rgpd-box">
                        <label style="font-weight:400;">
                            <input type="checkbox" name="rgpd_consent" value="1" required>
                            J'accepte que les informations saisies (noms des adultes, des enfants et des invités, classes,
                            adresses email) soient utilisées uniquement pour la gestion de
                            l'accès à la kermesse.
                        </label>
                        <p style="margin-top:8px;">Vous pouvez demander la suppression de vos données à tout moment
                        auprès de l'organisateur : <?php echo esc_html(get_bloginfo('admin_email')); ?>.</p>
                    </div>
                    
                    <div class="hp-field" aria-hidden="true">
                        <label>Ne pas remplir ce champ</label>
                        <input type="text" name="website_url" tabindex="-1" autocomplete="off">
                    </div>
                    
                    <button type="submit" name="family_submit" value="1" class="btn">Envoyer ma demande d'inscription</button>
                </form>
            </div>
            <script>
            function addChildRow() {
                var rows = document.querySelectorAll('#children-rows .child-row');
                if (rows.length >= 10) { alert('Maximum 10 enfants.'); return; }
                var div = document.createElement('div');
                div.className = 'child-row';
                div.innerHTML = '<div><input type="text" name="child_first_name[]" maxlength="100" placeholder="Prénom"></div>' +
                    '<div><input type="text" name="child_last_name[]" maxlength="100" placeholder="Nom"></div>' +
                    '<div><input type="text" name="child_class_name[]" maxlength="50" placeholder="Classe"></div>' +
                    '<div><button type="button" onclick="removeChildRow(this)">✖</button></div>';
                document.getElementById('children-rows').appendChild(div);
            }
            function removeChildRow(btn) {
                var rows = document.querySelectorAll('#children-rows .child-row');
                if (rows.length <= 1) { alert('Au moins un enfant est requis.'); return; }
                btn.closest('.child-row').remove();
            }
            <?php if (!empty($event->family_guests_enabled)): ?>
            function addGuestRow() {
                var rows = document.querySelectorAll('#guest-rows .guest-row');
                if (rows.length >= 10) { alert('Maximum 10 invités.'); return; }
                var div = document.createElement('div');
                div.className = 'guest-row';
                div.innerHTML = '<div><input type="text" name="guest_first_name[]" maxlength="100" placeholder="Prénom de l\'invité"></div>' +
                    '<div><input type="text" name="guest_last_name[]" maxlength="100" placeholder="Nom de l\'invité"></div>' +
                    '<div><button type="button" onclick="removeGuestRow(this)">✖</button></div>';
                document.getElementById('guest-rows').appendChild(div);
            }
            function removeGuestRow(btn) {
                btn.closest('.guest-row').remove();
            }
            <?php endif; ?>
            </script>
        </body>
        </html>
        <?php
    }

    /**
     * Traiter la soumission du formulaire d'auto-inscription FAMILLE
     * Crée un dossier famille EN ATTENTE (aucun participant, aucun QR à ce stade)
     */
    private function process_family_registration($code_input) {
        // Honeypot : les bots remplissent le champ caché
        if (!empty($_POST['website_url'])) {
            wp_die('Une erreur est survenue. Veuillez réessayer.');
        }
        
        // Token de formulaire à usage unique (15 min)
        $form_token = sanitize_text_field($_POST['form_token'] ?? '');
        $token_key = 'qrk_reg_token_' . $form_token;
        if (empty($form_token) || !get_transient($token_key)) {
            wp_die('Formulaire expiré. Veuillez recharger la page et réessayer.');
        }
        delete_transient($token_key); // usage unique
        
        // Le code doit toujours être valide au moment de la soumission
        $code_row = $this->get_registration_code($code_input);
        if (!$code_row) {
            wp_die('Ce code d\'inscription n\'est plus utilisable (invalide, expiré ou épuisé).');
        }
        
        $event = $this->get_event_for_registration($code_row);
        if (!$this->is_event_open_for_registration($event)) {
            wp_die('Les inscriptions ne sont pas ouvertes (ou plus ouvertes) pour cet événement.');
        }
        
        // Champs du formulaire
        $adult1_first = sanitize_text_field($_POST['adult1_first_name'] ?? '');
        $adult1_last = sanitize_text_field($_POST['adult1_last_name'] ?? '');
        $adult2_first = sanitize_text_field($_POST['adult2_first_name'] ?? '');
        $adult2_last = sanitize_text_field($_POST['adult2_last_name'] ?? '');
        $adult2_email = sanitize_email($_POST['adult2_email'] ?? '');
        $email = sanitize_email($_POST['email'] ?? '');
        $email_confirm = sanitize_email($_POST['email_confirm'] ?? '');
        $consent = isset($_POST['rgpd_consent']);

        if ($adult1_first === '' || $adult1_last === '') {
            wp_die('Le prénom et le nom de l\'adulte 1 sont obligatoires.');
        }
        // L'adulte 2 n'est pris en compte que si prénom ET nom sont renseignés
        if ($adult2_first !== '' xor $adult2_last !== '') {
            wp_die('Pour l\'adulte 2, veuillez renseigner le prénom et le nom (ou laisser les deux vides).');
        }
        // Email adulte 2 : obligatoire si l'adulte 2 est renseigné, validé s'il est présent
        $adult2_email_raw = trim((string) ($_POST['adult2_email'] ?? ''));
        $adult2_email = sanitize_email($adult2_email_raw);
        if ($adult2_first !== '') {
            if ($adult2_email === '') {
                if ($adult2_email_raw !== '') {
                    wp_die('L\'adresse email de l\'adulte 2 n\'est pas valide.');
                }
                wp_die('Veuillez saisir l\'adresse email de l\'adulte 2.');
            }
            if (!is_email($adult2_email)) {
                wp_die('L\'adresse email de l\'adulte 2 n\'est pas valide.');
            }
        } else {
            $adult2_email = '';
        }
        if (!$email || !is_email($email)) {
            wp_die('Veuillez saisir une adresse email valide.');
        }
        if (strtolower($email) !== strtolower($email_confirm)) {
            wp_die('Les deux adresses email ne correspondent pas.');
        }
        if (!$consent) {
            wp_die('Le consentement pour le traitement des données est obligatoire.');
        }

        // Invités nommés : uniquement si l'événement autorise l'option
        $guests_enabled = !empty($event->family_guests_enabled);
        $guest_first = array_map('sanitize_text_field', (array) ($_POST['guest_first_name'] ?? []));
        $guest_last = array_map('sanitize_text_field', (array) ($_POST['guest_last_name'] ?? []));
        $guests = [];
        $gcount = min(count($guest_first), count($guest_last));
        for ($i = 0; $i < $gcount; $i++) {
            if ($guest_first[$i] === '' && $guest_last[$i] === '') {
                continue; // ligne vide ignorée
            }
            if ($guest_first[$i] === '' || $guest_last[$i] === '') {
                wp_die('Chaque invité doit avoir un prénom et un nom.');
            }
            if (count($guests) >= 10) {
                wp_die('Maximum 10 invités par dossier famille.');
            }
            $guests[] = [
                'first_name' => $guest_first[$i],
                'last_name' => $guest_last[$i]
            ];
        }
        if (!$guests_enabled && count($guests) > 0) {
            wp_die('Les invités supplémentaires ne sont pas autorisés pour cet événement.');
        }
        
        // Enfants : au moins 1, maximum 10 (validé serveur), noms obligatoires
        $child_first = array_map('sanitize_text_field', (array) ($_POST['child_first_name'] ?? []));
        $child_last = array_map('sanitize_text_field', (array) ($_POST['child_last_name'] ?? []));
        $child_class = array_map('sanitize_text_field', (array) ($_POST['child_class_name'] ?? []));
        $children = [];
        $count = min(count($child_first), count($child_last));
        for ($i = 0; $i < $count; $i++) {
            if ($child_first[$i] === '' && $child_last[$i] === '') {
                continue; // ligne vide ignorée
            }
            if ($child_first[$i] === '' || $child_last[$i] === '') {
                wp_die('Chaque enfant doit avoir un prénom et un nom.');
            }
            if (count($children) >= 10) {
                wp_die('Maximum 10 enfants par dossier famille.');
            }
            $children[] = [
                'first_name' => $child_first[$i],
                'last_name' => $child_last[$i],
                'class_name' => mb_substr($child_class[$i] ?? '', 0, 50)
            ];
        }
        if (count($children) < 1) {
            wp_die('Le dossier famille doit comporter au moins un enfant.');
        }
        
        // Email unique SUR LES FAMILLES de l'événement
        $existing_family = $this->database->get_var(
            "SELECT id FROM {$this->database->get_table_name('families')} WHERE event_id = %d AND email = %s",
            [$code_row->event_id, $email]
        );
        if ($existing_family) {
            wp_die('Un dossier existe déjà avec cet email — utilisez le lien reçu par email.');
        }
        // Email également unique chez les participants de l'événement (contrainte UNIQUE en base)
        $existing_participant = $this->database->get_var(
            "SELECT id FROM {$this->database->get_table_name('participants')} WHERE event_id = %d AND email = %s",
            [$code_row->event_id, $email]
        );
        if ($existing_participant) {
            wp_die('Un accès existe déjà avec cet email pour cet événement — utilisez le lien de modification reçu par email.');
        }
        
        // Incrément atomique du compteur du code (protection contre les courses)
        $affected = $this->database->update_with_count_guard(
            'registration_codes',
            'used_count',
            'id = %d AND used_count < max_uses AND active = 1',
            [$code_row->id]
        );
        if ($affected <= 0) {
            wp_die('Ce code d\'inscription n\'est plus utilisable (invalide, expiré ou épuisé).');
        }
        
        // Création du dossier famille EN ATTENTE (PAS de participant, PAS de QR)
        $family_id = $this->database->insert('families', [
            'event_id' => intval($code_row->event_id),
            'code_id' => intval($code_row->id),
            'email' => $email,
            'adult1_first_name' => $adult1_first,
            'adult1_last_name' => $adult1_last,
            'adult2_first_name' => $adult2_first !== '' ? $adult2_first : null,
            'adult2_last_name' => $adult2_last !== '' ? $adult2_last : null,
            'adult2_email' => $adult2_email !== '' ? $adult2_email : null,
            'school' => $code_row->label,
            'status' => 'pending',
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql')
        ]);
        if (!$family_id) {
            error_log('QR Kermesse: Échec insertion dossier famille - ' . $this->database->get_last_error());
            wp_die('Une erreur est survenue lors de l\'enregistrement. Veuillez contacter l\'organisateur.');
        }

        foreach ($children as $child) {
            $this->database->insert('family_children', [
                'family_id' => $family_id,
                'first_name' => $child['first_name'],
                'last_name' => $child['last_name'],
                'class_name' => $child['class_name'],
                'created_at' => current_time('mysql')
            ]);
        }

        // Invités nommés du dossier (l'adulte 1 se porte garant)
        foreach ($guests as $guest) {
            $this->database->insert('family_guests', [
                'family_id' => $family_id,
                'first_name' => $guest['first_name'],
                'last_name' => $guest['last_name'],
                'created_at' => current_time('mysql')
            ]);
        }

        // Total = adultes (1 ou 2) + enfants + invités nommés
        $this->display_family_confirmation($event, $adult1_first, count($children), count($children) + ($adult2_first !== '' ? 2 : 1) + count($guests));
    }
    
    /**
     * Afficher la page de confirmation de demande d'inscription famille
     */
    private function display_family_confirmation($event, $adult1_first, $children_count, $total) {
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Demande enregistrée - <?php echo esc_html($event->name); ?></title>
            <style>
                * { box-sizing: border-box; margin: 0; padding: 0; }
                body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
                       background: #f0f2f5; color: #333; line-height: 1.6; padding: 20px; }
                .container { max-width: 560px; margin: 0 auto; background: #fff; border-radius: 10px;
                             box-shadow: 0 2px 12px rgba(0,0,0,0.08); padding: 30px; }
                h1 { font-size: 1.4em; margin-bottom: 15px; color: #00a32a; }
                .recap { background: #f6f8fa; border-radius: 6px; padding: 15px 18px; margin-bottom: 18px; }
                .recap p { margin: 4px 0; }
                .note { font-size: 0.92em; color: #555; }
                @media (max-width: 480px) { .container { padding: 20px; } }
            </style>
        </head>
        <body>
            <div class="container">
                <h1>✔ Votre demande est enregistrée</h1>
                <div class="recap">
                    <p><strong>Dossier famille de :</strong> <?php echo esc_html($adult1_first); ?></p>
                    <p><strong>Événement :</strong> <?php echo esc_html($event->name); ?></p>
                    <p><strong>Enfants inscrits :</strong> <?php echo esc_html($children_count); ?></p>
                    <p><strong>Total personnes :</strong> <?php echo esc_html($total); ?></p>
                </div>
                <p class="note">Votre demande est enregistrée. Elle sera validée par l'organisateur,
                vous recevrez votre QR code par email après validation.</p>
            </div>
        </body>
        </html>
        <?php
    }
}

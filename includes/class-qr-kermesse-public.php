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
        
        // Afficher le formulaire de modification
        $this->display_modification_form($participant);
        exit;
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
            "SELECT p.id, p.event_id, p.name, p.email, p.phone, p.status, p.guest_quota, p.qr_code, p.modification_token, p.token_expires_at, p.created_at, p.updated_at,
             e.name as event_name, e.allow_guests, e.require_approval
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
        
        // Étape 1 : Chercher uniquement dans les événements actifs
        // GROUP BY email pour éviter les doublons
        $query = $wpdb->prepare(
            "SELECT p.id, p.name, p.email, p.qr_code, p.guest_quota, p.event_id, e.name as event_name
             FROM $participants_table p
             JOIN $events_table e ON p.event_id = e.id
             WHERE (p.name LIKE %s OR p.email LIKE %s OR p.qr_code LIKE %s)
               AND e.status = 'active'
               AND e.date_start <= NOW()
               AND e.date_end >= NOW()
             GROUP BY p.email
             ORDER BY e.date_start DESC, p.name ASC
             LIMIT 10",
            $like, $like, $like
        );
        $results = $wpdb->get_results($query);
        
        // Étape 2 : Fallback - si aucun résultat actif, chercher dans l'événement le plus récent
        if (empty($results)) {
            $query = $wpdb->prepare(
                "SELECT p.id, p.name, p.email, p.qr_code, p.guest_quota, p.event_id, e.name as event_name
                 FROM $participants_table p
                 JOIN $events_table e ON p.event_id = e.id
                 WHERE (p.name LIKE %s OR p.email LIKE %s OR p.qr_code LIKE %s)
                 GROUP BY p.email
                 ORDER BY e.date_start DESC, p.name ASC
                 LIMIT 10",
                $like, $like, $like
            );
            $results = $wpdb->get_results($query);
        }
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
}

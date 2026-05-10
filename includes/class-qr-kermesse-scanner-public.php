<?php
/**
 * Classe pour la page scanner publique
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_Scanner_Public
 */
class QR_Kermesse_Scanner_Public {
    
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
        add_action('init', [$this, 'handle_scanner_requests'], 10);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scanner_scripts']);
        
        // AJAX pour le scan
        add_action('wp_ajax_qr_kermesse_scan_code', [$this, 'ajax_scan_code']);
        add_action('wp_ajax_nopriv_qr_kermesse_scan_code', [$this, 'ajax_scan_code']);
    }
    
    /**
     * Gérer les requêtes vers /scanner
     */
    public function handle_scanner_requests() {
        // Vérifier si c'est une requête pour la page scanner
        $request_uri = $_SERVER['REQUEST_URI'] ?? '';
        if (strpos($request_uri, '/scanner') === false) {
            return;
        }
        
        // Vérifier que l'utilisateur est connecté
        if (!is_user_logged_in()) {
            wp_redirect(wp_login_url('/scanner'));
            exit;
        }
        
        // Vérifier les permissions
        if (!current_user_can('qr_kermesse_scan')) {
            wp_die('Accès refusé. Vous devez avoir le rôle Scanner pour accéder à cette page.');
        }
        
        // Afficher la page scanner
        $this->display_scanner_page();
        exit;
    }
    
    /**
     * Charger les scripts et styles pour le scanner
     */
    public function enqueue_scanner_scripts() {
        $request_uri = $_SERVER['REQUEST_URI'] ?? '';
        if (strpos($request_uri, '/scanner') === false) {
            return;
        }
        
        wp_enqueue_script('jquery');
        wp_enqueue_script(
            'qr-scanner-public',
            QR_KERMESSE_URL . 'assets/js/scanner-public.js',
            ['jquery'],
            QR_KERMESSE_VERSION,
            true
        );
        
        wp_localize_script('qr-scanner-public', 'qrScannerAjax', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('qr_scanner_nonce'),
            'user_id' => get_current_user_id(),
            'user_name' => wp_get_current_user()->display_name
        ]);
        
        wp_enqueue_style(
            'qr-scanner-public',
            QR_KERMESSE_URL . 'assets/css/scanner-public.css',
            [],
            QR_KERMESSE_VERSION
        );
    }
    
    /**
     * Afficher la page scanner
     */
    private function display_scanner_page() {
        $current_user = wp_get_current_user();
        
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
            <title>Scanner QR - <?php bloginfo('name'); ?></title>
            
            <!-- Fonts et icônes -->
            <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
            <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
            
            <?php wp_head(); ?>
        </head>
        <body class="qr-scanner-body">
            
            <!-- Header -->
            <header class="scanner-header">
                <div class="scanner-header-content">
                    <div class="scanner-logo">
                        <i class="fas fa-qrcode"></i>
                        <span>Scanner QR</span>
                    </div>
                    <div class="scanner-user">
                        <i class="fas fa-user-circle"></i>
                        <span><?php echo esc_html($current_user->display_name); ?></span>
                        <a href="<?php echo wp_logout_url('/'); ?>" class="logout-btn">
                            <i class="fas fa-sign-out-alt"></i>
                        </a>
                    </div>
                </div>
            </header>
            
            <!-- Contenu principal -->
            <main class="scanner-main">
                
                <!-- Sélection événement -->
                <div class="scanner-section">
                    <h2><i class="fas fa-calendar-alt"></i> Sélectionner un événement</h2>
                    <select id="event-selector" class="scanner-select">
                        <option value="">Choisir un événement...</option>
                        <?php $this->render_events_options(); ?>
                    </select>
                </div>
                
                <!-- Scanner -->
                <div class="scanner-section" id="scanner-container" style="display: none;">
                    <h2><i class="fas fa-camera"></i> Scanner</h2>
                    
                    <!-- Scanner caméra -->
                    <div class="camera-container">
                        <video id="scanner-video" autoplay playsinline></video>
                        <canvas id="scanner-canvas" style="display: none;"></canvas>
                        <div class="scanner-overlay">
                            <div class="scanner-frame"></div>
                            <p>Placez le QR code dans le cadre</p>
                        </div>
                        <button id="toggle-camera" class="camera-toggle">
                            <i class="fas fa-camera"></i> Activer la caméra
                        </button>
                    </div>
                    
                    <!-- Scanner manuel -->
                    <div class="manual-scanner">
                        <h3><i class="fas fa-keyboard"></i> Saisie manuelle</h3>
                        <div class="manual-input-group">
                            <input type="text" id="manual-qr" placeholder="Entrez le code QR..." autocomplete="off">
                            <button id="manual-scan" class="btn-scan">
                                <i class="fas fa-search"></i> Scanner
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Résultats -->
                <div class="scanner-section" id="scan-results">
                    <h2><i class="fas fa-list"></i> Résultats</h2>
                    <div id="scan-output">
                        <div class="no-scans">
                            <i class="fas fa-qrcode"></i>
                            <p>Aucun scan effectué</p>
                        </div>
                    </div>
                </div>
                
                <!-- Résultat du scan -->
                <div class="scanner-section" id="scan-result-section" style="display:none;">
                    <div id="scan-quota-card" style="background:#eafaf1;border-radius:12px;padding:18px 0 10px 0;margin-bottom:18px;text-align:center;border:2px solid #2ecc71;">
                        <div style="font-size:1.1em;font-weight:bold;margin-bottom:8px;color:#21759b;">
                            <i class="fas fa-users"></i> Nombre de places à décompter
                        </div>
                        <div id="quota-to-decrement" style="font-size:2em;font-weight:bold;color:#16a34a;border:2px solid #16a34a;display:inline-block;padding:4px 22px;border-radius:8px;background:#fff;">1</div>
                    </div>
                    <div id="scan-participant-card" style="background:#eaf1fb;border-radius:12px;padding:18px 18px 10px 18px;margin-bottom:0;text-align:left;border:2px solid #21759b;">
                        <div class="scan-info">
                            <h3 style="margin-top:0;"><i class="fas fa-user"></i> Informations participant</h3>
                            <div id="participant-info">
                                <!-- Rempli dynamiquement par JS -->
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Statistiques rapides -->
                <div class="scanner-section" id="quick-stats" style="display: none;">
                    <h2><i class="fas fa-chart-bar"></i> Statistiques</h2>
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-number" id="total-scans">0</div>
                            <div class="stat-label">Scans total</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number" id="valid-scans">0</div>
                            <div class="stat-label">Valides</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number" id="invalid-scans">0</div>
                            <div class="stat-label">Invalides</div>
                        </div>
                    </div>
                </div>
                
            </main>
            
            <!-- Footer -->
            <footer class="scanner-footer">
                <p>&copy; <?php echo date('Y'); ?> - <?php bloginfo('name'); ?> - Scanner QR Kermesse</p>
            </footer>
            
            <?php wp_footer(); ?>
        </body>
        </html>
        <?php
    }
    
    /**
     * Rendre les options des événements
     */
    private function render_events_options() {
        if (!$this->database) {
            return;
        }
        
        $events = $this->database->get_results(
            "SELECT id, name, date_start, date_end, status 
             FROM {$this->database->get_table_name('events')} 
             WHERE status IN ('active', 'draft') 
             ORDER BY date_start DESC"
        );
        
        foreach ($events as $event) {
            $status_label = $event->status === 'active' ? ' (Actif)' : ' (Brouillon)';
            $date_label = date('d/m/Y', strtotime($event->date_start));
            
            echo '<option value="' . esc_attr($event->id) . '">';
            echo esc_html($event->name . ' - ' . $date_label . $status_label);
            echo '</option>';
        }
    }
    
    /**
     * AJAX - Scanner un code QR
     */
    public function ajax_scan_code() {
        check_ajax_referer('qr_scanner_nonce', 'nonce');
        
        if (!current_user_can('qr_kermesse_scan')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        
        $qr_code = sanitize_text_field($_POST['qr_code'] ?? '');
        $event_id = intval($_POST['event_id'] ?? 0);
        $scanner_user_id = get_current_user_id();
        
        if (empty($qr_code)) {
            wp_send_json_error('QR code manquant');
        }
        
        // Rechercher le participant - PRIORITÉ ÉVÉNEMENT ACTIF (ignore event_id si événement actif trouvé)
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
        
        // Fallback 1 : Si event_id fourni et pas d'événement actif, utiliser event_id
        if (!$participant && $event_id) {
            $participant = $this->database->get_row(
                "SELECT p.*, e.name as event_name, e.allow_guests 
                 FROM {$this->database->get_table_name('participants')} p
                 JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
                 WHERE p.qr_code = %s AND p.event_id = %d",
                [$qr_code, $event_id]
            );
        }
        
        // Fallback 2 : Si toujours rien, prendre l'événement le plus récent
        if (!$participant) {
            $participant = $this->database->get_row(
                "SELECT p.*, e.name as event_name, e.allow_guests 
                 FROM {$this->database->get_table_name('participants')} p
                 JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
                 WHERE p.qr_code = %s
                 ORDER BY e.date_start DESC
                 LIMIT 1",
                [$qr_code]
            );
        }
        
        if (!$participant) {
            wp_send_json_error('QR code invalide ou non trouvé pour cet événement');
        }
        
        // Vérifier le statut
        if ($participant->status === 'checked_in') {
            wp_send_json_error('Participant déjà enregistré comme présent');
        }
        
        if ($participant->status === 'cancelled') {
            wp_send_json_error('Participation annulée');
        }
        
        // Enregistrer la présence
        $result = $this->database->update(
            'participants',
            [
                'status' => 'checked_in',
                'checked_in_at' => current_time('mysql'),
                'updated_at' => current_time('mysql')
            ],
            ['id' => $participant->id]
        );
        
        if ($result !== false) {
            // Enregistrer le scan dans l'historique
            $this->database->insert('scans', [
                'participant_id' => $participant->id,
                'event_id' => $event_id,
                'scanner_user_id' => $scanner_user_id,
                'scanned_at' => current_time('mysql'),
                'qr_code' => $qr_code,
                'status' => 'valid'
            ]);
            
            wp_send_json_success([
                'message' => 'Scan réussi !',
                'participant' => [
                    'name' => $participant->name,
                    'email' => $participant->email,
                    'guest_quota' => $participant->guest_quota,
                    'event_name' => $participant->event_name
                ],
                'scan_time' => current_time('H:i:s')
            ]);
        } else {
            wp_send_json_error('Erreur lors de l\'enregistrement');
        }
    }
}

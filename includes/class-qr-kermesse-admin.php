<?php
/**
 * Classe d'administration
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_Admin
 */
class QR_Kermesse_Admin {
    
    private static $instance = null;
    private $database;
    private $security;
    
    private function __construct() {
        // Charger les dépendances de façon sécurisée
        if (class_exists('QR_Kermesse_Database')) {
            $this->database = QR_Kermesse_Database::get_instance();
        }
        
        if (class_exists('QR_Kermesse_Security')) {
            $this->security = QR_Kermesse_Security::get_instance();
        }
        
        // Initialiser l'administration
        $this->init();
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Initialisation de l'administration
     */
    public function init() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'handle_admin_actions']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        
        // Actions AJAX
        add_action('wp_ajax_qr_kermesse_add_participant', [$this, 'ajax_add_participant']);
        add_action('wp_ajax_qr_kermesse_import_csv', [$this, 'ajax_import_csv']);
        add_action('wp_ajax_qr_kermesse_send_emails', [$this, 'ajax_send_emails']);
        add_action('wp_ajax_qr_kermesse_scan_qr', [$this, 'ajax_scan_qr']);
        add_action('wp_ajax_qr_kermesse_approve_request', [$this, 'ajax_approve_request']);
        add_action('wp_ajax_qr_kermesse_save_event', [$this, 'ajax_save_event']);
        add_action('wp_ajax_save_event_ajax', [$this, 'ajax_save_event']);
    }
    
    /**
     * Gestion des actions d'administration
     */
    public function handle_admin_actions() {
        // Vérifier qu'on est sur une page QR Kermesse
        if (!isset($_GET['page']) || strpos($_GET['page'], 'qr-kermesse') !== 0) {
            return;
        }
        
        // Vérifier les permissions
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $action = $_GET['action'] ?? '';
        
        // Traiter la suppression d'événement
        if ($action === 'delete' && $_GET['page'] === 'qr-kermesse-events') {
            $this->handle_event_delete();
        }
    }

    /**
     * Ajouter les menus d'administration
     */
    public function add_admin_menu() {
        // Menu principal
        add_menu_page(
            'QR Kermesse',
            'QR Kermesse',
            'manage_options',
            'qr-kermesse',
            [$this, 'dashboard_page'],
            'dashicons-tickets-alt',
            30
        );
        
        // Sous-menus
        add_submenu_page(
            'qr-kermesse',
            'Tableau de bord',
            'Tableau de bord',
            'manage_options',
            'qr-kermesse',
            [$this, 'dashboard_page']
        );
        
        add_submenu_page(
            'qr-kermesse',
            'Événements',
            'Événements',
            'manage_options',
            'qr-kermesse-events',
            [$this, 'events_page']
        );
        
        add_submenu_page(
            'qr-kermesse',
            'Scanner',
            'Scanner',
            'manage_options',
            'qr-kermesse-scanner',
            [$this, 'scanner_page']
        );
        
        add_submenu_page(
            'qr-kermesse',
            'Participants',
            'Participants',
            'manage_options',
            'qr-kermesse-participants',
            [$this, 'participants_page']
        );
        
        add_submenu_page(
            'qr-kermesse',
            'Demandes de quota',
            'Demandes de quota',
            'manage_options',
            'qr-kermesse-quota-requests',
            [$this, 'quota_requests_page']
        );

        add_submenu_page(
            'qr-kermesse',
            'Statistiques',
            'Statistiques',
            'manage_options',
            'qr-kermesse-stats',
            [$this, 'stats_page']
        );
        
        add_submenu_page(
            'qr-kermesse',
            'Paramètres',
            'Paramètres',
            'manage_options',
            'qr-kermesse-settings',
            [$this, 'settings_page']
        );
    }
    
    /**
     * Charger les scripts et styles admin
     */
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'qr-kermesse') === false) {
            return;
        }
        
        // Styles
        wp_enqueue_style('qr-kermesse-admin', QR_KERMESSE_URL . 'assets/css/admin.css', [], QR_KERMESSE_VERSION);
        
        // Scripts
        wp_enqueue_script('qr-kermesse-admin', QR_KERMESSE_URL . 'assets/js/admin.js', ['jquery'], QR_KERMESSE_VERSION, true);
        
        // Variables pour AJAX
        wp_localize_script('qr-kermesse-admin', 'qr_kermesse_admin', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('qr_kermesse_admin'),
            'strings' => [
                'confirm_delete' => __('Êtes-vous sûr de vouloir supprimer cet élément ?', 'qr-kermesse'),
                'error_generic' => __('Une erreur s\'est produite', 'qr-kermesse'),
                'success_saved' => __('Enregistré avec succès', 'qr-kermesse')
            ]
        ]);
    }
    
    /**
     * Page du tableau de bord
     */
    public function dashboard_page() {
        ?>
        <div class="wrap qr-kermesse-admin">
            <h1>
                <span class="dashicons dashicons-tickets-alt"></span>
                QR Kermesse - Tableau de bord
            </h1>
            
            <div class="qr-kermesse-card">
                <h2>Bienvenue sur QR Kermesse V3</h2>
                <p>Système complet de gestion d'événements avec QR codes.</p>
                
                <div class="qr-kermesse-actions-grid">
                    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events'); ?>" class="qr-kermesse-action-card">
                        <span class="dashicons dashicons-calendar-alt"></span>
                        <h3>Événements</h3>
                        <p>Créer et gérer vos événements</p>
                    </a>
                    
                    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants'); ?>" class="qr-kermesse-action-card">
                        <span class="dashicons dashicons-groups"></span>
                        <h3>Participants</h3>
                        <p>Gérer les participants et quotas</p>
                    </a>
                    
                    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-scanner'); ?>" class="qr-kermesse-action-card">
                        <span class="dashicons dashicons-visibility"></span>
                        <h3>Scanner</h3>
                        <p>Scanner les QR codes d'entrée</p>
                    </a>
                    
                    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-stats'); ?>" class="qr-kermesse-action-card">
                        <span class="dashicons dashicons-chart-area"></span>
                        <h3>Statistiques</h3>
                        <p>Voir les statistiques détaillées</p>
                    </a>
                </div>
            </div>
            
            <?php if ($this->database && $this->database->tables_exist()): ?>
                <div class="qr-kermesse-stats-cards">
                    <?php $this->display_dashboard_stats(); ?>
                </div>
            <?php else: ?>
                <div class="notice notice-warning">
                    <p><strong>Configuration requise :</strong> Les tables de base de données ne sont pas créées. Le plugin sera fonctionnel après activation complète.</p>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Afficher les statistiques du tableau de bord
     */
    private function display_dashboard_stats() {
        if (!$this->database) {
            return;
        }
        
        // Utiliser la méthode de statistiques de la classe Database
        $stats = $this->database->get_general_stats();
        
        ?>
        <div class="qr-kermesse-card">
            <div class="qr-kermesse-card-header">
                <h3>Événements</h3>
                <span class="dashicons dashicons-calendar-alt"></span>
            </div>
            <div class="qr-kermesse-card-content">
                <div class="qr-kermesse-stat-number"><?php echo $stats['events_total']; ?></div>
                <div class="qr-kermesse-stat-label">Total</div>
                <?php if ($stats['events_active'] > 0): ?>
                    <small><?php echo $stats['events_active']; ?> actif(s)</small>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="qr-kermesse-card">
            <div class="qr-kermesse-card-header">
                <h3>Participants</h3>
                <span class="dashicons dashicons-groups"></span>
            </div>
            <div class="qr-kermesse-card-content">
                <div class="qr-kermesse-stat-number"><?php echo $stats['participants_total']; ?></div>
                <div class="qr-kermesse-stat-label">Total</div>
                <?php if ($stats['participants_checked'] > 0): ?>
                    <small><?php echo $stats['participants_checked']; ?> présent(s)</small>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="qr-kermesse-card">
            <div class="qr-kermesse-card-header">
                <h3>Scans aujourd'hui</h3>
                <span class="dashicons dashicons-visibility"></span>
            </div>
            <div class="qr-kermesse-card-content">
                <div class="qr-kermesse-stat-number"><?php echo $stats['scans_today']; ?></div>
                <div class="qr-kermesse-stat-label">Scans</div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Page des événements
     */
    public function events_page() {
        // Gérer les actions
        $action = $_GET['action'] ?? 'list';
        $event_id = $_GET['id'] ?? 0;
        
        // Gestion des actions POST (sauvegarde)
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handle_event_save();
            return;
        }
        
        // Gestion de la suppression
        if ($action === 'delete') {
            $this->handle_event_delete();
            return;
        }
        
        switch ($action) {
            case 'add':
            case 'edit':
                $this->event_form_page($action, $event_id);
                break;
            case 'list':
            default:
                $this->events_list_page();
                break;
        }
    }
    
    /**
     * Afficher la liste des événements
     */
    private function events_list_page() {
        // Préparer les données pour le template
        $events = [];
        
        if ($this->database) {
            $events = $this->database->get_results(
                "SELECT * FROM {$this->database->get_table_name('events')} ORDER BY created_at DESC"
            );
            
            // Ajouter les compteurs de participants
            foreach ($events as &$event) {
                $event->participant_count = $this->database->get_var(
                    "SELECT COUNT(*) FROM {$this->database->get_table_name('participants')} WHERE event_id = %d",
                    [$event->id]
                ) ?: 0;
            }
        }
        
        // Charger le template avec les données
        $template_path = QR_KERMESSE_PATH . 'templates/events-list.php';
        if (file_exists($template_path)) {
            include $template_path;
        } else {
            echo '<div class="wrap"><h1>Événements</h1><p>Template de liste non trouvé.</p></div>';
        }
    }
    
    /**
     * Afficher le formulaire d'événement
     */
    private function event_form_page($action, $event_id = 0) {
        // Traitement du formulaire en POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $this->handle_event_save()) {
            // Redirection après sauvegarde
            $redirect_url = admin_url('admin.php?page=qr-kermesse-events&message=saved');
            wp_redirect($redirect_url);
            exit;
        }
        
        // Charger le template du formulaire
        $template_path = QR_KERMESSE_PATH . 'templates/event-form.php';
        if (file_exists($template_path)) {
            include $template_path;
        } else {
            echo '<div class="wrap"><h1>Formulaire d\'événement</h1><p>Template de formulaire non trouvé.</p></div>';
        }
    }
    
    /**
     * AJAX - Sauvegarder un événement (pour le debug)
     */
    public function ajax_save_event() {
        check_ajax_referer('save_event', 'qr_kermesse_nonce');
        
        $result = $this->handle_event_save(true); // true pour indiquer un contexte AJAX
        
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        } elseif ($result) {
            $redirect_url = admin_url('admin.php?page=qr-kermesse-events&' . ($result['updated'] ? 'updated=1' : 'created=1'));
            wp_send_json_success(['redirect_url' => $redirect_url]);
        } else {
            wp_send_json_error(['message' => 'Erreur inconnue lors de la sauvegarde.']);
        }
    }

    /**
     * Traitement de la sauvegarde d'événement
     */
    private function handle_event_save($is_ajax = false) {
        // Vérifications de sécurité
        if (!wp_verify_nonce($_POST['qr_kermesse_nonce'] ?? '', 'save_event')) {
            return new WP_Error('security_error', 'Erreur de sécurité');
        }
        
        if (!current_user_can('manage_options')) {
            return new WP_Error('permission_error', 'Permissions insuffisantes');
        }
        
        if (!$this->database) {
            return new WP_Error('database_error', 'Erreur de base de données');
        }
        
        // Récupération et validation des données
        $data = [
            'name' => sanitize_text_field($_POST['name'] ?? ''),
            'description' => sanitize_textarea_field($_POST['description'] ?? ''),
            'date_start' => sanitize_text_field($_POST['date_start'] ?? ''),
            'date_end' => sanitize_text_field($_POST['date_end'] ?? ''),
            'location' => sanitize_text_field($_POST['location'] ?? ''),
            'status' => sanitize_text_field($_POST['status'] ?? 'draft'),
            'allow_guests' => isset($_POST['allow_guests']) ? 1 : 0,
            'default_guest_quota' => intval($_POST['default_guest_quota'] ?? 0),
            'require_approval' => isset($_POST['require_approval']) ? 1 : 0,
        ];
        
        // Validation des dates
        if (strtotime($data['date_end']) <= strtotime($data['date_start'])) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error"><p>La date de fin doit être après la date de début.</p></div>';
            });
            return false;
        }
        
        $event_id = intval($_POST['event_id'] ?? 0);
        $new_event_id = 0;
        
        if ($event_id > 0) {
            // Mise à jour
            $data['updated_at'] = current_time('mysql');
            $result = $this->database->update('events', $data, ['id' => $event_id]);
            $new_event_id = $event_id;
        } else {
            // Création
            $data['created_at'] = current_time('mysql');
            $data['updated_at'] = current_time('mysql');
            $result = $this->database->insert('events', $data);
            $new_event_id = $result;
        }
        
        if ($result !== false && $new_event_id) {
            // Enregistrer les champs obligatoires
            $required_fields = isset($_POST['required_fields']) ? (array)$_POST['required_fields'] : [];
            if (!in_array('email', $required_fields)) {
                $required_fields[] = 'email';
            }
            
            // On supprime les anciens pour être sûr
            $this->database->delete('event_settings', ['event_id' => $new_event_id, 'setting_key' => 'required_fields']);
            $this->database->insert('event_settings', [
                'event_id' => $new_event_id,
                'setting_key' => 'required_fields',
                'setting_value' => json_encode(array_values($required_fields))
            ]);

            // Redirection
            if ($is_ajax) {
                return ['updated' => ($event_id > 0), 'created' => !($event_id > 0)];
            } else {
                $redirect_url = admin_url('admin.php?page=qr-kermesse-events&' . ($event_id > 0 ? 'updated=1' : 'created=1'));
                wp_redirect($redirect_url);
                exit;
            }
        }
        
        // En cas d'erreur, afficher un message
        return new WP_Error('save_error', 'Erreur lors de la sauvegarde de l\'événement.');
    }
    
    /**
     * Gérer la suppression d'un événement
     */
    private function handle_event_delete() {
        $event_id = intval($_GET['id'] ?? 0);
        
        if (!$event_id) {
            wp_redirect(admin_url('admin.php?page=qr-kermesse-events'));
            exit;
        }
        
        // Vérification du nonce
        if (!wp_verify_nonce($_GET['_wpnonce'] ?? '', 'delete_event_' . $event_id)) {
            wp_die('Erreur de sécurité');
        }
        
        if (!current_user_can('manage_options')) {
            wp_die('Permissions insuffisantes');
        }
        
        if (!$this->database) {
            wp_die('Erreur de base de données');
        }
        
        // Vérifier si l'événement a des participants
        $participant_count = $this->database->get_var(
            "SELECT COUNT(*) FROM {$this->database->get_table_name('participants')} WHERE event_id = %d",
            [$event_id]
        );
        
        if ($participant_count > 0) {
            // Supprimer d'abord les participants et leurs données associées
            $participant_ids = $this->database->get_col(
                "SELECT id FROM {$this->database->get_table_name('participants')} WHERE event_id = %d",
                [$event_id]
            );
            
            // Supprimer les scans
            foreach ($participant_ids as $participant_id) {
                $this->database->delete('scans', ['participant_id' => $participant_id]);
                $this->database->delete('participant_requests', ['participant_id' => $participant_id]);
                $this->database->delete('email_logs', ['participant_id' => $participant_id]);
            }
            
            // Supprimer les participants
            $this->database->delete('participants', ['event_id' => $event_id]);
        }
        
        // Supprimer les paramètres de l'événement
        $this->database->delete('event_settings', ['event_id' => $event_id]);
        
        // Supprimer l'événement
        $result = $this->database->delete('events', ['id' => $event_id]);
        
        if ($result !== false) {
            // Redirection avec message de succès
            wp_redirect(admin_url('admin.php?page=qr-kermesse-events&deleted=1'));
        } else {
            // Redirection avec message d'erreur
            wp_redirect(admin_url('admin.php?page=qr-kermesse-events&error=delete'));
        }
        exit;
    }
    
    /**
     * Page du scanner
     */
    public function scanner_page() {
        // Charger le template du scanner
        $template_path = QR_KERMESSE_PATH . 'templates/scanner.php';
        if (file_exists($template_path)) {
            include $template_path;
        } else {
            echo '<div class="wrap"><h1>Scanner QR</h1><p>Template de scanner non trouvé.</p></div>';
        }
    }
    
    /**
     * Page des participants
     */
    public function participants_page() {
        // Récupérer l'événement sélectionné
        $event_id = $_GET['event_id'] ?? 0;
        
        if (!$event_id) {
            // Afficher la sélection d'événement
            $this->participants_event_selection();
            return;
        }
        
        // Préparer les données pour le template
        $event = null;
        $participants = [];
        $stats = [];
        
        if ($this->database) {
            // Récupérer l'événement
            $event = $this->database->get_row(
                "SELECT * FROM {$this->database->get_table_name('events')} WHERE id = %d",
                [$event_id]
            );
            
            if (!$event) {
                echo '<div class="wrap"><h1>Erreur</h1><p>Événement non trouvé.</p></div>';
                return;
            }
            
            // Récupérer les participants
            $participants = $this->database->get_results(
                "SELECT * FROM {$this->database->get_table_name('participants')} 
                 WHERE event_id = %d ORDER BY created_at DESC",
                [$event_id]
            );
            
            // Calculer les statistiques
            $stats = [
                'total' => count($participants),
                'checked_in' => 0,
                'registered' => 0,
                'cancelled' => 0
            ];
            
            foreach ($participants as $participant) {
                $stats[$participant->status]++;
            }
        }
        
        // Charger le template avec les données
        $template_path = QR_KERMESSE_PATH . 'templates/participants-list.php';
        if (file_exists($template_path)) {
            include $template_path;
        } else {
            echo '<div class="wrap"><h1>Participants</h1><p>Template de participants non trouvé.</p></div>';
        }
    }
    
    /**
     * Sélection d'événement pour les participants
     */
    private function participants_event_selection() {
        if (!$this->database) {
            echo '<div class="wrap"><h1>Erreur</h1><p>Base de données non disponible.</p></div>';
            return;
        }
        
        $events = $this->database->get_results(
            "SELECT * FROM {$this->database->get_table_name('events')} ORDER BY date_start DESC"
        );
        
        ?>
        <div class="wrap qr-kermesse-admin">
            <h1>
                <span class="dashicons dashicons-groups"></span>
                Gestion des participants
            </h1>
            
            <div class="qr-kermesse-card">
                <h2>Sélectionner un événement</h2>
                <p>Choisissez l'événement pour lequel vous souhaitez gérer les participants :</p>
                
                <?php if (empty($events)): ?>
                    <p><em>Aucun événement trouvé. <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=add'); ?>">Créer un événement</a></em></p>
                <?php else: ?>
                    <div class="qr-kermesse-events-grid">
                        <?php foreach ($events as $event): ?>
                            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $event->id); ?>" class="qr-kermesse-event-card">
                                <h3><?php echo esc_html($event->name); ?></h3>
                                <p><?php echo esc_html($event->location); ?></p>
                                <small>
                                    <?php echo date('d/m/Y', strtotime($event->date_start)); ?> - 
                                    <?php echo date('d/m/Y', strtotime($event->date_end)); ?>
                                </small>
                                <span class="status status-<?php echo esc_attr($event->status); ?>">
                                    <?php echo ucfirst($event->status); ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Page des demandes de quota d'invités
     */
    public function quota_requests_page() {
        // Charger le template des demandes de quota
        $template_path = QR_KERMESSE_PATH . 'templates/quota-requests.php';
        if (file_exists($template_path)) {
            include $template_path;
        } else {
            echo '<div class="wrap"><h1>Demandes de quota</h1><p>Template de demandes non trouvé.</p></div>';
        }
    }

    /**
     * Page des statistiques
     */
    public function stats_page() {
        echo '<div class="wrap"><h1>Statistiques</h1><p>Page des statistiques à développer...</p></div>';
    }
    
    /**
     * Page des paramètres
     */
    public function settings_page() {
        ?>
        <div class="wrap qr-kermesse-admin">
            <h1>
                <span class="dashicons dashicons-admin-settings"></span>
                Paramètres QR Kermesse
            </h1>
            
            <div class="qr-kermesse-card">
                <h2>Configuration générale</h2>
                <p>Les paramètres seront disponibles dans une version ultérieure.</p>
                
                <h3>État du système</h3>
                <ul>
                    <li><strong>Version :</strong> <?php echo QR_KERMESSE_VERSION; ?></li>
                    <li><strong>Base de données :</strong> 
                        <?php if ($this->database && $this->database->tables_exist()): ?>
                            <span style="color: green;">✓ Tables créées</span>
                        <?php else: ?>
                            <span style="color: red;">✗ Tables manquantes</span>
                        <?php endif; ?>
                    </li>
                    <li><strong>PHP :</strong> <?php echo PHP_VERSION; ?></li>
                    <li><strong>WordPress :</strong> <?php echo get_bloginfo('version'); ?></li>
                </ul>
            </div>
        </div>
        <?php
    }
    
    /**
     * AJAX - Ajouter un participant
     */
    public function ajax_add_participant() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        
        // Utiliser la classe Participants si disponible
        if (class_exists('QR_Kermesse_Participants')) {
            $participants = QR_Kermesse_Participants::get_instance();
            $result = $participants->add_participant($_POST);
            
            if ($result) {
                wp_send_json_success(['message' => 'Participant ajouté avec succès']);
            } else {
                wp_send_json_error('Erreur lors de l\'ajout du participant');
            }
        } else {
            wp_send_json_error('Classe Participants non disponible');
        }
    }
    
    /**
     * AJAX - Importer CSV
     */
    public function ajax_import_csv() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        
        // Utiliser la classe CSV_Import si disponible
        if (class_exists('QR_Kermesse_CSV_Import')) {
            $csv_import = QR_Kermesse_CSV_Import::get_instance();
            $result = $csv_import->import_file($_FILES['csv_file'] ?? null, $_POST);
            
            if ($result['success']) {
                wp_send_json_success($result);
            } else {
                wp_send_json_error($result['message']);
            }
        } else {
            wp_send_json_error('Classe CSV_Import non disponible');
        }
    }
    
    /**
     * AJAX - Envoyer des emails
     */
    public function ajax_send_emails() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        
        // Utiliser la classe Email si disponible
        if (class_exists('QR_Kermesse_Email')) {
            $email = QR_Kermesse_Email::get_instance();
            $participant_ids = $_POST['participant_ids'] ?? [];
            
            $sent = 0;
            foreach ($participant_ids as $participant_id) {
                if ($email->send_qr_code_email($participant_id)) {
                    $sent++;
                }
            }
            
            wp_send_json_success(['message' => "$sent email(s) envoyé(s) avec succès"]);
        } else {
            wp_send_json_error('Classe Email non disponible');
        }
    }
    
    /**
     * AJAX - Scanner QR
     */
    public function ajax_scan_qr() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        
        // Utiliser la classe Scanner si disponible
        if (class_exists('QR_Kermesse_Scanner')) {
            $scanner = QR_Kermesse_Scanner::get_instance();
            $result = $scanner->process_scan($_POST['qr_code'] ?? '');
            
            if ($result['success']) {
                wp_send_json_success($result);
            } else {
                wp_send_json_error($result['message']);
            }
        } else {
            wp_send_json_error('Classe Scanner non disponible');
        }
    }
    
    /**
     * AJAX - Approuver une demande de quota
     */
    public function ajax_approve_request() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        
        $request_id = intval($_POST['request_id'] ?? 0);
        $action = $_POST['request_action'] ?? 'approve'; // approve ou reject
        
        if (!$this->database || !$request_id) {
            wp_send_json_error('Données invalides');
        }
        
        // Mettre à jour le statut de la demande
        $status = ($action === 'approve') ? 'approved' : 'rejected';
        $result = $this->database->update(
            'participant_requests',
            [
                'status' => $status,
                'processed_at' => current_time('mysql'),
                'processed_by' => get_current_user_id()
            ],
            ['id' => $request_id]
        );
        
        if ($result !== false) {
            // Si approuvé, mettre à jour le quota du participant
            if ($action === 'approve') {
                $request = $this->database->get_row(
                    "SELECT * FROM {$this->database->get_table_name('participant_requests')} WHERE id = %d",
                    [$request_id]
                );
                
                if ($request) {
                    $this->database->update(
                        'participants',
                        ['guest_quota' => $request->new_quota],
                        ['id' => $request->participant_id]
                    );
                }
            }
            
            wp_send_json_success(['message' => 'Demande traitée avec succès']);
        } else {
            wp_send_json_error('Erreur lors du traitement de la demande');
        }
    }
}
?>

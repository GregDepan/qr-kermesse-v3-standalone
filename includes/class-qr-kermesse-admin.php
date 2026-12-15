<?php
/**
 * Classe d'administration QR Kermesse V3
 * 
 * ⚠️ ATTENTION - FICHIER CRITIQUE ⚠️
 * Ce fichier contient la logique principale d'administration du plugin.
 * Toute modification doit être effectuée avec précaution.
 * 
 * SYSTÈMES CRITIQUES PROTÉGÉS :
 * - Système d'envoi d'emails unifié (lignes ~850-1150)
 * - Système de verrouillage anti-conflit (lignes ~1370-1410)
 * - Handlers AJAX sécurisés (lignes ~1200-1360)
 * - Rate limiting d'emails (1 min entre envois)
 * 
 * AVANT TOUTE MODIFICATION :
 * 1. Sauvegarder ce fichier
 * 2. Tester en environnement de développement
 * 3. Vérifier les logs d'erreur PHP
 * 4. Tester l'envoi d'emails d'accueil et de quota
 * 
 * @since 3.0.0
 * @version Dernière correction : 23 juin 2025
 */

// Sécurité : Empêcher l'accès direct
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe principale d'administration QR Kermesse
 * 
 * ⚠️ SYSTÈME D'EMAILS UNIFIÉ ET PROTÉGÉ ⚠️
 * Cette classe gère l'envoi sécurisé d'emails avec :
 * - Verrouillage anti-conflit
 * - Rate limiting (1 minute entre envois)
 * - Templates personnalisés par événement
 * - Gestion d'erreurs unifiée
 * - Logs complets
 */
class QR_Kermesse_Admin {
    
    private static $instance = null;
    private $database;
    private $security;
    
    // ⚠️ CORRECTION PROTECTION - Système de verrouillage pour éviter les conflits d'emails ⚠️
    private static $email_lock = [];
    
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
        add_action('wp_ajax_qr_kermesse_send_reminder_emails', [$this, 'ajax_send_reminder_emails']);
        add_action('wp_ajax_qr_kermesse_approve_request', [$this, 'ajax_approve_request']);
        
        // Actions AJAX pour la gestion des emails
        add_action('wp_ajax_qr_kermesse_test_email', [$this, 'ajax_test_email']);
        add_action('wp_ajax_qr_kermesse_test_gmail_qr', [$this, 'ajax_test_gmail_qr']);
        
        // Actions AJAX pour la gestion des participants
        add_action('wp_ajax_qr_kermesse_get_participant', [$this, 'ajax_get_participant']);
        add_action('wp_ajax_qr_kermesse_update_participant', [$this, 'ajax_update_participant']);
        add_action('wp_ajax_nopriv_qr_kermesse_update_participant', [$this, 'ajax_update_participant']);
        add_action('wp_ajax_qr_kermesse_delete_participant', [$this, 'ajax_delete_participant']);
        add_action('wp_ajax_qr_kermesse_send_participant_email', [$this, 'ajax_send_participant_email']);
        add_action('wp_ajax_qr_kermesse_get_scan_details', [$this, 'ajax_get_scan_details']);
        add_action('wp_ajax_qr_kermesse_export_pdf', [$this, 'ajax_export_pdf']);
        
        // Action AJAX pour test Gmail
        add_action('wp_ajax_qr_kermesse_test_gmail_qr', [$this, 'ajax_test_gmail_qr']);
        
        // Action AJAX pour reset des champs obligatoires
        
        // Action AJAX pour suppression en masse des participants
        add_action('wp_ajax_qr_kermesse_bulk_delete_participants', [ $this, 'ajax_bulk_delete_participants' ]);
        
        // ⚠️ HOOK CRITIQUE - NE PAS SUPPRIMER ⚠️
        // Correction : handler pour charger le formulaire d'édition (HTML)
        // Essentiel pour le fonctionnement du modal de modification des participants
        add_action('wp_ajax_qr_kermesse_get_participant_edit_form', [ $this, 'ajax_get_participant_edit_form' ]);
    }
    
    /**
     * Gestion des actions d'administration
     */
    public function handle_admin_actions() {
        // Vérifier qu'on est sur une page QR Kermesse (page peut venir du POST pour les formulaires admin.php)
        $page = $_REQUEST['page'] ?? '';
        if (!$page || strpos($page, 'qr-kermesse') !== 0) {
            return;
        }
        
        // Vérifier les permissions
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $action = $_REQUEST['action'] ?? '';
        
        // Traiter la sauvegarde d'événement (POST)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_GET['page'] === 'qr-kermesse-events' && in_array($action, ['add', 'edit'])) {
            $result = $this->handle_event_save();
            // La redirection est gérée dans handle_event_save()
            return;
        }
        
        // Traiter la suppression d'événement
        if ($action === 'delete' && $_GET['page'] === 'qr-kermesse-events') {
            $this->handle_event_delete();
        }
        
        // Sauvegarde de la configuration SMTP / expéditeur des emails
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_REQUEST['page'] ?? '') === 'qr-kermesse-email-config' && $action === 'save_smtp') {
            if (!wp_verify_nonce($_POST['nonce'] ?? '', 'qr_kermesse_admin')) {
                wp_die('Nonce invalide.');
            }
            $email_handler = QR_Kermesse_Email::get_instance();
            $current = $email_handler->get_smtp_config();
            $current['enabled'] = isset($_POST['smtp_enabled']);
            $current['host'] = sanitize_text_field($_POST['smtp_host'] ?? '');
            $current['port'] = intval($_POST['smtp_port'] ?? 587);
            $current['auth'] = isset($_POST['smtp_auth']);
            $current['username'] = sanitize_text_field($_POST['smtp_username'] ?? '');
            // Ne pas écraser le mot de passe si le champ est laissé vide
            if (!empty($_POST['smtp_password'])) {
                $current['password'] = sanitize_text_field($_POST['smtp_password']);
            }
            $current['from_email'] = sanitize_email($_POST['from_email'] ?? '');
            $current['from_name'] = sanitize_text_field($_POST['from_name'] ?? '');
            $current['timeout'] = intval($_POST['smtp_timeout'] ?? 30);
            $current['retry_attempts'] = intval($_POST['retry_attempts'] ?? 3);
            $email_handler->save_smtp_config($current);
            // Ne pas stocker from_name='QR Kermesse' (valeur de défaut remplacée au chargement)
            if ($current['from_name'] === 'QR Kermesse') {
                $saved = get_option('qr_kermesse_smtp_config', []);
                $saved['from_name'] = get_bloginfo('name');
                update_option('qr_kermesse_smtp_config', $saved);
            }
            wp_safe_redirect(admin_url('admin.php?page=qr-kermesse-email-config&action=smtp_saved'));
            exit;
        }
    }

    /**
     * Ajouter les menus d'administration
     */
    public function add_admin_menu() {
        // Menu principal — le tableau de bord devient la page d'accueil du menu
        add_menu_page(
            'QR Kermesse',
            'QR Kermesse',
            'manage_options',
            'qr-kermesse-dashboard',
            [$this, 'admin_dashboard_page'],
            'dashicons-tickets-alt',
            30
        );
        
        // Sous-menus
        add_submenu_page(
            'qr-kermesse-dashboard',
            'Tableau de bord',
            'Tableau de bord',
            'manage_options',
            'qr-kermesse-dashboard',
            [$this, 'admin_dashboard_page']
        );
        
        // Ancienne page d'accueil (slug historique) : conservée en accès direct URL
        add_submenu_page(
            null,
            'Accueil QR Kermesse',
            'Accueil QR Kermesse',
            'manage_options',
            'qr-kermesse',
            [$this, 'dashboard_page']
        );
        
        add_submenu_page(
            'qr-kermesse-dashboard',
            'Événements',
            'Événements',
            'manage_options',
            'qr-kermesse-events',
            [$this, 'events_page']
        );
        
        add_submenu_page(
            'qr-kermesse-dashboard',
            'Participants',
            'Participants',
            'manage_options',
            'qr-kermesse-participants',
            [$this, 'participants_page']
        );

        add_submenu_page(
            'qr-kermesse-dashboard',
            'Codes d\'inscription',
            'Codes d\'inscription',
            'manage_options',
            'qr-kermesse-codes',
            [$this, 'codes_page']
        );

        add_submenu_page(
            'qr-kermesse-dashboard',
            'Validations',
            'Validations',
            'manage_options',
            'qr-kermesse-validations',
            [$this, 'validations_page']
        );
        
        // Anciennes pages conservées routables (deep-links) mais masquées du menu :
        // Inscriptions à valider + Demandes de quota sont fusionnées dans « Validations »
        add_submenu_page(
            'qr-kermesse-dashboard',
            'Inscriptions à valider',
            'Inscriptions à valider',
            'manage_options',
            'qr-kermesse-families',
            [$this, 'families_page']
        );
        
        add_submenu_page(
            'qr-kermesse-dashboard',
            'Demandes de quota',
            'Demandes de quota',
            'manage_options',
            'qr-kermesse-quota-requests',
            [$this, 'quota_requests_page']
        );
        
        // Les deux anciennes pages restent routables (deep-links) mais masquées du menu
        // (masquage CSS : remove_submenu_page rendrait la page inaccessible)
        add_action('admin_head', function () {
            echo '<style>#adminmenu a[href$="page=qr-kermesse-families"], #adminmenu a[href$="page=qr-kermesse-quota-requests"] { display:none; }</style>';
        });
        
        add_submenu_page(
            'qr-kermesse-dashboard',
            'Paramètres',
            'Paramètres',
            'manage_options',
            'qr-kermesse-settings',
            [$this, 'settings_page']
        );
        
        add_submenu_page(
            'qr-kermesse-dashboard',
            'Utilisateurs Scanner',
            'Utilisateurs Scanner',
            'manage_options',
            'qr-kermesse-scanner-users',
            [$this, 'scanner_users_page']
        );

        // Configuration SMTP / expéditeur des emails (formulaire POST géré dans admin_init)
        add_submenu_page(
            'qr-kermesse-dashboard',
            'Config emails',
            'Config emails',
            'manage_options',
            'qr-kermesse-email-config',
            function() {
                $file = QR_KERMESSE_PATH . 'templates/email-config.php';
                if (file_exists($file)) {
                    include $file;
                } else {
                    echo '<div class="wrap"><h1>Erreur</h1><p>Template de configuration emails introuvable.</p></div>';
                }
            }
        );
        
        // Page cachée pour la configuration des emails par événement (accès direct par URL)
        add_submenu_page(
            null, // pas de menu visible
            'Configurer les emails',
            'Configurer les emails',
            'manage_options',
            'qr-kermesse-emails',
            function() {
                // Inclure le fichier si la fonction n'existe pas
                if (!function_exists('qr_kermesse_admin_emails_page')) {
                    require_once QR_KERMESSE_PATH . 'includes/admin-emails-page.php';
                }
                if (function_exists('qr_kermesse_admin_emails_page')) {
                    qr_kermesse_admin_emails_page();
                } else {
                    echo '<div class="wrap"><h1>Erreur</h1><p>Impossible de charger la page de configuration des emails.</p></div>';
                }
            }
        );
        
        add_submenu_page(
            'qr-kermesse-dashboard',
            'Statistiques avancées',
            'Statistiques avancées',
            'manage_options',
            'qr-kermesse-advanced-stats',
            function() {
                // Inclusion dynamique de la classe de stats avancées
                $stats_file = QR_KERMESSE_PATH . 'includes/class-qr-kermesse-stats.php';
                if (file_exists($stats_file)) {
                    require_once $stats_file;
                    if (class_exists('QR_Kermesse_Stats')) {
                        QR_Kermesse_Stats::get_instance()->show_stats_page();
                    } else {
                        echo '<div class="wrap"><h1>Erreur</h1><p>Classe QR_Kermesse_Stats introuvable.</p></div>';
                    }
                } else {
                    echo '<div class="wrap"><h1>Erreur</h1><p>Fichier de statistiques avancées manquant.</p></div>';
                }
            }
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
        wp_enqueue_style('qr-kermesse-admin', QR_KERMESSE_URL . 'assets/css/admin.css', [], QR_KERMESSE_VERSION . '-' . time());
        
        // Scripts
        wp_enqueue_script('qr-kermesse-admin', QR_KERMESSE_URL . 'assets/js/admin.js', ['jquery'], QR_KERMESSE_VERSION . '-' . time(), false); // Charger dans le header
        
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
        
        // Script de fallback pour les fonctions modales
        $fallback_script = "
        // Définir les fonctions globalement si elles n'existent pas encore
        if (typeof window.openModal !== 'function') {
            window.openModal = function(modalId) {
                const modal = document.getElementById(modalId);
                if (modal) {
                    modal.style.display = 'flex';
                    setTimeout(function() {
                        if (modal.classList) {
                            modal.classList.add('show');
                        }
                    }, 10);
                }
            };
        }
        
        if (typeof window.closeModal !== 'function') {
            window.closeModal = function(modalId) {
                const modal = document.getElementById(modalId);
                if (modal) {
                    if (modal.classList && modal.classList.contains('show')) {
                        modal.classList.remove('show');
                        setTimeout(function() {
                            modal.style.display = 'none';
                        }, 300);
                    } else {
                        modal.style.display = 'none';
                    }
                }
            };
        }
        
        if (typeof window.showAddParticipantModal !== 'function') {
            window.showAddParticipantModal = function() {
                window.openModal('add-participant-modal');
            };
        }
        ";
        
        wp_add_inline_script('qr-kermesse-admin', $fallback_script);
    }
    
    /**
     * Page du tableau de bord
     */
    public function dashboard_page() {
        $user = wp_get_current_user();
        $greeting = $this->get_greeting();
        ?>
        <div class="wrap qr-kermesse-admin">
            <!-- Header moderne avec accueil -->
            <div class="qr-kermesse-dashboard-header">
                <div class="qr-kermesse-welcome">
                    <h1>
                        <span class="dashicons dashicons-tickets-alt"></span>
                        <?php echo $greeting; ?>, <?php echo esc_html($user->display_name); ?> !
                    </h1>
                    <p class="qr-kermesse-subtitle">Gérez vos événements et participants depuis votre tableau de bord</p>
                </div>
                <div class="qr-kermesse-quick-stats">
                    <?php if ($this->database && $this->database->tables_exist()): ?>
                        <?php $this->display_quick_metrics(); ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Actions rapides -->
            <div class="qr-kermesse-card qr-kermesse-actions-section">
                <h2><span class="dashicons dashicons-admin-tools"></span> Actions rapides</h2>
                <div class="qr-kermesse-actions-grid">
                    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=add'); ?>" class="qr-kermesse-action-card qr-kermesse-action-primary">
                        <div class="qr-kermesse-action-icon">
                            <span class="dashicons dashicons-plus-alt"></span>
                        </div>
                        <div class="qr-kermesse-action-content">
                            <h3>Nouvel événement</h3>
                            <p>Créer un événement rapidement</p>
                        </div>
                    </a>
                    
                    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events'); ?>" class="qr-kermesse-action-card qr-kermesse-action-events">
                        <div class="qr-kermesse-action-icon">
                            <span class="dashicons dashicons-calendar-alt"></span>
                        </div>
                        <div class="qr-kermesse-action-content">
                            <h3>Événements</h3>
                            <p>Gérer vos événements</p>
                        </div>
                    </a>
                    
                    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants'); ?>" class="qr-kermesse-action-card qr-kermesse-action-participants">
                        <div class="qr-kermesse-action-icon">
                            <span class="dashicons dashicons-groups"></span>
                        </div>
                        <div class="qr-kermesse-action-content">
                            <h3>Participants</h3>
                            <p>Gérer les participants</p>
                        </div>
                    </a>
                    
                    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-advanced-stats'); ?>" class="qr-kermesse-action-card qr-kermesse-action-stats">
                        <div class="qr-kermesse-action-icon">
                            <span class="dashicons dashicons-chart-line"></span>
                        </div>
                        <div class="qr-kermesse-action-content">
                            <h3>Statistiques</h3>
                            <p>Analyses avancées</p>
                        </div>
                    </a>
                </div>
            </div>

            <?php if ($this->database && $this->database->tables_exist()): ?>
                <!-- Statistiques détaillées -->
                <div class="qr-kermesse-stats-section">
                    <h2><span class="dashicons dashicons-chart-bar"></span> Vue d'ensemble</h2>
                    <div class="qr-kermesse-stats-cards">
                        <?php $this->display_dashboard_stats(); ?>
                    </div>
                </div>

                <!-- Activité récente -->
                <div class="qr-kermesse-card">
                    <h2><span class="dashicons dashicons-clock"></span> Activité récente</h2>
                    <?php $this->display_recent_activity(); ?>
                </div>
            <?php else: ?>
                <div class="qr-kermesse-card qr-kermesse-setup-card">
                    <div class="qr-kermesse-setup-icon">
                        <span class="dashicons dashicons-admin-tools"></span>
                    </div>
                    <h2>Configuration requise</h2>
                    <p>Les tables de base de données ne sont pas encore créées. Le plugin sera entièrement fonctionnel après l'activation complète.</p>
                    <button type="button" class="button button-primary" onclick="location.reload()">
                        <span class="dashicons dashicons-update"></span> Vérifier à nouveau
                    </button>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Tableau de bord (vue d'ensemble + actions rapides) — page d'accueil du menu.
     * Les actions réutilisent approve_family/reject_family/apply_family_changes/reject_family_changes.
     */
    public function admin_dashboard_page() {
        if (!current_user_can('manage_options')) {
            wp_die('Permissions insuffisantes');
        }
        
        $database = QR_Kermesse_Database::get_instance();
        
        $messages = [];
        $warnings = [];
        $errors = [];
        
        // Traitement des actions POST (réutilise les méthodes de la classe Admin)
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!current_user_can('manage_options')) {
                $errors[] = 'Permissions insuffisantes.';
            } elseif (!wp_verify_nonce($_POST['qr_kermesse_dashboard_nonce'] ?? '', 'qr_kermesse_dashboard')) {
                $errors[] = 'Erreur de sécurité (nonce invalide).';
            } else {
                $action = sanitize_key($_POST['dashboard_action'] ?? '');
                $family_id = intval($_POST['family_id'] ?? 0);
                
                if ($action === 'approve') {
                    $result = $this->approve_family($family_id);
                    if (is_wp_error($result)) {
                        $errors[] = $result->get_error_message();
                    } else {
                        $messages[] = 'Dossier famille approuvé. Le participant famille a été créé et le QR code envoyé par email.';
                        if (!empty($result['email_failed'])) {
                            $warnings[] = 'L\'approbation est enregistrée, MAIS l\'envoi de l\'email avec le QR code a échoué '
                                . 'pour ' . $result['email'] . '. Veuillez renvoyer l\'email depuis la liste des participants.';
                        }
                    }
                } elseif ($action === 'reject') {
                    $note = sanitize_textarea_field($_POST['admin_note'] ?? '');
                    $result = $this->reject_family($family_id, $note);
                    if (is_wp_error($result)) {
                        $errors[] = $result->get_error_message();
                    } else {
                        $messages[] = 'Dossier famille rejeté. Aucun email automatique n\'a été envoyé.';
                    }
                } elseif ($action === 'apply_changes') {
                    $result = $this->apply_family_changes($family_id);
                    if (is_wp_error($result)) {
                        $errors[] = $result->get_error_message();
                    } else {
                        $messages[] = 'Modifications appliquées : le dossier et le participant famille ont été mis à jour (nouveau total : ' . $result['total'] . ' personnes).';
                    }
                } elseif ($action === 'reject_changes') {
                    $note = sanitize_textarea_field($_POST['admin_note'] ?? '');
                    $result = $this->reject_family_changes($family_id, $note);
                    if (is_wp_error($result)) {
                        $errors[] = $result->get_error_message();
                    } else {
                        $messages[] = 'Modifications proposées rejetées. Les données approuvées restent inchangées et aucun email n\'a été envoyé.';
                    }
                }
            }
        }
        
        if (!$this->database || !$this->database->tables_exist()) {
            echo '<div class="wrap"><h1>Tableau de bord</h1><p>Les tables de données ne sont pas encore créées. Réactivez l\'extension pour les initialiser.</p></div>';
            return;
        }
        
        // Sélection d'événement (même logique que les autres pages)
        $selected_event = isset($_GET['event_id']) ? intval($_GET['event_id']) : 0;
        $events = $database->get_results(
            "SELECT id, name, date_start, status, auto_inscription FROM {$database->get_table_name('events')} ORDER BY id DESC LIMIT 200"
        );
        
        // Auto-sélection : un seul événement en cours (actif ou brouillon) → pas de sélecteur
        $open_events = array_values(array_filter($events, function($e) {
            return in_array($e->status ?? 'active', ['draft', 'active'], true);
        }));
        $single_event = (count($open_events) === 1) ? $open_events[0] : null;
        if ($single_event) {
            $selected_event = intval($single_event->id);
        }
        
        // Tri pour le sélecteur : événements en cours d'abord (les plus récents en premier), puis terminés/annulés
        $sorted_events = array_values(array_merge($open_events, array_values(array_filter($events, function($e) {
            return !in_array($e->status ?? 'active', ['draft', 'active'], true);
        }))));
        
        $event = null;
        if ($selected_event) {
            foreach ($sorted_events as $ev) {
                if (intval($ev->id) === $selected_event) {
                    $event = $ev;
                    break;
                }
            }
        }
        
        // Statistiques de l'événement sélectionné (une requête par métrique)
        $stats = [
            'pending_families' => 0,
            'pending_changes' => 0,
            'approved_families' => 0,
            'participants' => 0,
            'active_codes' => 0,
            'remaining_uses' => 0,
            'places_used' => 0,
        ];
        $pending_families = [];
        $pending_changes_families = [];
        $latest_participants = [];
        $active_codes = [];
        $expiring_codes = 0;
        $exhausted_codes = 0;
        
        if ($event) {
            $families_table = $database->get_table_name('families');
            $participants_table = $database->get_table_name('participants');
            $codes_table = $database->get_table_name('registration_codes');
            $event_id = intval($event->id);
            
            $stats['pending_families'] = (int) $database->get_var(
                "SELECT COUNT(*) FROM {$families_table} WHERE event_id = %d AND status = 'pending'",
                [$event_id]
            );
            $stats['pending_changes'] = (int) $database->get_var(
                "SELECT COUNT(*) FROM {$families_table} WHERE event_id = %d AND status = 'approved' AND pending_changes IS NOT NULL AND pending_changes != ''",
                [$event_id]
            );
            $stats['approved_families'] = (int) $database->get_var(
                "SELECT COUNT(*) FROM {$families_table} WHERE event_id = %d AND status = 'approved'",
                [$event_id]
            );
            $stats['participants'] = (int) $database->get_var(
                "SELECT COUNT(*) FROM {$participants_table} WHERE event_id = %d",
                [$event_id]
            );
            $stats['active_codes'] = (int) $database->get_var(
                "SELECT COUNT(*) FROM {$codes_table} WHERE event_id = %d AND active = 1",
                [$event_id]
            );
            $stats['remaining_uses'] = (int) $database->get_var(
                "SELECT COALESCE(SUM(GREATEST(COALESCE(max_uses, 0) - COALESCE(used_count, 0), 0)), 0) FROM {$codes_table} WHERE event_id = %d AND active = 1",
                [$event_id]
            );
            $stats['places_used'] = (int) $database->get_var(
                "SELECT COALESCE(SUM(COALESCE(guest_quota, 0)), 0) FROM {$participants_table} WHERE event_id = %d AND status != 'cancelled'",
                [$event_id]
            );
            
            // Dossiers en attente de validation (10 premiers)
            $pending_families = $database->get_results(
                "SELECT * FROM {$families_table} WHERE event_id = %d AND status = 'pending' ORDER BY id ASC LIMIT 10",
                [$event_id]
            );
            foreach ($pending_families as $family) {
                $adults = (!empty($family->adult2_first_name) || !empty($family->adult2_last_name)) ? 2 : 1;
                $children = (int) $database->get_var(
                    "SELECT COUNT(*) FROM {$database->get_table_name('family_children')} WHERE family_id = %d",
                    [$family->id]
                );
                $guests = (int) $database->get_var(
                    "SELECT COUNT(*) FROM {$database->get_table_name('family_guests')} WHERE family_id = %d",
                    [$family->id]
                );
                $family->children_count = $children;
                $family->total = $adults + $children + $guests;
            }
            $stats['pending_families_total'] = (int) $database->get_var(
                "SELECT COUNT(*) FROM {$families_table} WHERE event_id = %d AND status = 'pending'",
                [$event_id]
            );
            
            // Modifications en attente (dossiers approuvés avec une proposition)
            $pending_changes_families = $database->get_results(
                "SELECT id, event_id, adult1_first_name, adult1_last_name, pending_changes_at FROM {$families_table} "
                . "WHERE event_id = %d AND status = 'approved' AND pending_changes IS NOT NULL AND pending_changes != '' ORDER BY id ASC LIMIT 10",
                [$event_id]
            );
            
            // Dernières inscriptions (5)
            $latest_participants = $database->get_results(
                "SELECT id, name, email, guest_quota, status, source, created_at FROM {$participants_table} "
                . "WHERE event_id = %d ORDER BY id DESC LIMIT 5",
                [$event_id]
            );
            
            // État des codes actifs
            $active_codes = $database->get_results(
                "SELECT id, code, label, max_uses, used_count, expires_at FROM {$codes_table} "
                . "WHERE event_id = %d AND active = 1 ORDER BY id ASC LIMIT 50",
                [$event_id]
            );
            foreach ($active_codes as $code) {
                $code->remaining = max(intval($code->max_uses) - intval($code->used_count), 0);
                if ($code->remaining <= 0) {
                    $exhausted_codes++;
                } elseif (!empty($code->expires_at) && strtotime($code->expires_at) !== false
                    && strtotime($code->expires_at) < strtotime('+7 days', current_time('timestamp'))) {
                    $expiring_codes++;
                }
            }
        }
        
        $dashboard_url = admin_url('admin.php?page=qr-kermesse-dashboard');
        $families_url = admin_url('admin.php?page=qr-kermesse-validations&tab=families&embed=validations');
        $participants_url = admin_url('admin.php?page=qr-kermesse-participants');
        $codes_url = admin_url('admin.php?page=qr-kermesse-codes');
        $event_link = $event ? '&event_id=' . intval($event->id) : '';
        ?>
        <div class="wrap qr-kermesse-admin qrk-dashboard">
            <h1 class="qrk-dashboard-title">Tableau de bord<?php echo $event ? ' — ' . esc_html($event->name) : ''; ?></h1>
            
            <?php foreach ($messages as $msg): ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html($msg); ?></p></div>
            <?php endforeach; ?>
            <?php foreach ($warnings as $warn): ?>
                <div class="notice notice-warning is-dismissible"><p><?php echo esc_html($warn); ?></p></div>
            <?php endforeach; ?>
            <?php foreach ($errors as $err): ?>
                <div class="notice notice-error is-dismissible"><p><?php echo esc_html($err); ?></p></div>
            <?php endforeach; ?>
            
            <?php if (!$single_event && !empty($sorted_events)): ?>
            <form method="get" class="qrk-dashboard-selector">
                <input type="hidden" name="page" value="qr-kermesse-dashboard">
                <label for="qrk-dashboard-event-select"><strong>Événement :</strong></label>
                <select id="qrk-dashboard-event-select" name="event_id" onchange="this.form.submit()">
                    <option value="0">— Choisir un événement —</option>
                    <?php foreach ($sorted_events as $ev): ?>
                        <option value="<?php echo esc_attr($ev->id); ?>" <?php selected($selected_event, $ev->id); ?>>
                            <?php echo esc_html('#' . $ev->id . ' — ' . $ev->name . ($ev->status === 'ended' ? ' (terminé)' : ($ev->status === 'cancelled' ? ' (annulé)' : ''))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php endif; ?>
            
            <?php if (!$event): ?>
                <p>Sélectionnez un événement pour afficher le tableau de bord.</p>
            <?php else: ?>
            
            <?php if (intval($event->auto_inscription) === 0): ?>
                <div class="notice notice-warning qrk-dashboard-alert"><p>
                    L'auto-inscription est désactivée pour cet événement.
                    <a href="<?php echo esc_url(admin_url('admin.php?page=qr-kermesse-events&action=edit&event=' . intval($event->id))); ?>">Modifier dans les réglages de l'événement</a>
                </p></div>
            <?php endif; ?>
            <?php if ($expiring_codes > 0 || $exhausted_codes > 0): ?>
                <div class="notice notice-warning qrk-dashboard-alert"><p>
                    <?php
                    $parts = [];
                    if ($expiring_codes > 0) {
                        $parts[] = $expiring_codes . ' code(s) expirent dans moins de 7 jours';
                    }
                    if ($exhausted_codes > 0) {
                        $parts[] = $exhausted_codes . ' code(s) sont épuisés';
                    }
                    echo esc_html(implode(' et ', $parts) . '.'); ?>
                    <a href="<?php echo esc_url($codes_url . $event_link); ?>">Voir les codes d'inscription</a>
                </p></div>
            <?php endif; ?>
            
            <!-- Cartes de statistiques -->
            <div class="qrk-dashboard-cards">
                <a class="qrk-dashboard-card<?php echo $stats['pending_families'] > 0 ? ' qrk-dashboard-card-alert' : ''; ?>"
                   href="<?php echo esc_url($families_url . $event_link); ?>">
                    <span class="qrk-dashboard-card-number"><?php echo esc_html($stats['pending_families']); ?></span>
                    <span class="qrk-dashboard-card-label">Dossiers en attente de validation</span>
                </a>
                <a class="qrk-dashboard-card<?php echo $stats['pending_changes'] > 0 ? ' qrk-dashboard-card-alert' : ''; ?>"
                   href="<?php echo esc_url($families_url . $event_link); ?>">
                    <span class="qrk-dashboard-card-number"><?php echo esc_html($stats['pending_changes']); ?></span>
                    <span class="qrk-dashboard-card-label">Modifications en attente</span>
                </a>
                <a class="qrk-dashboard-card" href="<?php echo esc_url($families_url . $event_link); ?>">
                    <span class="qrk-dashboard-card-number"><?php echo esc_html($stats['approved_families']); ?></span>
                    <span class="qrk-dashboard-card-label">Familles approuvées</span>
                </a>
                <a class="qrk-dashboard-card" href="<?php echo esc_url($participants_url . $event_link); ?>">
                    <span class="qrk-dashboard-card-number"><?php echo esc_html($stats['participants']); ?></span>
                    <span class="qrk-dashboard-card-label">Participants total</span>
                </a>
                <a class="qrk-dashboard-card" href="<?php echo esc_url($codes_url . $event_link); ?>">
                    <span class="qrk-dashboard-card-number"><?php echo esc_html($stats['active_codes']); ?></span>
                    <span class="qrk-dashboard-card-label">Codes actifs</span>
                </a>
                <a class="qrk-dashboard-card" href="<?php echo esc_url($codes_url . $event_link); ?>">
                    <span class="qrk-dashboard-card-number"><?php echo esc_html($stats['remaining_uses']); ?></span>
                    <span class="qrk-dashboard-card-label">Inscriptions encore possibles</span>
                </a>
                <a class="qrk-dashboard-card" href="<?php echo esc_url($participants_url . $event_link); ?>">
                    <span class="qrk-dashboard-card-number"><?php echo esc_html($stats['places_used']); ?></span>
                    <span class="qrk-dashboard-card-label">Places utilisées</span>
                </a>
            </div>
            
            <div class="qrk-dashboard-columns">
                <div class="qrk-dashboard-col">
                    <!-- Actions rapides : en attente de validation -->
                    <div class="qrk-dashboard-section">
                        <h2>En attente de validation</h2>
                        <?php if (empty($pending_families)): ?>
                            <p class="qrk-dashboard-empty">Aucun dossier famille en attente. 👍</p>
                        <?php else: ?>
                            <table class="widefat striped qrk-dashboard-table">
                                <thead><tr>
                                    <th>Adulte 1</th>
                                    <th>Enfants</th>
                                    <th>Total</th>
                                    <th>École</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ($pending_families as $family): ?>
                                    <tr>
                                        <td><?php echo esc_html(trim($family->adult1_first_name . ' ' . $family->adult1_last_name)); ?></td>
                                        <td><?php echo esc_html($family->children_count); ?></td>
                                        <td><strong><?php echo esc_html($family->total); ?></strong></td>
                                        <td><?php echo esc_html($family->school ?: '—'); ?></td>
                                        <td><?php echo esc_html(mysql2date('d/m/Y H:i', $family->created_at)); ?></td>
                                        <td class="qrk-dashboard-actions">
                                            <form method="post" style="display:inline;" onsubmit="return confirm('Approuver ce dossier famille et créer le participant avec son QR code ?');">
                                                <?php wp_nonce_field('qr_kermesse_dashboard', 'qr_kermesse_dashboard_nonce'); ?>
                                                <input type="hidden" name="dashboard_action" value="approve">
                                                <input type="hidden" name="family_id" value="<?php echo esc_attr($family->id); ?>">
                                                <button type="submit" class="button button-primary button-small">Approuver</button>
                                            </form>
                                            <form method="post" style="display:inline;" onsubmit="return confirm('Rejeter ce dossier famille ?');">
                                                <?php wp_nonce_field('qr_kermesse_dashboard', 'qr_kermesse_dashboard_nonce'); ?>
                                                <input type="hidden" name="dashboard_action" value="reject">
                                                <input type="hidden" name="family_id" value="<?php echo esc_attr($family->id); ?>">
                                                <button type="submit" class="button button-small button-link-delete">Rejeter</button>
                                            </form>
                                            <a class="button button-small" href="<?php echo esc_url($families_url . $event_link); ?>">Voir</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php if ($stats['pending_families_total'] > count($pending_families)): ?>
                                <p class="qrk-dashboard-more">
                                    <a href="<?php echo esc_url($families_url . $event_link); ?>">Voir les <?php echo esc_html($stats['pending_families_total']); ?> dossiers</a>
                                </p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Modifications en attente -->
                    <div class="qrk-dashboard-section">
                        <h2>Modifications en attente</h2>
                        <?php if (empty($pending_changes_families)): ?>
                            <p class="qrk-dashboard-empty">Aucune modification proposée en attente.</p>
                        <?php else: ?>
                            <table class="widefat striped qrk-dashboard-table">
                                <thead><tr>
                                    <th>Dossier</th>
                                    <th>Adulte 1</th>
                                    <th>Proposée le</th>
                                    <th>Actions</th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ($pending_changes_families as $family): ?>
                                    <tr>
                                        <td><span style="background:#cfe2ff;color:#084298;padding:2px 8px;border-radius:4px;">Modification en attente</span></td>
                                        <td><?php echo esc_html(trim($family->adult1_first_name . ' ' . $family->adult1_last_name)); ?></td>
                                        <td><?php echo !empty($family->pending_changes_at) ? esc_html(mysql2date('d/m/Y H:i', $family->pending_changes_at)) : '—'; ?></td>
                                        <td class="qrk-dashboard-actions">
                                            <form method="post" style="display:inline;" onsubmit="return confirm('Appliquer ces modifications au dossier et au participant famille ?');">
                                                <?php wp_nonce_field('qr_kermesse_dashboard', 'qr_kermesse_dashboard_nonce'); ?>
                                                <input type="hidden" name="dashboard_action" value="apply_changes">
                                                <input type="hidden" name="family_id" value="<?php echo esc_attr($family->id); ?>">
                                                <button type="submit" class="button button-primary button-small">Appliquer</button>
                                            </form>
                                            <form method="post" style="display:inline;" onsubmit="return confirm('Rejeter ces modifications proposées ?');">
                                                <?php wp_nonce_field('qr_kermesse_dashboard', 'qr_kermesse_dashboard_nonce'); ?>
                                                <input type="hidden" name="dashboard_action" value="reject_changes">
                                                <input type="hidden" name="family_id" value="<?php echo esc_attr($family->id); ?>">
                                                <button type="submit" class="button button-small button-link-delete">Rejeter</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="qrk-dashboard-col">
                    <!-- Dernières inscriptions -->
                    <div class="qrk-dashboard-section">
                        <h2>Dernières inscriptions</h2>
                        <?php if (empty($latest_participants)): ?>
                            <p class="qrk-dashboard-empty">Aucun participant pour cet événement.</p>
                        <?php else: ?>
                            <table class="widefat striped qrk-dashboard-table">
                                <thead><tr>
                                    <th>Nom</th>
                                    <th>Email</th>
                                    <th>Total</th>
                                    <th>Source</th>
                                    <th>Statut</th>
                                    <th>Date</th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ($latest_participants as $participant):
                                    $sources = ['admin' => 'Admin', 'self' => 'Self', 'self_family' => 'Famille'];
                                    $statuses = ['registered' => 'Inscrit', 'checked_in' => 'Arrivé', 'cancelled' => 'Annulé'];
                                ?>
                                    <tr>
                                        <td><?php echo esc_html($participant->name); ?></td>
                                        <td><?php echo esc_html($participant->email); ?></td>
                                        <td><?php echo esc_html($participant->guest_quota); ?></td>
                                        <td><?php echo esc_html($sources[$participant->source] ?? $participant->source); ?></td>
                                        <td><?php echo esc_html($statuses[$participant->status] ?? $participant->status); ?></td>
                                        <td><?php echo esc_html(mysql2date('d/m/Y H:i', $participant->created_at)); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p class="qrk-dashboard-more">
                                <a href="<?php echo esc_url($participants_url . $event_link); ?>">Voir tous les participants</a>
                            </p>
                        <?php endif; ?>
                    </div>
                    
                    <!-- État des codes -->
                    <div class="qrk-dashboard-section">
                        <h2>État des codes</h2>
                        <?php if (empty($active_codes)): ?>
                            <p class="qrk-dashboard-empty">Aucun code actif pour cet événement.</p>
                        <?php else: ?>
                            <table class="widefat striped qrk-dashboard-table">
                                <thead><tr>
                                    <th>Code</th>
                                    <th>Groupe</th>
                                    <th>Usage</th>
                                    <th>Expiration</th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ($active_codes as $code):
                                    $max = max(intval($code->max_uses), 1);
                                    $pct = min(100, round(intval($code->used_count) / $max * 100));
                                ?>
                                    <tr>
                                        <td><code><?php echo esc_html($code->code); ?></code></td>
                                        <td><?php echo esc_html($code->label ?: '—'); ?></td>
                                        <td>
                                            <span class="qrk-dashboard-usage"><?php echo esc_html(intval($code->used_count) . '/' . intval($code->max_uses)); ?></span>
                                            <span class="qrk-dashboard-progress"><span class="qrk-dashboard-progress-bar" style="width:<?php echo esc_attr($pct); ?>%;"></span></span>
                                        </td>
                                        <td><?php echo !empty($code->expires_at) ? esc_html(mysql2date('d/m/Y', $code->expires_at)) : '—'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p class="qrk-dashboard-more">
                                <a href="<?php echo esc_url($codes_url . $event_link); ?>">Gérer les codes d'inscription</a>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }
    
    private function get_greeting() {
        $hour = (int) current_time('H');
        
        if ($hour < 12) {
            return 'Bonjour';
        } elseif ($hour < 18) {
            return 'Bon après-midi';
        } else {
            return 'Bonsoir';
        }
    }

    /**
     * Métriques rapides dans l'en-tête
     */
    private function display_quick_metrics() {
        if (!$this->database) {
            return;
        }
        
        $stats = $this->database->get_general_stats();
        ?>
        <div class="qr-kermesse-quick-metric">
            <div class="qr-kermesse-metric-number"><?php echo $stats['events_total']; ?></div>
            <div class="qr-kermesse-metric-label">Événements</div>
        </div>
        <div class="qr-kermesse-quick-metric">
            <div class="qr-kermesse-metric-number"><?php echo $stats['participants_total']; ?></div>
            <div class="qr-kermesse-metric-label">Participants</div>
        </div>
        <div class="qr-kermesse-quick-metric">
            <div class="qr-kermesse-metric-number"><?php echo $stats['quota_total']; ?></div>
            <div class="qr-kermesse-metric-label">Quota total</div>
        </div>
        <div class="qr-kermesse-quick-metric">
            <div class="qr-kermesse-metric-number"><?php echo $stats['scans_today']; ?></div>
            <div class="qr-kermesse-metric-label">Scans aujourd'hui</div>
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
        
        $stats = $this->database->get_general_stats();
        
        ?>
        <div class="qr-kermesse-stat-card qr-kermesse-stat-events">
            <div class="qr-kermesse-stat-icon">
                <span class="dashicons dashicons-calendar-alt"></span>
            </div>
            <div class="qr-kermesse-stat-content">
                <div class="qr-kermesse-stat-number"><?php echo $stats['events_total']; ?></div>
                <div class="qr-kermesse-stat-label">Événements</div>
                <?php if ($stats['events_active'] > 0): ?>
                    <div class="qr-kermesse-stat-detail">
                        <span class="qr-kermesse-badge qr-kermesse-badge-success"><?php echo $stats['events_active']; ?> actif(s)</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="qr-kermesse-stat-card qr-kermesse-stat-participants">
            <div class="qr-kermesse-stat-icon">
                <span class="dashicons dashicons-groups"></span>
            </div>
            <div class="qr-kermesse-stat-content">
                <div class="qr-kermesse-stat-number"><?php echo $stats['participants_total']; ?></div>
                <div class="qr-kermesse-stat-label">Participants</div>
                <?php if ($stats['participants_checked'] > 0): ?>
                    <div class="qr-kermesse-stat-detail">
                        <span class="qr-kermesse-badge qr-kermesse-badge-info"><?php echo $stats['participants_checked']; ?> présent(s)</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="qr-kermesse-stat-card qr-kermesse-stat-scans">
            <div class="qr-kermesse-stat-icon">
                <span class="dashicons dashicons-visibility"></span>
            </div>
            <div class="qr-kermesse-stat-content">
                <div class="qr-kermesse-stat-number"><?php echo $stats['scans_today']; ?></div>
                <div class="qr-kermesse-stat-label">Scans aujourd'hui</div>
                <div class="qr-kermesse-stat-detail">
                    <span class="qr-kermesse-badge qr-kermesse-badge-primary">Temps réel</span>
                </div>
            </div>
        </div>

        <div class="qr-kermesse-stat-card qr-kermesse-stat-quota">
            <div class="qr-kermesse-stat-icon">
                <span class="dashicons dashicons-tickets"></span>
            </div>
            <div class="qr-kermesse-stat-content">
                <div class="qr-kermesse-stat-number"><?php echo $stats['quota_total']; ?></div>
                <div class="qr-kermesse-stat-label">Quota total autorisé</div>
                <div class="qr-kermesse-stat-detail">
                    <span class="qr-kermesse-badge qr-kermesse-badge-warning">Invités max</span>
                </div>
            </div>
        </div>

        <?php
        // Calcul du taux de participation si possible
        if ($stats['participants_total'] > 0) {
            $participation_rate = round(($stats['participants_checked'] / $stats['participants_total']) * 100);
        } else {
            $participation_rate = 0;
        }
        ?>
        
        <div class="qr-kermesse-stat-card qr-kermesse-stat-rate">
            <div class="qr-kermesse-stat-icon">
                <span class="dashicons dashicons-chart-pie"></span>
            </div>
            <div class="qr-kermesse-stat-content">
                <div class="qr-kermesse-stat-number"><?php echo $participation_rate; ?>%</div>
                <div class="qr-kermesse-stat-label">Taux de participation</div>
                <div class="qr-kermesse-progress-bar">
                    <div class="qr-kermesse-progress-fill" style="width: <?php echo $participation_rate; ?>%"></div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Afficher l'activité récente
     */
    private function display_recent_activity() {
        if (!$this->database) {
            echo '<p>Base de données non disponible.</p>';
            return;
        }

        global $wpdb;
        $scans_table = $this->database->get_table_name('scans');
        $participants_table = $this->database->get_table_name('participants');
        $events_table = $this->database->get_table_name('events');
        $users_table = $wpdb->users;

        // Récupérer les 10 derniers scans
        $recent_scans = $this->database->get_results(
            "SELECT s.scanned_at, p.name as participant_name, e.name as event_name, u.display_name as scanner_name
             FROM $scans_table s
             JOIN $participants_table p ON s.participant_id = p.id
             JOIN $events_table e ON p.event_id = e.id
             LEFT JOIN $users_table u ON s.scanned_by = u.ID
             ORDER BY s.scanned_at DESC
             LIMIT 10"
        );

        if (empty($recent_scans)) {
            echo '<div class="qr-kermesse-empty-state">';
            echo '<span class="dashicons dashicons-clock"></span>';
            echo '<p>Aucune activité récente pour le moment.</p>';
            echo '</div>';
            return;
        }

        echo '<div class="qr-kermesse-activity-list">';
        foreach ($recent_scans as $scan) {
            $time_ago = human_time_diff(strtotime($scan->scanned_at), current_time('timestamp'));
            $scanner = $scan->scanner_name ?: 'Scanner automatique';
            
            echo '<div class="qr-kermesse-activity-item">';
            echo '<div class="qr-kermesse-activity-icon">';
            echo '<span class="dashicons dashicons-visibility"></span>';
            echo '</div>';
            echo '<div class="qr-kermesse-activity-content">';
            echo '<div class="qr-kermesse-activity-title">';
            echo '<strong>' . esc_html($scan->participant_name) . '</strong> scanné pour <em>' . esc_html($scan->event_name) . '</em>';
            echo '</div>';
            echo '<div class="qr-kermesse-activity-meta">';
            echo 'Par ' . esc_html($scanner) . ' • Il y a ' . $time_ago;
            echo '</div>';
            echo '</div>';
            echo '</div>';
        }
        echo '</div>';
    }
    
    /**
     * Page des événements
     */
    public function events_page() {
        // Gérer les actions
        $action = $_GET['action'] ?? 'list';
        $event_id = $_GET['id'] ?? 0;
        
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
            $table_name = $this->database->get_table_name('events');
            $query = "SELECT * FROM {$table_name} ORDER BY created_at DESC";
            $events = $this->database->get_results($query);
            
            // Ajouter les compteurs de participants
            for ($i = 0; $i < count($events); $i++) {
                $events[$i]->participant_count = $this->database->get_var(
                    "SELECT COUNT(*) FROM {$this->database->get_table_name('participants')} WHERE event_id = %d",
                    [$events[$i]->id]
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
        // Le traitement POST est maintenant géré dans handle_admin_actions()
        
        // Charger le template du formulaire
        $template_path = QR_KERMESSE_PATH . 'templates/event-form.php';
        if (file_exists($template_path)) {
            include $template_path;
        } else {
            echo '<div class="wrap"><h1>Formulaire d\'événement</h1><p>Template de formulaire non trouvé.</p></div>';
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
        
        // Protection contre les doubles soumissions
        $submission_id = sanitize_text_field($_POST['submission_id'] ?? '');
        if ($submission_id) {
            $recent_submission = get_transient('qr_kermesse_submission_' . $submission_id);
            if ($recent_submission) {
                // Redirection vers la page des événements si double soumission
                if (!$is_ajax) {
                    wp_redirect(admin_url('admin.php?page=qr-kermesse-events&message=already_saved'));
                    exit;
                }
                return new WP_Error('duplicate_submission', 'Soumission déjà traitée');
            }
            // Marquer cette soumission comme traitée pour 30 secondes
            set_transient('qr_kermesse_submission_' . $submission_id, true, 30);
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
            'auto_inscription' => isset($_POST['auto_inscription']) ? 1 : 0,
            'inscription_deadline' => !empty($_POST['inscription_deadline']) ? sanitize_text_field($_POST['inscription_deadline']) : null,
            'inscription_mode' => in_array($_POST['inscription_mode'] ?? 'family', ['family', 'simple'], true) ? ($_POST['inscription_mode'] === 'simple' ? 'simple' : 'family') : 'family',
            'family_guests_enabled' => isset($_POST['family_guests_enabled']) ? 1 : 0,
        ];
        
        // Validation des dates
        if (strtotime($data['date_end']) <= strtotime($data['date_start'])) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error"><p>La date de fin doit être après la date de début.</p></div>';
            });
            return new WP_Error('date_validation', 'La date de fin doit être après la date de début.');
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
            // Reprendre les participants d'un événement précédent (création uniquement)
            $copied_notice = '';
            if ($event_id === 0) {
                $source_event_id = intval($_POST['source_event_id'] ?? 0);
                if ($source_event_id > 0 && $source_event_id !== $new_event_id) {
                    $copy_result = $this->copy_participants($source_event_id, $new_event_id);
                    if (is_wp_error($copy_result)) {
                        $copied_notice = '&copy_error=' . rawurlencode($copy_result->get_error_message());
                    } else {
                        $copied_notice = '&copied=' . intval($copy_result['copied'])
                            . '&copied_families=' . intval($copy_result['families'])
                            . '&copied_failed=' . intval($copy_result['failed']);
                        if ($copy_result['failed'] > 0) {
                            $copied_notice .= '&copy_error=' . rawurlencode($copy_result['failed'] . ' participant(s) n\'ont pas pu être copiés (email déjà présent dans le nouvel événement ?). Détail dans le journal.');
                        }
                    }
                }
            }
            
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
                $ret = ['updated' => ($event_id > 0), 'created' => !($event_id > 0)];
                if ($copied_notice !== '') {
                    parse_str(ltrim($copied_notice, '&'), $copy_params);
                    $ret['copied'] = $copy_params;
                }
                return $ret;
            } else {
                $redirect_url = admin_url('admin.php?page=qr-kermesse-events&' . ($event_id > 0 ? 'updated=1' : 'created=1')) . $copied_notice;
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
     * Suppression en masse de participants (AJAX)
     */
    public function ajax_bulk_delete_participants() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permissions insuffisantes']);
        }

        $ids = isset($_POST['participant_ids']) ? array_map('intval', (array) $_POST['participant_ids']) : [];
        $ids = array_filter($ids);

        if (empty($ids)) {
            wp_send_json_error(['message' => 'Aucun participant sélectionné']);
        }

        $deleted = 0;
        $errors = [];
        foreach ($ids as $pid) {
            // Nettoyer les données liées
            $this->database->delete('scans', ['participant_id' => $pid]);
            $this->database->delete('participant_requests', ['participant_id' => $pid]);
            $this->database->delete('email_logs', ['participant_id' => $pid]);

            $result = $this->database->delete('participants', ['id' => $pid]);
            if ($result !== false && $result > 0) {
                $deleted++;
            } else {
                $errors[] = $pid;
            }
        }

        if ($deleted > 0 && empty($errors)) {
            wp_send_json_success(['message' => $deleted . ' participant(s) supprimé(s) avec succès']);
        } elseif ($deleted > 0) {
            wp_send_json_success(['message' => $deleted . ' participant(s) supprimé(s), ' . count($errors) . ' échec(s)']);
        } else {
            wp_send_json_error(['message' => 'Échec de la suppression : ' . $this->database->get_last_error()]);
        }
    }
    
    /**
     * Email de test simple (page config email)
     */
    public function ajax_test_email() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        $to = sanitize_email($_POST['test_email'] ?? '');
        if (!$to) {
            wp_send_json_error('Adresse email invalide');
        }
        require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email.php';
        $handler = QR_Kermesse_Email::get_instance();
        $ok = $handler->send_email(
            $to,
            'Test - QR Kermesse',
            '<p>Voici un email de test envoyé par QR Kermesse.</p><p>Si vous lisez ce message, l\'envoi fonctionne. ✓</p>',
            [],
            ['max_attempts' => 1]
        );
        if (!empty($ok['success'])) {
            wp_send_json_success(['message' => 'Email de test envoyé avec succès à ' . $to . '. Vérifiez la boîte (et les spams).']);
        }
        wp_send_json_error('Échec de l\'envoi : ' . ($ok['error'] ?? 'erreur inconnue'));
    }

    /**
     * Email de test avec template + QR code (page config email)
     */
    public function ajax_test_gmail_qr() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        $to = sanitize_email($_POST['test_email'] ?? '');
        if (!$to) {
            wp_send_json_error('Adresse email invalide');
        }
        $tpl_type = sanitize_key($_POST['template_type'] ?? 'welcome');
        if (!in_array($tpl_type, ['welcome', 'reminder', 'quota_approved', 'quota_refused'], true)) {
            $tpl_type = 'welcome';
        }
        require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email.php';
        $handler = QR_Kermesse_Email::get_instance();

        // Participant factice pour le rendu du template
        $participant = (object) [
            'id' => 0,
            'first_name' => 'Test',
            'name' => 'Participant de test',
            'email' => $to,
            'guest_quota' => 2,
            'qr_code' => 'TEST_' . strtoupper(wp_generate_password(8, false)),
            'date_start' => current_time('mysql'),
            'date_end' => date('Y-m-d H:i:s', strtotime(current_time('mysql') . ' +2 hours')),
            'event_name' => 'Événement de test',
            'location' => 'Lieu de test',
            'allow_guests' => 1,
            'require_approval' => 0,
        ];
        $qr = $handler->generate_qr_code_image($participant->qr_code);
        $qr_image = $qr ? $qr['url'] : '';
        $modification_link = home_url('/qr-modify?token=test');
        $body = $handler->process_email_variables(QR_Kermesse_Email_Template::default_body($tpl_type), $participant, $qr_image, $modification_link);
        $subject = $handler->process_email_variables(QR_Kermesse_Email_Template::default_subject($tpl_type), $participant, $qr_image, $modification_link);
        $ok = $handler->send_email($to, $subject, $body, [], ['max_attempts' => 1]);
        if (!empty($ok['success'])) {
            wp_send_json_success(['message' => 'Email de test (« ' . $tpl_type . ' ») envoyé à ' . $to . '.']);
        }
        wp_send_json_error('Échec de l\'envoi : ' . ($ok['error'] ?? 'erreur inconnue'));
    }

    /**
     * Page des participants
     */
    public function participants_page() {
        // Récupérer l'événement sélectionné
        $event_id = intval($_GET['event_id'] ?? 0);
        
        if (!$event_id) {
            // Auto-sélection comme les autres pages : un seul événement en cours
            // (actif ou brouillon — les terminés ne comptent pas) → on y va direct
            $open_events = $this->database->get_results(
                "SELECT id FROM {$this->database->get_table_name('events')} WHERE status IN ('draft', 'active') LIMIT 2"
            );
            if (is_countable($open_events) && count($open_events) === 1) {
                $event_id = intval($open_events[0]->id);
            }
        }
        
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
            
            // Récupérer les participants avec les statistiques de scan
            if (class_exists('QR_Kermesse_Participants')) {
                $participants_manager = QR_Kermesse_Participants::get_instance();
                $participants = $participants_manager->get_participants_by_event($event_id, ['limit' => 1000]);
            } else {
                // Fallback en cas de problème avec la classe
                $participants = $this->database->get_results(
                    "SELECT * FROM {$this->database->get_table_name('participants')} 
                     WHERE event_id = %d ORDER BY created_at DESC",
                    [$event_id]
                );
            }
            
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
        
        // Sélecteur d'événement toujours visible (changement rapide)
        $this->participants_event_selector($event_id);
        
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
    /**
     * Sélecteur d'événement simple (menu déroulant) — partagé sélection + vue liste.
     */
    private function participants_event_selector($selected_id = 0) {
        if (!$this->database) {
            return;
        }
        $events = $this->database->get_results(
            "SELECT * FROM {$this->database->get_table_name('events')} ORDER BY date_start DESC"
        );
        $is_embed = (($_GET['page'] ?? '') === 'qr-kermesse-validations');
        ?>
        <div class="qrk-card" style="margin-bottom:16px;">
            <div class="qrk-card-body" style="display:flex;gap:10px;align-items:center;">
                <?php if (empty($events)): ?>
                    <p style="margin:0;"><em>Aucun événement trouvé. <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=add'); ?>">Créer un événement</a></em></p>
                <?php else: ?>
                    <form method="get" style="display:flex;gap:10px;align-items:center;margin:0;">
                        <?php if ($is_embed): ?>
                            <input type="hidden" name="page" value="qr-kermesse-validations">
                            <input type="hidden" name="tab" value="participants">
                            <input type="hidden" name="embed" value="validations">
                        <?php else: ?>
                            <input type="hidden" name="page" value="qr-kermesse-participants">
                        <?php endif; ?>
                        <label for="qrk-participants-event" style="font-weight:600;font-size:13px;">Événement :</label>
                        <select name="event_id" id="qrk-participants-event" onchange="this.form.submit()" style="min-width:280px;">
                            <option value="0">— Choisir un événement —</option>
                            <?php foreach ($events as $event): ?>
                                <option value="<?php echo (int) $event->id; ?>" <?php selected($selected_id, $event->id); ?>><?php echo esc_html($event->name); ?> (<?php echo esc_html(date('d/m/Y', strtotime($event->date_start))); ?>, <?php echo esc_html(ucfirst($event->status)); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <noscript><button type="submit" class="button">Afficher</button></noscript>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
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
            <?php $this->participants_event_selector(0); ?>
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
     * Page unifiée « Validations » : dossiers famille en attente + modifications
     * proposées + demandes de quota dans une seule file, avec onglets.
     * Les actions réutilisent les méthodes existantes (approve_family,
     * apply_family_changes, reject_family_changes, …) ; les quotas passent par
     * l'endpoint AJAX validé qr_kermesse_approve_request (aucune réécriture).
     */
    public function validations_page() {
        if (!current_user_can('manage_options')) {
            wp_die('Permissions insuffisantes');
        }
        
        $database = QR_Kermesse_Database::get_instance();
        $database->update_database_structure();
        
        $messages = [];
        $errors = [];
        
        // ----- Dispatcher POST : dossiers + modifications (mêmes méthodes que la page dossiers) -----
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!wp_verify_nonce($_POST['qr_kermesse_families_nonce'] ?? '', 'qr_kermesse_families')) {
                $errors[] = 'Erreur de sécurité (nonce invalide).';
            } else {
                $action = sanitize_key($_POST['validations_action'] ?? '');
                
                // Sélection en masse : valeurs "family:ID" / "modification:ID" (les quotas sont traités en AJAX côté JS)
                $quota_msg = sanitize_text_field($_POST['quota_msg'] ?? '');
                if ($quota_msg !== '') {
                    $messages[] = $quota_msg;
                }
                if ($action === 'bulk_approve') {
                    $targets = array_map('trim', explode(',', sanitize_text_field($_POST['bulk_targets'] ?? '')));
                    $done = 0;
                    $fail = [];
                    foreach ($targets as $target) {
                        if (strpos($target, 'family:') === 0) {
                            $result = $this->approve_family(intval(substr($target, 7)));
                        } elseif (strpos($target, 'modification:') === 0) {
                            $result = $this->apply_family_changes(intval(substr($target, 13)));
                        } else {
                            continue;
                        }
                        if (is_wp_error($result)) {
                            $fail[] = $result->get_error_message();
                        } else {
                            $done++;
                        }
                    }
                    if ($done > 0) {
                        $messages[] = $done . ' élément(s) approuvé(s) / appliqué(s).';
                    }
                    foreach ($fail as $f) {
                        $errors[] = $f;
                    }
                } else {
                    // Actions unitaires : family_id est le dossier cible
                    $family_id = intval($_POST['family_id'] ?? 0);
                    $note = sanitize_textarea_field($_POST['admin_note'] ?? '');
                    
                    if ($action === 'approve') {
                        $result = $this->approve_family($family_id);
                        if (is_wp_error($result)) {
                            $errors[] = $result->get_error_message();
                        } else {
                            $messages[] = 'Dossier famille validé. Le participant famille a été créé et le QR code envoyé par email.';
                        }
                    } elseif ($action === 'reject') {
                        $result = $this->reject_family($family_id, $note);
                        if (is_wp_error($result)) {
                            $errors[] = $result->get_error_message();
                        } else {
                            $messages[] = 'Dossier famille rejeté.';
                        }
                    } elseif ($action === 'apply_changes') {
                        $result = $this->apply_family_changes($family_id);
                        if (is_wp_error($result)) {
                            $errors[] = $result->get_error_message();
                        } else {
                            $messages[] = 'Modification du parent appliquée au dossier.';
                        }
                    } elseif ($action === 'reject_changes') {
                        $result = $this->reject_family_changes($family_id, $note);
                        if (is_wp_error($result)) {
                            $errors[] = $result->get_error_message();
                        } else {
                            $messages[] = 'Modification du parent rejetée.';
                        }
                    }
                }
            }
        }
        
        // ----- Onglet actif -----
        // Onglets fusionnés : « Quotas » et « Participants » forment désormais « Suivi participants ».
        // (tab=quotas conservé pour compat des deep-links → affiché comme participants)
        $valid_tab = ($_GET['tab'] ?? '') === 'quotas' ? 'participants'
            : (in_array($_GET['tab'] ?? '', ['todo', 'families', 'participants', 'history'], true) ? $_GET['tab'] : 'todo');
        
        // ----- Données de la file unifiée -----
        $todo_rows = [];
        
        // Dossiers famille en attente
        $pending_families = $database->get_results(
            "SELECT f.*, e.name AS event_name FROM {$database->get_table_name('families')} f
             JOIN {$database->get_table_name('events')} e ON f.event_id = e.id
             WHERE f.status = 'pending'
             ORDER BY f.created_at DESC LIMIT 100"
        );
        foreach ((array) $pending_families as $f) {
            $todo_rows[] = ['kind' => 'family', 'data' => $f, 'sort_date' => $f->created_at];
        }
        
        // Modifications proposées sur dossiers approuvés
        $pending_modifications = $database->get_results(
            "SELECT f.*, e.name AS event_name FROM {$database->get_table_name('families')} f
             JOIN {$database->get_table_name('events')} e ON f.event_id = e.id
             WHERE f.pending_changes IS NOT NULL AND f.pending_changes != ''
             ORDER BY COALESCE(f.pending_changes_at, f.updated_at) DESC LIMIT 100"
        );
        foreach ((array) $pending_modifications as $f) {
            $todo_rows[] = ['kind' => 'modification', 'data' => $f, 'sort_date' => ($f->pending_changes_at ?? $f->updated_at)];
        }
        
        // Demandes de quota en attente
        $pending_quotas = $database->get_results(
            "SELECT pr.*, p.name AS participant_name, p.first_name, p.email AS participant_email,
                    p.guest_quota AS current_quota, e.name AS event_name, p.event_id
             FROM {$database->get_table_name('participant_requests')} pr
             JOIN {$database->get_table_name('participants')} p ON pr.participant_id = p.id
             JOIN {$database->get_table_name('events')} e ON p.event_id = e.id
             WHERE pr.status = 'pending'
             ORDER BY pr.created_at DESC LIMIT 100"
        );
        foreach ((array) $pending_quotas as $q) {
            $todo_rows[] = ['kind' => 'quota', 'data' => $q, 'sort_date' => $q->created_at];
        }
        
        // Tri global par date décroissante
        usort($todo_rows, function ($a, $b) {
            return strcmp($b['sort_date'] ?? '', $a['sort_date'] ?? '');
        });
        
        $counts = [
            'family' => count(array_filter($todo_rows, fn($r) => $r['kind'] === 'family')),
            'modification' => count(array_filter($todo_rows, fn($r) => $r['kind'] === 'modification')),
            'quota' => count(array_filter($todo_rows, fn($r) => $r['kind'] === 'quota')),
        ];
        
        // ----- Historique (lecture seule) -----
        $history_families = $database->get_results(
            "SELECT f.*, e.name AS event_name FROM {$database->get_table_name('families')} f
             JOIN {$database->get_table_name('events')} e ON f.event_id = e.id
             WHERE f.status != 'pending'
             ORDER BY COALESCE(f.decided_at, f.updated_at) DESC LIMIT 200"
        );
        $history_quotas = $database->get_results(
            "SELECT pr.*, p.name AS participant_name, p.first_name, p.email AS participant_email,
                    p.guest_quota AS current_quota, e.name AS event_name
             FROM {$database->get_table_name('participant_requests')} pr
             JOIN {$database->get_table_name('participants')} p ON pr.participant_id = p.id
             JOIN {$database->get_table_name('events')} e ON p.event_id = e.id
             WHERE pr.status != 'pending'
             ORDER BY pr.processed_at DESC LIMIT 200"
        );
        
        // Liste des événements pour le filtre
        $events_list = $database->get_results(
            "SELECT id, name, status FROM {$database->get_table_name('events')} ORDER BY id DESC LIMIT 100"
        );
        
        include QR_KERMESSE_PATH . 'templates/validations.php';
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
        // Vérification de sécurité
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        
        if (!$this->database) {
            wp_send_json_error('Base de données non disponible');
        }
        
        // Utiliser la classe Participants si disponible
        if (class_exists('QR_Kermesse_Participants')) {
            $participants = QR_Kermesse_Participants::get_instance();
            $result = $participants->add_participant($_POST);
            
            if ($result) {
                wp_send_json_success([
                    'message' => 'Participant ajouté avec succès',
                    'participant_id' => $result
                ]);
            } else {
                wp_send_json_error('Erreur lors de l\'ajout du participant');
            }
        } else {
            wp_send_json_error('Classe Participants non disponible');
        }
    }
    
    /**
     * Générer un code QR unique
     */
    private function generate_qr_code($event_id) {
        $prefix = 'QRK-' . $event_id . '-';
        $unique_part = strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));
        return $prefix . $unique_part;
    }
    
    /**
     * AJAX - Récupérer les données d'un participant
     */
    public function ajax_get_participant() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        
        $participant_id = intval($_POST['participant_id']);
        
        if (!$participant_id) {
            wp_send_json_error('ID participant manquant');
        }
        
        $participant = $this->database->get_row(
            "SELECT * FROM {$this->database->get_table_name('participants')} WHERE id = %d",
            [$participant_id]
        );
        
        if ($participant) {
            wp_send_json_success($participant);
        } else {
            wp_send_json_error('Participant introuvable');
        }
    }
    
    /**
     * AJAX - Obtenir le formulaire d'édition d'un participant
     * 
     * ⚠️  FONCTION CRITIQUE - NE PAS SUPPRIMER OU MODIFIER ⚠️
     * Cette fonction est essentielle pour le fonctionnement du modal de modification
     * des participants dans l'interface admin. Sa suppression rendrait impossible
     * la modification des participants via l'interface.
     * 
     * Utilisée par: templates/participants-list.php (fonction editParticipant)
     * Hook: wp_ajax_qr_kermesse_get_participant_edit_form
     * 
     * @since 2024-06-24 - Fonction restaurée après disparition
     * @critical Cette fonction ne doit jamais être supprimée
     */
    public function ajax_get_participant_edit_form() {
        // ⚠️ PROTECTION CRITIQUE ⚠️ - Ne pas modifier cette vérification
        if (!function_exists('check_ajax_referer')) {
            wp_send_json_error(['message' => 'Fonction WordPress manquante']);
            return;
        }
        
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permissions insuffisantes']);
        }
        
        $participant_id = intval($_POST['participant_id']);
        
        if (!$participant_id) {
            wp_send_json_error(['message' => 'ID participant manquant']);
        }
        
        $participant = $this->database->get_row(
            "SELECT * FROM {$this->database->get_table_name('participants')} WHERE id = %d",
            [$participant_id]
        );
        
        if (!$participant) {
            wp_send_json_error(['message' => 'Participant introuvable']);
        }
        
        // Obtenir les champs obligatoires pour cet événement
        $required_fields = ['email']; // Par défaut
        if (class_exists('QR_Kermesse_Participants')) {
            $required_fields = QR_Kermesse_Participants::get_instance()->get_required_fields($participant->event_id);
        }
        
        // Générer le HTML du formulaire
        ob_start();
        ?>
        <form id="edit-participant-form">
            <div style="margin-bottom: 18px;">
                <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                    Nom<?php if(in_array('name', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                </label>
                <input type="text" name="name" value="<?php echo esc_attr($participant->name); ?>" <?php if(in_array('name', $required_fields)) echo 'required'; ?>
                       style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
            </div>
            
            <div style="margin-bottom: 18px;">
                <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                    Prénom<?php if(in_array('first_name', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                </label>
                <input type="text" name="first_name" value="<?php echo esc_attr($participant->first_name); ?>" <?php if(in_array('first_name', $required_fields)) echo 'required'; ?>
                       style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
            </div>
            
            <div style="margin-bottom: 18px;">
                <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                    Email <span style="color: #e74c3c; font-weight: bold;">*</span>
                </label>
                <input type="email" name="email" value="<?php echo esc_attr($participant->email); ?>" required
                       style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
            </div>
            
            <div style="margin-bottom: 18px;">
                <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                    Téléphone<?php if(in_array('phone', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                </label>
                <input type="tel" name="phone" value="<?php echo esc_attr($participant->phone); ?>" <?php if(in_array('phone', $required_fields)) echo 'required'; ?>
                       style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
            </div>
            
            <div style="margin-bottom: 18px;">
                <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                    Adresse<?php if(in_array('address', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                </label>
                <textarea name="address" rows="2" <?php if(in_array('address', $required_fields)) echo 'required'; ?>
                          style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; resize: vertical; box-sizing: border-box; font-family: inherit;"><?php echo esc_textarea($participant->address); ?></textarea>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 18px;">
                <div>
                    <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                        Code postal<?php if(in_array('postal_code', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                    </label>
                    <input type="text" name="postal_code" value="<?php echo esc_attr($participant->postal_code); ?>" <?php if(in_array('postal_code', $required_fields)) echo 'required'; ?>
                           style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                        Ville<?php if(in_array('city', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                    </label>
                    <input type="text" name="city" value="<?php echo esc_attr($participant->city); ?>" <?php if(in_array('city', $required_fields)) echo 'required'; ?>
                           style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
                </div>
            </div>
            
            <div style="margin-bottom: 18px;">
                <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                    Quota d'invités
                </label>
                <input type="number" name="guest_quota" value="<?php echo esc_attr($participant->guest_quota); ?>" min="0" max="10"
                       style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
            </div>
            
            <div style="margin-bottom: 18px;">
                <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                    Statut
                </label>
                <select name="status" style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
                    <option value="registered" <?php selected($participant->status, 'registered'); ?>>Inscrit</option>
                    <option value="checked_in" <?php selected($participant->status, 'checked_in'); ?>>Présent</option>
                    <option value="cancelled" <?php selected($participant->status, 'cancelled'); ?>>Annulé</option>
                </select>
            </div>
            
            <input type="hidden" name="participant_id" value="<?php echo $participant->id; ?>">
            <input type="hidden" name="event_id" value="<?php echo $participant->event_id; ?>">
        </form>
        <?php
        $form_html = ob_get_clean();
        
        wp_send_json_success(['form_html' => $form_html]);
    }
    // ⚠️ FIN DE FONCTION CRITIQUE - ajax_get_participant_edit_form ⚠️
    // Cette fonction ne doit JAMAIS être supprimée ou déplacée
    // Elle est essentielle pour la modification des participants

    /**
     * AJAX - Mettre à jour un participant
     */
    public function ajax_update_participant() {
        // Vérifier le nonce (peut être différent pour les utilisateurs publics)
        $nonce_action = isset($_POST['modification_token']) ? 'qr_modify_quota' : 'qr_kermesse_admin';
        if (!wp_verify_nonce($_POST['nonce'], $nonce_action)) {
            wp_send_json_error('Nonce invalide');
        }
        
        $participant_id = intval($_POST['participant_id']);
        
        if (!$participant_id) {
            wp_send_json_error('ID participant manquant');
        }
        
        // Vérifier l'authentification : soit admin, soit token valide
        $has_admin_access = current_user_can('manage_options');
        $has_token_access = false;
        
        if (!$has_admin_access && isset($_POST['modification_token'])) {
            // Vérifier la validité du token
            $token = sanitize_text_field($_POST['modification_token']);
            $participant_data = $this->database->get_row(
                "SELECT id, modification_token, token_expires_at FROM {$this->database->get_table_name('participants')} 
                 WHERE id = %d AND modification_token = %s",
                [$participant_id, $token]
            );
            
            if ($participant_data && $participant_data->token_expires_at > current_time('mysql')) {
                $has_token_access = true;
                error_log("QR Kermesse: Token valide trouvé pour participant $participant_id");
            } else {
                error_log("QR Kermesse: Token invalide ou expiré pour participant $participant_id");
            }
        }
        
        if (!$has_admin_access && !$has_token_access) {
            wp_send_json_error('Permissions insuffisantes ou token invalide');
        }
        
        if (!$participant_id) {
            wp_send_json_error('ID participant manquant');
        }
        
        // Préparer les données à mettre à jour
        $data = [
            'name' => sanitize_text_field($_POST['name']),
            'first_name' => sanitize_text_field($_POST['first_name']),
            'email' => sanitize_email($_POST['email']),
            'phone' => sanitize_text_field($_POST['phone']),
            'address' => sanitize_textarea_field($_POST['address']),
            'postal_code' => sanitize_text_field($_POST['postal_code']),
            'city' => sanitize_text_field($_POST['city']),
            'guest_quota' => intval($_POST['guest_quota']),
            'status' => sanitize_text_field($_POST['status']),
            'updated_at' => current_time('mysql')
        ];
        
        // Validation
        if (empty($data['email'])) {
            wp_send_json_error('Email est obligatoire');
        }
        
        if (!is_email($data['email'])) {
            wp_send_json_error('Adresse email invalide');
        }
        
        // Vérifier l'unicité de l'email (sauf pour ce participant, et dans le même événement)
        $existing = $this->database->get_var(
            "SELECT id FROM {$this->database->get_table_name('participants')} 
             WHERE email = %s AND id != %d AND event_id = %d",
            [$data['email'], $participant_id, intval($_POST['event_id'])]
        );
        if ($existing) {
            wp_send_json_error('Cette adresse email est déjà utilisée par un autre participant pour cet événement');
        }
        
        $updated = $this->database->update(
            'participants',
            $data,
            ['id' => $participant_id]
        );
        
        if ($updated !== false) {
            wp_send_json_success(['message' => 'Participant modifié avec succès']);
        } else {
            wp_send_json_error('Erreur lors de la modification du participant');
        }
    }
    
    /**
     * AJAX - Supprimer un participant
     */
    public function ajax_delete_participant() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        
        $participant_id = intval($_POST['participant_id']);
        
        if (!$participant_id) {
            wp_send_json_error('ID participant manquant');
        }
        
        // Vérifier que le participant existe
        $participant = $this->database->get_row(
            "SELECT id, name, email FROM {$this->database->get_table_name('participants')} WHERE id = %d",
            [$participant_id]
        );
        
        if (!$participant) {
            wp_send_json_error('Participant introuvable');
        }
        
        // Supprimer également les scans et logs liés
        $this->database->delete('scans', ['participant_id' => $participant_id]);
        $this->database->delete('email_logs', ['participant_id' => $participant_id]);
        
        // Supprimer le participant
        $deleted = $this->database->delete('participants', ['id' => $participant_id]);
        
        if ($deleted) {
            wp_send_json_success([
                'message' => 'Participant supprimé avec succès',
                'participant' => $participant
            ]);
        } else {
            wp_send_json_error('Erreur lors de la suppression du participant');
        }
    }
    
    /**
     * ⚠️ MÉTHODE CRITIQUE - AJAX - Envoyer un email à un participant ⚠️
     * 
     * SYSTÈME UNIFIÉ D'ENVOI D'EMAILS AVEC PROTECTION :
     * - Verrouillage anti-conflit par participant/action
     * - Rate limiting (1 minute entre envois)
     * - Templates personnalisés par événement
     * - Gestion d'erreurs complète avec logs
     * - Variables dynamiques (QR, liens, données participant)
     * 
     * ⚠️ NE PAS MODIFIER SANS TESTS COMPLETS ⚠️
     * Toute modification peut affecter l'envoi d'emails d'accueil.
     */
    public function ajax_send_participant_email() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }
        
        // ⚠️ CORRECTION PROTECTION - Nettoyer les verrous expirés ⚠️
        $this->clean_expired_locks();
        
        $participant_id = intval($_POST['participant_id']);
        if (!$participant_id) {
            wp_send_json_error('ID participant manquant');
        }
        
        // ⚠️ CORRECTION PROTECTION - Acquérir le verrou ⚠️
        if (!$this->acquire_email_lock($participant_id, 'welcome')) {
            wp_send_json_error('Un email est déjà en cours d\'envoi pour ce participant. Veuillez patienter.');
        }
        
        // ⚠️ CORRECTION RATE LIMITING - Vérifier la fréquence d'envoi ⚠️
        // Renvoi forcé possible (force=1) : contourne la limite de 1 minute (admin uniquement)
        $force_resend = !empty($_POST['force']);
        if (!$force_resend && !$this->can_send_email($participant_id, 'welcome')) {
            $this->release_email_lock($participant_id, 'welcome');
            wp_send_json_error('Un email a été envoyé il y a moins d\'une minute à ce participant. Réessaie dans une minute (ou coche « Renvoyer »).');
        }
        
        try {
            // Récupérer le participant avec les données de l'événement
            $participant = $this->database->get_row(
                "SELECT p.*, e.name as event_name, e.location, e.date_start, e.date_end 
                 FROM {$this->database->get_table_name('participants')} p 
                 JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id 
                 WHERE p.id = %d",
                [$participant_id]
            );
            if (!$participant) {
                wp_send_json_error('Participant introuvable');
            }
            if (!is_email($participant->email)) {
                wp_send_json_error('Adresse email invalide pour ce participant');
            }
            
            // Charger le template d'accueil personnalisé (ou fallback défaut)
            require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email.php';
            $email_handler = QR_Kermesse_Email::get_instance();
            require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email-template.php';
            $email_template = new QR_Kermesse_Email_Template();
            $template = $email_template->get_by_event_type($participant->event_id, 'welcome');
            $template_body = $template ? $template->body : null;
            
            // ⚠️ CORRECTION - Générer le QR code image ⚠️
            $qr_image = $email_handler->generate_qr_code_image($participant->qr_code);
            
            // Générer le lien de modification
            $modification_link = home_url("/qr-modify?token=" . $email_handler->generate_modification_token($participant->id));
            
            // Remplacement des variables dynamiques via process_email_variables
            // Unification v3.0.12 : fallback = modèle affiché dans l'éditeur
            $body = $template_body
                ? $email_handler->process_email_variables($template_body, $participant, $qr_image, $modification_link)
                : $email_handler->process_email_variables(QR_Kermesse_Email_Template::default_body('welcome'), $participant, $qr_image, $modification_link);
            $subject = $template && !empty($template->subject)
                ? $email_handler->process_email_variables($template->subject, $participant, $qr_image, $modification_link)
                : $email_handler->process_email_variables(QR_Kermesse_Email_Template::default_subject('welcome'), $participant, $qr_image, $modification_link);
            
            // Envoi de l'email
            $result = $email_handler->send_email($participant->email, $subject, $body, [], ['max_attempts' => 1]);
            
            // Log dans la table email_logs
            $this->database->insert('email_logs', [
                'participant_id' => $participant->id,
                'event_id' => $participant->event_id,
                'type' => 'welcome',
                'status' => $result['success'] ? 'sent' : 'error',
                'sent_at' => current_time('mysql'),
                'error_message' => $result['success'] ? '' : ($result['error'] ?? '')
            ]);
            
            // Mettre à jour le statut d'envoi du participant
            if ($result['success']) {
                $this->database->update(
                    'participants',
                    [
                        'email_sent' => 1,
                        'email_sent_at' => current_time('mysql'),
                        'last_email_attempt' => current_time('mysql')
                    ],
                    ['id' => $participant_id]
                );
                wp_send_json_success([
                    'message' => 'Email envoyé avec succès à ' . $participant->email,
                    'participant' => $participant
                ]);
            } else {
                wp_send_json_error('Erreur lors de l\'envoi : ' . $result['error']);
            }
        } finally {
            // ⚠️ CORRECTION PROTECTION - Libérer le verrou ⚠️
            $this->release_email_lock($participant_id, 'welcome');
        }
    }

    /**
     * AJAX - Envoyer des emails (en masse, template d'accueil personnalisé)
     */
    public function ajax_send_emails() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }

        // Vérifier que les IDs de participants ont été fournis
        $participant_ids = $_POST['participant_ids'] ?? [];
        if (empty($participant_ids) || !is_array($participant_ids)) {
            wp_send_json_error('Aucun participant sélectionné');
        }

        // Charger les classes nécessaires
        require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email.php';
        require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email-template.php';
        
        $email_handler = QR_Kermesse_Email::get_instance();
        $email_template = new QR_Kermesse_Email_Template();
        
        $sent = 0;
        $errors = [];
        
        foreach ($participant_ids as $participant_id) {
            $participant_id = intval($participant_id);
            
            // Récupérer les données du participant avec l'événement
            $participant = $this->database->get_row(
                "SELECT p.*, e.name as event_name, e.location, e.date_start, e.date_end 
                 FROM {$this->database->get_table_name('participants')} p 
                 JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id 
                 WHERE p.id = %d",
                [$participant_id]
            );
            
            if (!$participant || !is_email($participant->email)) {
                $errors[] = "Participant ID {$participant_id} : email invalide";
                continue;
            }
            
            // Vérifier le rate limiting (optionnel) — sauf renvoi forcé
            if (empty($_POST['force']) && !$this->can_send_email($participant_id, 'welcome')) {
                $errors[] = "Participant {$participant->email} : email déjà envoyé récemment";
                continue;
            }
            
            // Acquérir un verrou pour éviter les doublons
            if (!$this->acquire_email_lock($participant_id, 'welcome')) {
                $errors[] = "Participant {$participant->email} : traitement en cours";
                continue;
            }
            
            try {
                // Récupérer le template personnalisé pour l'événement
                $template = $email_template->get_by_event_type($participant->event_id, 'welcome');
                
                // Générer le QR code
                $qr_image = $email_handler->generate_qr_code_image($participant->qr_code);
                
                // Générer le lien de modification
                $modification_link = home_url("/qr-modify?token=" . $email_handler->generate_modification_token($participant->id));
                
                // Préparer le contenu de l'email
                if ($template && !empty($template->body)) {
                    $body = $email_handler->process_email_variables($template->body, $participant, $qr_image, $modification_link);
                } else {
                    $body = $email_handler->get_email_template($participant, $qr_image);
                }
                
                // Préparer le sujet
                if ($template && !empty($template->subject)) {
                    $subject = $email_handler->process_email_variables($template->subject, $participant, $qr_image, $modification_link);
                } else {
                    $subject = 'Bienvenue à ' . $participant->event_name;
                }
                
                // Envoyer l'email
                $result = $email_handler->send_email($participant->email, $subject, $body, [], ['max_attempts' => 1]);
                
                // Logger l'envoi
                $this->database->insert('email_logs', [
                    'participant_id' => $participant->id,
                    'event_id' => $participant->event_id,
                    'type' => 'welcome',
                    'status' => $result['success'] ? 'sent' : 'error',
                    'sent_at' => current_time('mysql'),
                    'error_message' => $result['success'] ? '' : ($result['error'] ?? '')
                ]);
                
                if ($result['success']) {
                    // Mettre à jour le statut du participant
                    $this->database->update(
                        'participants',
                        [
                            'email_sent' => 1,
                            'email_sent_at' => current_time('mysql'),
                            'last_email_attempt' => current_time('mysql')
                        ],
                        ['id' => $participant_id]
                    );
                    $sent++;
                } else {
                    $errors[] = "Participant {$participant->email} : " . ($result['error'] ?? 'Erreur inconnue');
                }
                
            } catch (Exception $e) {
                $errors[] = "Participant {$participant->email} : " . $e->getMessage();
            } finally {
                // Libérer le verrou
                $this->release_email_lock($participant_id, 'welcome');
            }
        }
        
        // Préparer le message de résultat
        $message = "{$sent} email(s) envoyé(s) avec succès";
        if (!empty($errors)) {
            $message .= ". Erreurs : " . implode(', ', array_slice($errors, 0, 3));
            if (count($errors) > 3) {
                $message .= " (et " . (count($errors) - 3) . " autres)";
            }
        }
        
        wp_send_json_success(['message' => $message]);
    }

    /**
     * AJAX - Envoyer des emails de rappel aux participants sélectionnés
     */
    public function ajax_send_reminder_emails() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }

        // Vérifier que les IDs de participants ont été fournis
        $participant_ids = $_POST['participant_ids'] ?? [];
        if (empty($participant_ids) || !is_array($participant_ids)) {
            wp_send_json_error('Aucun participant sélectionné');
        }

        // Charger les classes nécessaires
        require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email.php';
        require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email-template.php';
        
        $email_handler = QR_Kermesse_Email::get_instance();
        $email_template = new QR_Kermesse_Email_Template();
        
        $sent = 0;
        $errors = [];
        
        foreach ($participant_ids as $participant_id) {
            $participant_id = intval($participant_id);
            
            // Récupérer les données du participant avec l'événement
            $participant = $this->database->get_row(
                "SELECT p.*, e.name as event_name, e.location, e.date_start, e.date_end 
                 FROM {$this->database->get_table_name('participants')} p 
                 JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id 
                 WHERE p.id = %d",
                [$participant_id]
            );
            
            if (!$participant || !is_email($participant->email)) {
                $errors[] = "Participant ID {$participant_id} : email invalide";
                continue;
            }
            
            // Vérifier le rate limiting pour les emails de rappel
            if (!$this->can_send_email($participant_id, 'reminder')) {
                $errors[] = "Participant {$participant->email} : email de rappel déjà envoyé récemment";
                continue;
            }
            
            // Acquérir un verrou pour éviter les doublons
            if (!$this->acquire_email_lock($participant_id, 'reminder')) {
                $errors[] = "Participant {$participant->email} : traitement en cours";
                continue;
            }
            
            try {
                // Récupérer le template de rappel personnalisé pour l'événement
                $template = $email_template->get_by_event_type($participant->event_id, 'reminder');
                
                // Générer le QR code
                $qr_image = $email_handler->generate_qr_code_image($participant->qr_code);
                
                // Générer le lien de modification
                $modification_link = home_url("/qr-modify?token=" . $email_handler->generate_modification_token($participant->id));
                
                // Préparer le contenu de l'email
                if ($template && !empty($template->body)) {
                    $body = $email_handler->process_email_variables($template->body, $participant, $qr_image, $modification_link);
                } else {
                    // Template par défaut = modèle de l'éditeur (unification v3.0.12)
                    $body = $email_handler->process_email_variables(QR_Kermesse_Email_Template::default_body('reminder'), $participant, $qr_image, $modification_link);
                }
                
                // Préparer le sujet
                if ($template && !empty($template->subject)) {
                    $subject = $email_handler->process_email_variables($template->subject, $participant, $qr_image, $modification_link);
                } else {
                    $subject = $email_handler->process_email_variables(QR_Kermesse_Email_Template::default_subject('reminder'), $participant, $qr_image, $modification_link);
                }
                
                // Envoyer l'email
                $result = $email_handler->send_email($participant->email, $subject, $body, [], ['max_attempts' => 1]);
                
                // Logger l'envoi
                $this->database->insert('email_logs', [
                    'participant_id' => $participant->id,
                    'event_id' => $participant->event_id,
                    'type' => 'reminder',
                    'status' => $result['success'] ? 'sent' : 'error',
                    'sent_at' => current_time('mysql'),
                    'error_message' => $result['success'] ? '' : ($result['error'] ?? '')
                ]);
                
                if ($result['success']) {
                    // Mettre à jour la dernière tentative d'envoi
                    $this->database->update(
                        'participants',
                        [
                            'last_email_attempt' => current_time('mysql')
                        ],
                        ['id' => $participant_id]
                    );
                    $sent++;
                } else {
                    $errors[] = "Participant {$participant->email} : " . ($result['error'] ?? 'Erreur inconnue');
                }
                
            } catch (Exception $e) {
                $errors[] = "Participant {$participant->email} : " . $e->getMessage();
            } finally {
                // Libérer le verrou
                $this->release_email_lock($participant_id, 'reminder');
            }
        }
        
        // Préparer le message de résultat
        $message = "{$sent} email(s) de rappel envoyé(s) avec succès";
        if (!empty($errors)) {
            $message .= ". Erreurs : " . implode(', ', array_slice($errors, 0, 3));
            if (count($errors) > 3) {
                $message .= " (et " . (count($errors) - 3) . " autres)";
            }
        }
        
        wp_send_json_success(['message' => $message]);
    }

    /**
     * AJAX - Importer un fichier CSV de participants
     */
    public function ajax_import_csv() {
        try {
            check_ajax_referer('qr_kermesse_admin', 'nonce');
            if (!current_user_can('manage_options')) {
                wp_send_json_error('Permissions insuffisantes');
            }

            // Vérifier qu'un fichier a été envoyé
            if (!isset($_FILES['csv_file'])) {
                wp_send_json_error('Aucun fichier CSV fourni');
            }

            // Vérifier l'event_id
            $event_id = intval($_POST['event_id'] ?? 0);
            if (!$event_id) {
                wp_send_json_error('ID d\'événement requis');
            }

            // Charger la classe d'import CSV
            $csv_import_file = QR_KERMESSE_PATH . 'includes/class-qr-kermesse-csv-import.php';
            if (!file_exists($csv_import_file)) {
                error_log("QR Kermesse: Fichier CSV import introuvable: $csv_import_file");
                wp_send_json_error('Fichier d\'import CSV introuvable');
            }
            
            require_once $csv_import_file;
            
            if (!class_exists('QR_Kermesse_CSV_Import')) {
                error_log("QR Kermesse: Classe QR_Kermesse_CSV_Import non trouvée après chargement");
                wp_send_json_error('Classe d\'import CSV non disponible');
            }
            
            $csv_import = QR_Kermesse_CSV_Import::get_instance();
            
            if (!$csv_import) {
                error_log("QR Kermesse: Impossible d'instancier QR_Kermesse_CSV_Import");
                wp_send_json_error('Impossible d\'initialiser l\'import CSV');
            }

            // Effectuer l'import
            $result = $csv_import->import_file($_FILES['csv_file'], [
                'event_id' => $event_id
            ]);

            if ($result['success']) {
                wp_send_json_success([
                    'message' => sprintf(
                        '%d participant(s) importé(s) sur %d ligne(s) traitée(s)', 
                        $result['imported'], 
                        $result['total_rows']
                    ),
                    'imported' => $result['imported'],
                    'total_rows' => $result['total_rows'],
                    'errors' => $result['errors']
                ]);
            } else {
                wp_send_json_error($result['message']);
            }
        } catch (Exception $e) {
            error_log("QR Kermesse: Erreur lors de l'import CSV: " . $e->getMessage());
            error_log("QR Kermesse: Stack trace: " . $e->getTraceAsString());
            wp_send_json_error('Erreur lors de l\'import: ' . $e->getMessage());
        }
    }

    /**
     * AJAX - Récupérer les détails des scans d'un participant
     */
    public function ajax_get_scan_details() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permissions insuffisantes');
        }

        $participant_id = intval($_POST['participant_id'] ?? 0);
        if (!$participant_id) {
            wp_send_json_error('ID participant requis');
        }

        // Récupérer les informations du participant
        $participant = $this->database->get_row(
            "SELECT p.*, e.name as event_name 
             FROM {$this->database->get_table_name('participants')} p 
             LEFT JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id 
             WHERE p.id = %d",
            [$participant_id]
        );

        if (!$participant) {
            wp_send_json_error('Participant non trouvé');
        }

        // Récupérer les scans du participant
        $scans = $this->database->get_results(
            "SELECT * FROM {$this->database->get_table_name('scans')} 
             WHERE participant_id = %d 
             ORDER BY scanned_at DESC",
            [$participant_id]
        );

        // Construire le HTML d'affichage
        $html = '<div style="padding: 10px;">';
        $html .= '<h4 style="margin-top: 0; color: #2c3e50;">🧑‍🤝‍🧑 ' . esc_html($participant->name);
        if ($participant->first_name) {
            $html .= ' ' . esc_html($participant->first_name);
        }
        $html .= '</h4>';

        $html .= '<div style="background: #f8f9fa; padding: 12px; border-radius: 6px; margin-bottom: 15px; border-left: 4px solid #2271b1;">';
        $html .= '<strong>📧 Email :</strong> ' . esc_html($participant->email) . '<br>';
        $html .= '<strong>🎫 Code QR :</strong> <code>' . esc_html($participant->qr_code) . '</code><br>';
        $html .= '<strong>👥 Quota invités :</strong> ' . intval($participant->guest_quota);
        $html .= '</div>';

        if (empty($scans)) {
            $html .= '<div style="text-align: center; padding: 20px; color: #6c757d; background: #f8f9fa; border-radius: 8px;">';
            $html .= '🔍 Aucun scan enregistré pour ce participant.';
            $html .= '</div>';
        } else {
            $html .= '<h5 style="color: #2c3e50; margin-bottom: 10px;">📊 Historique des scans (' . count($scans) . ')</h5>';
            $html .= '<div style="max-height: 300px; overflow-y: auto;">';
            
            foreach ($scans as $scan) {
                $scan_date = date('d/m/Y à H:i:s', strtotime($scan->scanned_at));
                $html .= '<div style="background: white; border: 1px solid #e9ecef; border-radius: 6px; padding: 10px; margin-bottom: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">';
                $html .= '<div style="display: flex; justify-content: space-between; align-items: center;">';
                $html .= '<div>';
                $html .= '<strong style="color: #28a745;">✅ Scan validé</strong><br>';
                $html .= '<small style="color: #6c757d;">🕒 ' . $scan_date . '</small>';
                if (!empty($scan->location)) {
                    $html .= '<br><small style="color: #6c757d;">📍 ' . esc_html($scan->location) . '</small>';
                }
                $html .= '</div>';
                if (!empty($scan->guests_count)) {
                    $html .= '<div style="background: #e8f4fd; color: #0066cc; padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold;">';
                    $html .= '👥 ' . intval($scan->guests_count) . ' invité(s)';
                    $html .= '</div>';
                }
                $html .= '</div>';
                $html .= '</div>';
            }
            $html .= '</div>';

            // Statistiques
            $total_guests_scanned = array_sum(array_column($scans, 'guests_count'));
            $html .= '<div style="background: #e8f4fd; padding: 12px; border-radius: 6px; margin-top: 15px; border-left: 4px solid #2196F3;">';
            $html .= '<strong>📈 Résumé :</strong><br>';
            $html .= '• Nombre total de scans : <strong>' . count($scans) . '</strong><br>';
            $html .= '• Total invités scannés : <strong>' . $total_guests_scanned . '</strong> / ' . intval($participant->guest_quota);
            $html .= '</div>';
        }

        $html .= '</div>';

        wp_send_json_success(['html' => $html]);
    }

    /**
     * Page de gestion des templates d'emails par événement
     */
    public function emails_page() {
        if (!$this->database) {
            echo '<div class="wrap"><h1>Erreur</h1><p>Base de données non disponible.</p></div>';
            return;
        }
        // Récupérer la liste des événements
        $events = $this->database->get_results(
            "SELECT * FROM {$this->database->get_table_name('events')} ORDER BY date_start DESC"
        );
        // Récupérer les templates d'emails (par type et par événement)
        $templates = $this->database->get_results(
            "SELECT * FROM {$this->database->get_table_name('email_templates')} ORDER BY event_id, type"
        );
        $templates_by_event = [];
        foreach ($templates as $tpl) {
            $templates_by_event[$tpl->event_id][$tpl->type] = $tpl;
        }
        ?>
        <div class="wrap qr-kermesse-admin">
            <h1>Gestion des templates d'emails</h1>
            <p>Configurez les modèles d'emails personnalisés pour chaque événement et chaque type d'email (accueil, rappel, etc.).</p>
            <?php if (empty($events)): ?>
                <p><em>Aucun événement trouvé.</em></p>
            <?php else: ?>
                <table class="widefat">
                    <thead>
                        <tr>
                            <th>Événement</th>
                            <th>Type d'email</th>
                            <th>Sujet</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($events as $event):
                            $event_templates = $templates_by_event[$event->id] ?? [];
                            foreach ([['welcome', 'Accueil'], ['reminder', 'Rappel']] as $type):
                                $tpl = $event_templates[$type[0]] ?? null;
                        ?>
                        <tr>
                            <td><?php echo esc_html($event->name); ?></td>
                            <td><?php echo esc_html($type[1]); ?></td>
                            <td><?php echo $tpl ? esc_html($tpl->subject) : '<em>Non défini</em>'; ?></td>
                            <td>
                                <a href="<?php echo admin_url('admin.php?page=qr-kermesse-emails&event_id=' . $event->id . '&type=' . $type[0]); ?>" class="button">Éditer</a>
                            </td>
                        </tr>
                        <?php endforeach; endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Page des utilisateurs scanner
     */
    public function scanner_users_page() {
        $template_path = QR_KERMESSE_PATH . 'templates/scanner-users.php';
        if (file_exists($template_path)) {
            include $template_path;
        } else {
            echo '<div class="wrap"><h1>Utilisateurs Scanner</h1><p>Template non trouvé.</p></div>';
        }
    }
    
    /**
     * ⚠️ MÉTHODE CRITIQUE - AJAX - Approuver ou rejeter une demande de quota ⚠️
     * 
     * SYSTÈME UNIFIÉ DE TRAITEMENT DES DEMANDES DE QUOTA :
     * - Mise à jour sécurisée du statut en base
     * - Envoi automatique d'email de notification
     * - Utilise le même système d'emails que ajax_send_participant_email
     * - Protection anti-conflit et rate limiting
     * - Templates personnalisés (quota_approved/quota_refused)
     * 
     * ⚠️ NE PAS MODIFIER SANS TESTS COMPLETS ⚠️
     * Cette méthode gère l'intégralité du workflow d'approbation.
     */
    public function ajax_approve_request() {
        check_ajax_referer('qr_kermesse_admin', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permissions insuffisantes']);
        }
        if (!$this->database) {
            wp_send_json_error(['message' => 'Base de données non disponible']);
        }
        
        // Récupérer les paramètres (compatibilité avec le JS existant)
        $request_action = sanitize_text_field($_POST['request_action'] ?? '');
        $request_id = intval($_POST['request_id'] ?? 0);
        
        // Log pour debug
        error_log('QR Kermesse AJAX: Paramètres reçus - action: ' . $request_action . ', request_id: ' . $request_id);
        
        if (empty($request_action) || !$request_id) {
            wp_send_json_error(['message' => 'Paramètres manquants (action ou request_id)']);
        }
        
        $valid_actions = ['approve', 'reject'];
        if (!in_array($request_action, $valid_actions)) {
            wp_send_json_error(['message' => 'Action invalide: ' . $request_action]);
        }
        
        $table = $this->database->get_table_name('participant_requests');
        $status = ($request_action === 'approve') ? 'approved' : 'rejected';
        
        // Vérifier que la demande existe et est en attente
        $existing_request = $this->database->get_row(
            "SELECT * FROM $table WHERE id = %d AND status = 'pending'", 
            [$request_id]
        );
        
        if (!$existing_request) {
            // Diagnostic v3.0.13 : dire si la demande existe et son statut réel + erreur SQL éventuelle
            $row_any = $this->database->get_row("SELECT id, status FROM $table WHERE id = %d", [$request_id]);
            $sql_error = $this->database->get_last_error();
            $diag = 'Demande #' . $request_id . ' : ';
            if ($row_any) {
                $diag .= 'existe avec le statut « ' . ($row_any->status ?: 'VIDE') . ' » (attendu : pending)';
            } else {
                $diag .= 'introuvable dans la table';
            }
            if ($sql_error) { $diag .= ' — erreur SQL : ' . $sql_error; }
            error_log('QR Kermesse AJAX: ' . $diag);
            wp_send_json_error(['message' => $diag]);
        }
        
        // Mettre à jour le statut de la demande
        $update_result = $this->database->update(
            'participant_requests',
            [
                'status' => $status,
                'processed_at' => current_time('mysql'),
                'processed_by' => get_current_user_id()
            ],
            ['id' => $request_id]
        );
        
        if ($update_result === false) {
            error_log('QR Kermesse: Erreur SQL lors de la mise à jour de la demande ' . $request_id . ': ' . $this->database->get_last_error());
            wp_send_json_error(['message' => 'Erreur SQL lors de la mise à jour: ' . $this->database->get_last_error()]);
        }
        
        // ⚠️ CORRECTION CRITIQUE : Mettre à jour le quota du participant si approuvé
        if ($status === 'approved') {
            $quota_update_result = $this->database->update(
                'participants',
                [
                    'guest_quota' => $existing_request->new_quota,
                    'updated_at' => current_time('mysql')
                ],
                ['id' => $existing_request->participant_id]
            );
            
            if ($quota_update_result === false) {
                error_log('QR Kermesse: Erreur SQL lors de la mise à jour du quota participant ' . $existing_request->participant_id . ': ' . $this->database->get_last_error());
                wp_send_json_error(['message' => 'Erreur lors de la mise à jour du quota: ' . $this->database->get_last_error()]);
            }
            
            error_log('QR Kermesse: Quota mis à jour pour participant ' . $existing_request->participant_id . ' : ' . $existing_request->old_quota . ' → ' . $existing_request->new_quota);
        }
        
        // Charger les classes email
        require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email.php';
        $email_handler = QR_Kermesse_Email::get_instance();
        require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email-template.php';
        $email_template = new QR_Kermesse_Email_Template();
        
        // Récupérer les données du participant et de l'événement
        $participant = $this->database->get_row(
            "SELECT p.*, e.name as event_name, e.location, e.date_start, e.date_end 
             FROM " . $this->database->get_table_name('participants') . " p 
             JOIN " . $this->database->get_table_name('events') . " e ON p.event_id = e.id 
             WHERE p.id = %d",
            [$existing_request->participant_id]
        );
        
        if (!$participant) {
            wp_send_json_error(['message' => 'Participant introuvable pour la demande ' . $request_id]);
        }
        
        $email_sent = false;
        $email_error = '';
        
        // ⚠️ CORRECTION PROTECTION - Nettoyer les verrous expirés et acquérir le verrou ⚠️
        $this->clean_expired_locks();
        if (!$this->acquire_email_lock($existing_request->participant_id, 'quota')) {
            wp_send_json_error(['message' => 'Un email est déjà en cours d\'envoi pour ce participant. Veuillez patienter.']);
        }
        
        // ⚠️ CORRECTION RATE LIMITING - Vérifier la fréquence d'envoi ⚠️
        $quota_type = ($status === 'approved') ? 'quota_approved' : 'quota_refused';
        if (!$this->can_send_email($existing_request->participant_id, $quota_type)) {
            $this->release_email_lock($existing_request->participant_id, 'quota');
            wp_send_json_error(['message' => 'Demande traitée, mais email de confirmation non envoyé : un email du même type a déjà été envoyé à ce participant il y a moins d\'une minute. Réessayez dans 1 minute ou utilisez « Renvoyer le mail » depuis la fiche participant.']);
        }
        
        try {
            if ($participant && is_email($participant->email)) {
                // ⚠️ CORRECTION UNIFICATION - Utiliser le même système que ajax_send_participant_email ⚠️
                
                // Choisir le template selon le statut
                $tpl_type = ($status === 'approved') ? 'quota_approved' : 'quota_refused';
            $tpl = $email_template->get_by_event_type($participant->event_id, $tpl_type);
            
            // Templates par défaut = mêmes modèles que l'éditeur (unification v3.0.12)
            $tpl_body = ($tpl && !empty($tpl->body)) ? $tpl->body : QR_Kermesse_Email_Template::default_body($tpl_type);
            $tpl_subject = ($tpl && !empty($tpl->subject)) ? $tpl->subject : QR_Kermesse_Email_Template::default_subject($tpl_type);
            
            // Utiliser la même classe email que ajax_send_participant_email
            require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email.php';
            $email_handler = QR_Kermesse_Email::get_instance();
            
            // Générer le QR code image avec la même méthode
            $qr_image = $email_handler->generate_qr_code_image($participant->qr_code);
            
            // Générer le lien de modification avec la même méthode
            $modification_link = home_url("/qr-modify?token=" . $email_handler->generate_modification_token($participant->id));
            
            // Utiliser process_email_variables pour la cohérence
            $body = $email_handler->process_email_variables($tpl_body, $participant, $qr_image, $modification_link);
            $subject = $email_handler->process_email_variables($tpl_subject, $participant, $qr_image, $modification_link);
            
            // Utiliser la méthode send_email unifiée
            $result = $email_handler->send_email($participant->email, $subject, $body, [], ['max_attempts' => 1]);
            $email_sent = $result['success'];
            $email_error = $email_sent ? '' : ($result['error'] ?? 'Erreur inconnue');
            
            // Log dans la table email_logs
            $this->database->insert('email_logs', [
                'participant_id' => $participant->id,
                'event_id' => $participant->event_id,
                'type' => $tpl_type,
                'status' => $email_sent ? 'sent' : 'error',
                'sent_at' => current_time('mysql'),
                'error_message' => $email_error
            ]);
            
            error_log('QR Kermesse: Email ' . ($email_sent ? 'envoyé' : 'échoué') . ' pour la demande ' . $request_id . ' vers ' . $participant->email . ($email_error ? ' - Erreur: ' . $email_error : ''));
            } else {
                $email_error = 'Participant ou email invalide';
                error_log('QR Kermesse: Participant introuvable ou email invalide pour la demande ' . $request_id);
            }
        } finally {
            // ⚠️ CORRECTION PROTECTION - Libérer le verrou ⚠️
            $this->release_email_lock($existing_request->participant_id, 'quota');
        }
        
        // Retourner la réponse de succès avec détails
        wp_send_json_success([
            'message' => 'Demande ' . $status . ' avec succès',
            'request_id' => $request_id,
            'status' => $status,
            'email_sent' => $email_sent,
            'email_error' => $email_error,
            'participant_email' => $participant ? $participant->email : 'N/A'
        ]);
    }
    
    /**
     * ⚠️ SYSTÈME DE PROTECTION - Rate limiting pour emails ⚠️
     * 
     * Empêche l'envoi trop fréquent d'emails au même participant.
     * Limite : 1 email par type par participant par minute.
     * 
     * ⚠️ NE PAS MODIFIER - PROTECTION CRITIQUE ⚠️
     */
    private function can_send_email($participant_id, $email_type = 'welcome') {
        // Vérifier la dernière tentative d'envoi
        $last_attempt = $this->database->get_var(
            "SELECT MAX(sent_at) FROM {$this->database->get_table_name('email_logs')} 
             WHERE participant_id = %d AND type = %s AND sent_at > %s",
            [$participant_id, $email_type, date('Y-m-d H:i:s', strtotime('-1 minute'))]
        );
        
        return empty($last_attempt); // Autoriser si aucun email envoyé dans la dernière minute
    }
    
    /**
     * ⚠️ SYSTÈME DE PROTECTION - Verrouillage anti-conflit ⚠️
     * 
     * Empêche l'envoi simultané d'emails pour le même participant.
     * Chaque participant/action a un verrou unique pendant 30 secondes max.
     * 
     * ⚠️ NE PAS MODIFIER - PROTECTION CRITIQUE ⚠️
     */
    private function acquire_email_lock($participant_id, $action = 'email') {
        $lock_key = $participant_id . '_' . $action;
        if (isset(self::$email_lock[$lock_key])) {
            return false; // Verrou déjà acquis
        }
        self::$email_lock[$lock_key] = time();
        return true;
    }
    
    /**
     * ⚠️ SYSTÈME DE PROTECTION - Libération de verrou ⚠️
     * 
     * Libère le verrou d'un participant après envoi d'email.
     * OBLIGATOIRE après chaque acquire_email_lock().
     * 
     * ⚠️ NE PAS MODIFIER - PROTECTION CRITIQUE ⚠️
     */
    private function release_email_lock($participant_id, $action = 'email') {
        $lock_key = $participant_id . '_' . $action;
        unset(self::$email_lock[$lock_key]);
    }
    
    /**
     * ⚠️ SYSTÈME DE PROTECTION - Nettoyage automatique des verrous ⚠️
     * 
     * Nettoie automatiquement les verrous expirés (> 30 secondes).
     * Évite les blocages permanents en cas d'erreur.
     * 
     * ⚠️ NE PAS MODIFIER - PROTECTION CRITIQUE ⚠️
     */
    private function clean_expired_locks() {
        $current_time = time();
        foreach (self::$email_lock as $key => $lock_time) {
            if (($current_time - $lock_time) > 30) {
                unset(self::$email_lock[$key]);
            }
        }
    }
    
    /**
     * Export PDF des participants sélectionnés
     */
    public function ajax_export_pdf() {
        // Vérification de sécurité avec nonce WordPress standard
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'qr_kermesse_admin')) {
            wp_send_json_error(['message' => __('Erreur de sécurité : vérification du nonce échouée.', 'qr-kermesse')]);
        }

        // Vérifier les permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permissions insuffisantes pour exporter les participants.', 'qr-kermesse')]);
        }

        // Récupérer les IDs des participants
        $participant_ids = isset($_POST['participant_ids']) ? 
            json_decode(stripslashes($_POST['participant_ids']), true) : [];

        if (empty($participant_ids) || !is_array($participant_ids)) {
            wp_send_json_error(['message' => __('Aucun participant sélectionné pour l’export.', 'qr-kermesse')]);
        }

        // Récupérer les données des participants, triés par nom
        global $wpdb;
        $table_name = $wpdb->prefix . 'qr_kermesse_participants';

        $ids_placeholder = implode(',', array_fill(0, count($participant_ids), '%d'));
        $query = $wpdb->prepare(
            "SELECT * FROM {$table_name} WHERE id IN ({$ids_placeholder}) ORDER BY name ASC",
            ...$participant_ids
        );
        
        $participants = $wpdb->get_results($query, OBJECT);

        if (empty($participants)) {
            wp_send_json_error(['message' => __('Aucun participant trouvé pour l’export.', 'qr-kermesse')]);
        }

        // Générer le PDF
        $this->generate_participants_pdf($participants);
        exit;
    }
    
    /**
     * Génère un PDF avec les informations des participants et leurs QR codes
     */
    private function generate_participants_pdf($participants) {
        // Charger la classe générateur PDF
        require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-pdf-generator.php';
        
        // Générer le nom du fichier
        $filename = 'participants_qr_' . date('Y-m-d_H-i-s') . '.pdf';
        
        // Utiliser le générateur PDF
        QR_Kermesse_PDF_Generator::generate_participants_pdf($participants, $filename);
    }
    
    /**
     * Page 'Codes d'inscription' : génération et gestion des codes
     * d'invitation pour l'auto-inscription des parents.
     */
    public function codes_page() {
        if (!current_user_can('manage_options')) {
            wp_die('Permissions insuffisantes');
        }
        
        $database = QR_Kermesse_Database::get_instance();
        $database->update_database_structure();
        
        $messages = [];
        $errors = [];
        
        // Traitement des actions POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = sanitize_text_field($_POST['codes_action'] ?? '');
            
            if (!wp_verify_nonce($_POST['qr_kermesse_codes_nonce'] ?? '', 'qr_kermesse_codes')) {
                $errors[] = 'Erreur de sécurité (nonce invalide).';
            } else {
                switch ($action) {
                    case 'generate':
                        $event_id = intval($_POST['event_id'] ?? 0);
                        $count = max(1, min(50, intval($_POST['count'] ?? 1)));
                        $max_uses = max(1, min(999, intval($_POST['max_uses'] ?? 1)));
                        $label = sanitize_text_field($_POST['label'] ?? '');
                        $expires_at = !empty($_POST['expires_at']) ? sanitize_text_field($_POST['expires_at']) : null;
                        
                        if (!$event_id) {
                            $errors[] = 'Veuillez sélectionner un événement.';
                        } else {
                            $created = 0;
                            for ($i = 0; $i < $count; $i++) {
                                $code = $database->generate_secure_token(12);
                                // Garantir l'unicité du code
                                $attempts = 0;
                                while ($attempts < 5 && $database->get_var(
                                    "SELECT id FROM {$database->get_table_name('registration_codes')} WHERE code = %s",
                                    [$code]
                                )) {
                                    $code = $database->generate_secure_token(12);
                                    $attempts++;
                                }
                                
                                $inserted = $database->insert('registration_codes', [
                                    'event_id' => $event_id,
                                    'code' => $code,
                                    'label' => $label,
                                    'max_uses' => $max_uses,
                                    'used_count' => 0,
                                    'active' => 1,
                                    'expires_at' => $expires_at,
                                    'created_at' => current_time('mysql'),
                                    'updated_at' => current_time('mysql')
                                ]);
                                if ($inserted) {
                                    $created++;
                                }
                            }
                            if ($created > 0) {
                                $messages[] = sprintf('%d code(s) d\'inscription généré(s).', $created);
                            } else {
                                $errors[] = 'Aucun code n\'a pu être généré.';
                            }
                        }
                        break;
                    
                    case 'toggle':
                        $code_id = intval($_POST['code_id'] ?? 0);
                        $current = $database->get_row(
                            "SELECT id, active FROM {$database->get_table_name('registration_codes')} WHERE id = %d",
                            [$code_id]
                        );
                        if ($current) {
                            $database->update('registration_codes',
                                ['active' => $current->active ? 0 : 1, 'updated_at' => current_time('mysql')],
                                ['id' => $code_id]
                            );
                            $messages[] = $current->active ? 'Code désactivé.' : 'Code activé.';
                        }
                        break;
                    
                    case 'delete':
                        $code_id = intval($_POST['code_id'] ?? 0);
                        if ($database->delete('registration_codes', ['id' => $code_id])) {
                            $messages[] = 'Code supprimé.';
                        } else {
                            $errors[] = 'Suppression impossible.';
                        }
                        break;

                    case 'update':
                        $code_id = intval($_POST['code_id'] ?? 0);
                        $current = $database->get_row(
                            "SELECT id, max_uses, used_count FROM {$database->get_table_name('registration_codes')} WHERE id = %d",
                            [$code_id]
                        );
                        if (!$current) {
                            $errors[] = 'Code introuvable.';
                        } else {
                            $new_max = intval($_POST['max_uses'] ?? 0);
                            if ($new_max < max(1, intval($current->used_count))) {
                                $errors[] = 'Le nombre d\'utilisations doit être au moins égal aux utilisations déjà consommées ('
                                    . intval($current->used_count) . ').';
                            } else {
                                $new_max = min($new_max, 9999);
                                $database->update('registration_codes',
                                    ['max_uses' => $new_max, 'updated_at' => current_time('mysql')],
                                    ['id' => $code_id]
                                );
                                $messages[] = 'Utilisations max du code mises à jour : ' . intval($current->used_count) . ' / ' . $new_max . '.';
                            }
                        }
                        break;
                }
            }
        }
        
        // Sélecteur d'événement
        $selected_event = isset($_GET['event_id']) ? intval($_GET['event_id']) : 0;
        $events = $database->get_results(
            "SELECT id, name, date_start, status, auto_inscription, inscription_deadline
             FROM {$database->get_table_name('events')}
             ORDER BY id DESC
             LIMIT 200"
        );

        // Auto-sélection : un seul événement en cours (actif ou brouillon) → pas de sélecteur
        $open_events = array_values(array_filter($events, function($e) {
            return in_array($e->status ?? 'active', ['draft', 'active'], true);
        }));
        $single_event = (count($open_events) === 1) ? $open_events[0] : null;
        if ($single_event) {
            $selected_event = intval($single_event->id);
        }

        $codes = [];
        if ($selected_event) {
            $codes = $database->get_results(
                "SELECT * FROM {$database->get_table_name('registration_codes')}
                 WHERE event_id = %d
                 ORDER BY id DESC
                 LIMIT 500",
                [$selected_event]
            );
        }
        
        $codes_url = admin_url('admin.php?page=qr-kermesse-codes');
        ?>
        <div class="wrap">
            <h1>Codes d'inscription<?php echo $selected_event && $single_event ? ' — ' . esc_html($single_event->name) : ''; ?></h1>
            <p>Les codes d'inscription permettent aux parents de s'inscrire eux-mêmes via l'adresse
               <code><?php echo esc_url(home_url('/?inscription_kermesse=CODE')); ?></code>.</p>
            
            <?php foreach ($messages as $msg): ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html($msg); ?></p></div>
            <?php endforeach; ?>
            <?php foreach ($errors as $err): ?>
                <div class="notice notice-error is-dismissible"><p><?php echo esc_html($err); ?></p></div>
            <?php endforeach; ?>
            
            <?php if (!$single_event): ?>
            <form method="get">
                <input type="hidden" name="page" value="qr-kermesse-codes">
                <label for="event-select"><strong>Événement :</strong></label>
                <select id="event-select" name="event_id" onchange="this.form.submit()">
                    <option value="0">— Choisir un événement —</option>
                    <?php foreach ($events as $ev): ?>
                        <option value="<?php echo esc_attr($ev->id); ?>" <?php selected($selected_event, $ev->id); ?>>
                            <?php echo esc_html('#' . $ev->id . ' — ' . $ev->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php endif; ?>
            
            <?php if ($selected_event): ?>
            <h2>Générer des codes</h2>
            <form method="post" style="background:#fff;border:1px solid #ccd0d4;padding:15px;max-width:900px;">
                <?php wp_nonce_field('qr_kermesse_codes', 'qr_kermesse_codes_nonce'); ?>
                <input type="hidden" name="codes_action" value="generate">
                <input type="hidden" name="event_id" value="<?php echo esc_attr($selected_event); ?>">
                <table class="form-table">
                    <tr>
                        <th><label for="codes-count">Nombre de codes</label></th>
                        <td><input type="number" id="codes-count" name="count" value="1" min="1" max="50" class="small-text"> (1 à 50)</td>
                    </tr>
                    <tr>
                        <th><label for="codes-max-uses">Utilisations max par code</label></th>
                        <td><input type="number" id="codes-max-uses" name="max_uses" value="1" min="1" max="999" class="small-text"> (jusqu'à 999 pour un code par groupe scolaire)</td>
                    </tr>
                    <tr>
                        <th><label for="codes-label">Groupe scolaire (label)</label></th>
                        <td><input type="text" id="codes-label" name="label" class="regular-text" placeholder="Ex : Alphonse Daudet"></td>
                    </tr>
                    <tr>
                        <th><label for="codes-expires">Expiration (optionnel)</label></th>
                        <td><input type="datetime-local" id="codes-expires" name="expires_at"></td>
                    </tr>
                </table>
                <?php submit_button('Générer les codes', 'primary', 'submit', false); ?>
            </form>
            
            <h2>Codes de l'événement</h2>
            <?php
            // Résumé : codes valides + capacité restante
            $active_codes = array_filter($codes, function($c) { return (int)$c->active === 1; });
            $remaining = 0;
            foreach ($codes as $c) {
                if ((int)$c->active === 1) $remaining += max(0, (int)$c->max_uses - (int)$c->used_count);
            }
            echo '<p><strong>' . count($active_codes) . ' code(s) valide(s)</strong> pour cet événement — ' .
                 '<strong>' . $remaining . ' inscription(s)</strong> encore possibles avant épuisement.</p>';

            // Texte prêt à copier dans l'email aux familles (par code actif)
            if (!empty($active_codes)):
                $email_text = '';
                foreach ($active_codes as $c) {
                    $link = home_url('/?inscription_kermesse=' . rawurlencode($c->code));
                    $email_text .= "Inscription en ligne : " . $link . "\nCode d'invitation : " . $c->code . " (" . ($c->label ?: 'groupe scolaire') . ")\n\n";
                }
                ?>
                <h2>📧 Texte à copier dans votre email aux familles</h2>
                <textarea id="qrk-email-snippet" rows="6" style="width:100%;max-width:900px;font-family:monospace;" readonly
                          onclick="this.select(); document.execCommand('copy');"><?php echo esc_textarea(trim($email_text)); ?></textarea>
                <p class="description">Cliquez dans la boîte pour tout copier. Envoyez-le aux familles (mail, WhatsApp…).</p>
            <?php endif; ?>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Lien d'invitation</th>
                        <th>Groupe scolaire</th>
                        <th>Utilisations</th>
                        <th>Statut</th>
                        <th>Expiration</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($codes)): ?>
                    <tr><td colspan="7">Aucun code pour cet événement.</td></tr>
                <?php else: ?>
                    <?php foreach ($codes as $code):
                        $code_link = home_url('/?inscription_kermesse=' . rawurlencode($code->code));
                    ?>
                    <tr>
                        <td>
                            <code style="font-size:14px;font-weight:bold;"><?php echo esc_html($code->code); ?></code>
                            <button type="button" class="button button-small qr-copy-code" data-code="<?php echo esc_attr($code->code); ?>"
                                    title="Copier le code">📋 Copier</button>
                        </td>
                        <td style="max-width:320px;">
                            <span class="qrk-code-link" style="display:inline-block;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:middle;"><?php echo esc_html($code_link); ?></span>
                            <?php if ((int) $code->active === 1): ?>
                            <button type="button" class="button button-small qr-copy-link" data-link="<?php echo esc_attr($code_link); ?>"
                                    title="Copier le lien complet">📋 Copier le lien</button>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html($code->label ?: '—'); ?></td>
                        <td>
                            <form method="post" style="display:inline-flex;align-items:center;gap:4px;" onsubmit="return true;">
                                <?php wp_nonce_field('qr_kermesse_codes', 'qr_kermesse_codes_nonce'); ?>
                                <input type="hidden" name="codes_action" value="update">
                                <input type="hidden" name="code_id" value="<?php echo esc_attr($code->id); ?>">
                                <input type="number" name="max_uses" value="<?php echo esc_attr($code->max_uses); ?>"
                                       min="<?php echo esc_attr(max(1, intval($code->used_count))); ?>" max="9999"
                                       style="width:70px;" class="small-text"
                                       title="Utilisations max (déjà consommées : <?php echo esc_attr($code->used_count); ?>)">
                                / <?php echo esc_html($code->used_count); ?>
                                <button type="submit" class="button button-small" title="Enregistrer le nouveau nombre d'utilisations">💾</button>
                            </form>
                        </td>
                        <td>
                            <?php if ($code->active): ?>
                                <span style="color:#00a32a;">✔ Actif</span>
                            <?php else: ?>
                                <span style="color:#d63638;">✖ Désactivé</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html($code->expires_at ?: 'Jamais'); ?></td>
                        <td>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Confirmer cette action ?');">
                                <?php wp_nonce_field('qr_kermesse_codes', 'qr_kermesse_codes_nonce'); ?>
                                <input type="hidden" name="codes_action" value="toggle">
                                <input type="hidden" name="code_id" value="<?php echo esc_attr($code->id); ?>">
                                <button type="submit" class="button button-small">
                                    <?php echo $code->active ? 'Désactiver' : 'Activer'; ?>
                                </button>
                            </form>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Supprimer ce code ? Cette action est définitive.');">
                                <?php wp_nonce_field('qr_kermesse_codes', 'qr_kermesse_codes_nonce'); ?>
                                <input type="hidden" name="codes_action" value="delete">
                                <input type="hidden" name="code_id" value="<?php echo esc_attr($code->id); ?>">
                                <button type="submit" class="button button-small button-link-delete">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p>Sélectionnez un événement pour générer et gérer ses codes d'inscription.</p>
            <?php endif; ?>
        </div>
        
        <script>
        function qrkCopyText(text, btn) {
            function done() {
                var old = btn.textContent;
                btn.textContent = '✔ Copié';
                setTimeout(function() { btn.textContent = old; }, 1500);
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done);
            } else {
                var tmp = document.createElement('textarea');
                tmp.value = text;
                tmp.style.position = 'fixed';
                tmp.style.opacity = '0';
                document.body.appendChild(tmp);
                tmp.select();
                document.execCommand('copy');
                document.body.removeChild(tmp);
                done();
            }
        }
        document.querySelectorAll('.qr-copy-code').forEach(function(btn) {
            btn.addEventListener('click', function() {
                qrkCopyText(this.getAttribute('data-code'), this);
            });
        });
        document.querySelectorAll('.qr-copy-link').forEach(function(btn) {
            btn.addEventListener('click', function() {
                qrkCopyText(this.getAttribute('data-link'), this);
            });
        });
        </script>
        <?php
    }
    
    /**
     * Page 'Inscriptions à valider' : dossiers famille en attente de validation.
     * Approbation = création d'UN participant famille (un seul QR pour toute la famille).
     */
    public function families_page() {
        if (!current_user_can('manage_options')) {
            wp_die('Permissions insuffisantes');
        }
        
        $database = QR_Kermesse_Database::get_instance();
        $database->update_database_structure();
        
        $messages = [];
        $warnings = [];
        $errors = [];
        $edit_family_id = 0;
        
        // Traitement des actions POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!current_user_can('manage_options')) {
                $errors[] = 'Permissions insuffisantes.';
            } elseif (!wp_verify_nonce($_POST['qr_kermesse_families_nonce'] ?? '', 'qr_kermesse_families')) {
                $errors[] = 'Erreur de sécurité (nonce invalide).';
            } else {
                $action = sanitize_key($_POST['families_action'] ?? '');
                $family_id = intval($_POST['family_id'] ?? 0);
                
                if ($action === 'approve') {
                    $result = $this->approve_family($family_id);
                    if (is_wp_error($result)) {
                        $errors[] = $result->get_error_message();
                    } else {
                        $messages[] = 'Dossier famille approuvé. Le participant famille a été créé et le QR code envoyé par email.';
                        if (!empty($result['email_failed'])) {
                            $warnings[] = 'L\'approbation est enregistrée, MAIS l\'envoi de l\'email avec le QR code a échoué '
                                . 'pour ' . $result['email'] . '. Veuillez renvoyer l\'email depuis la liste des participants.';
                        }
                    }
                } elseif ($action === 'reject') {
                    $note = sanitize_textarea_field($_POST['admin_note'] ?? '');
                    $result = $this->reject_family($family_id, $note);
                    if (is_wp_error($result)) {
                        $errors[] = $result->get_error_message();
                    } else {
                        $messages[] = 'Dossier famille rejeté. Aucun email automatique n\'a été envoyé.';
                    }
                } elseif ($action === 'apply_changes') {
                    $result = $this->apply_family_changes($family_id);
                    if (is_wp_error($result)) {
                        $errors[] = $result->get_error_message();
                    } else {
                        $messages[] = 'Modifications appliquées : le dossier et le participant famille ont été mis à jour (nouveau total : ' . $result['total'] . ' personnes).';
                    }
                } elseif ($action === 'reject_changes') {
                    $note = sanitize_textarea_field($_POST['admin_note'] ?? '');
                    $result = $this->reject_family_changes($family_id, $note);
                    if (is_wp_error($result)) {
                        $errors[] = $result->get_error_message();
                    } else {
                        $messages[] = 'Modifications proposées rejetées. Les données approuvées restent inchangées et aucun email n\'a été envoyé.';
                    }
                } elseif ($action === 'edit_save') {
                    $result = $this->edit_family($family_id, $_POST);
                    if (is_wp_error($result)) {
                        $errors[] = $result->get_error_message();
                        $edit_family_id = $family_id; // rouvrir le formulaire avec le message
                    } else {
                        // Succès : notice en page (le redirect PRG est impossible dans une page admin WP, headers déjà envoyés)
                        $msg = 'Dossier famille mis à jour. Nouveau total : ' . intval($result['total']) . ' personnes.';
                        if ($result['status'] === 'approved') {
                            $msg .= $result['participant_updated']
                                ? ' Le participant famille (QR code) a été synchronisé.'
                                : ' ATTENTION : le participant famille lié n\'a pas pu être synchronisé — vérifiez son quota.';
                            if (!empty($result['email_changed'])) {
                                $msg .= ' L\'email a changé : pensez à renvoyer le QR code depuis la liste des participants.';
                            }
                        }
                        $messages[] = $msg;
                        unset($_GET['edit_family']); // fermer le formulaire
                    }
                } elseif ($action === 'delete') {
                    $result = $this->delete_family($family_id);
                    if (is_wp_error($result)) {
                        $errors[] = $result->get_error_message();
                    } else {
                        $messages[] = 'Dossier famille supprimé'
                            . ($result['participant_removed'] ? ' et participant famille retiré.' : '.');
                    }
                } elseif ($action === 'bulk_approve') {
                    $raw_ids = is_array($_POST['family_ids'] ?? null) ? $_POST['family_ids'] : explode(',', (string) ($_POST['family_ids'] ?? ''));
                    $ids = array_filter(array_map('intval', (array) $raw_ids));
                    $approved = 0;
                    $failed = [];
                    foreach ($ids as $id) {
                        $row = $database->get_row(
                            "SELECT status FROM {$database->get_table_name('families')} WHERE id = %d",
                            [$id]
                        );
                        if (!$row || $row->status !== 'pending') {
                            continue; // ignore silencieusement les dossiers non pending
                        }
                        $result = $this->approve_family($id);
                        if (is_wp_error($result)) {
                            $failed[] = '#' . $id;
                        } else {
                            $approved++;
                            if (!empty($result['email_failed'])) {
                                $warnings[] = 'Approbation du dossier #' . $id . ' enregistrée, MAIS l\'envoi de l\'email a échoué pour ' . $result['email'] . '.';
                            }
                        }
                    }
                    if ($approved > 0) {
                        $messages[] = $approved . ' dossier(s) approuvé(s).';
                    }
                    if (!empty($failed)) {
                        $errors[] = 'Échec pour : ' . implode(', ', $failed) . '.';
                    }
                    if ($approved === 0 && empty($failed)) {
                        $warnings[] = 'Aucun dossier en attente parmi la sélection.';
                    }
                } elseif ($action === 'bulk_delete') {
                    $raw_ids = is_array($_POST['family_ids'] ?? null) ? $_POST['family_ids'] : explode(',', (string) ($_POST['family_ids'] ?? ''));
                    $ids = array_filter(array_map('intval', (array) $raw_ids));
                    $deleted = 0;
                    $removed = 0;
                    foreach ($ids as $id) {
                        $result = $this->delete_family($id);
                        if (is_wp_error($result)) {
                            continue;
                        }
                        $deleted++;
                        if ($result['participant_removed']) {
                            $removed++;
                        }
                    }
                    if ($deleted > 0) {
                        $messages[] = sprintf('%d dossier(s) supprimé(s), %d participant(s) retiré(s).', $deleted, $removed);
                    } else {
                        $warnings[] = 'Aucun dossier supprimé.';
                    }
                }
            }
        }
        
        // Sélecteur d'événement
        $selected_event = isset($_GET['event_id']) ? intval($_GET['event_id']) : 0;
        $events = $database->get_results(
            "SELECT id, name, date_start, status FROM {$database->get_table_name('events')} ORDER BY id DESC LIMIT 200"
        );

        // Auto-sélection : un seul événement en cours (actif ou brouillon) → pas de sélecteur
        $open_events = array_values(array_filter($events, function($e) {
            return in_array($e->status ?? 'active', ['draft', 'active'], true);
        }));
        $single_event = (count($open_events) === 1) ? $open_events[0] : null;
        if ($single_event) {
            $selected_event = intval($single_event->id);
        }

        $families = [];
        if ($selected_event) {
            $families = $database->get_results(
                "SELECT * FROM {$database->get_table_name('families')} WHERE event_id = %d ORDER BY status ASC, id DESC LIMIT 500",
                [$selected_event]
            );
            // Charger les enfants, les invités nommés et calculer le total de personnes de chaque dossier
            foreach ($families as $family) {
                $family->children = $database->get_results(
                    "SELECT * FROM {$database->get_table_name('family_children')} WHERE family_id = %d ORDER BY id ASC",
                    [$family->id]
                );
                $family->guests = $database->get_results(
                    "SELECT * FROM {$database->get_table_name('family_guests')} WHERE family_id = %d ORDER BY id ASC",
                    [$family->id]
                );
                $adults = (!empty($family->adult2_first_name) || !empty($family->adult2_last_name)) ? 2 : 1;
                $family->total = $adults + count($family->children) + count($family->guests);
            }
        }
        
        // Mode embarqué dans la page Validations (onglet Dossiers) : rester dans les onglets.
        // Détecté par la PAGE courante (et non un paramètre) : fonctionne même si l'URL
        // arrive sans le paramètre embed (tableau de bord, ancien signet).
        $embed_validations = (($_GET['page'] ?? '') === 'qr-kermesse-validations') || (($_GET['embed'] ?? '') === 'validations');
        $self_page_name = $embed_validations ? 'qr-kermesse-validations' : 'qr-kermesse-families';
        $self_url = admin_url('admin.php?page=' . $self_page_name . ($embed_validations ? '&tab=families&embed=validations' : ''));
        $edit_family = null;
        $open_edit_id = $edit_family_id > 0 ? $edit_family_id : (isset($_GET['edit_family']) ? intval($_GET['edit_family']) : 0);
        if ($open_edit_id > 0) {
            $edit_family = $database->get_row(
                "SELECT * FROM {$database->get_table_name('families')} WHERE id = %d",
                [$open_edit_id]
            );
            if ($edit_family && $selected_event && intval($edit_family->event_id) !== $selected_event) {
                $edit_family = null; // pas le bon événement
            }
        }
        $edit_saved = isset($_GET['edit_saved']) && $_GET['edit_saved'] === '1';
        ?>
        <div class="wrap">
            <?php if (!$embed_validations): ?><h1>Inscriptions à valider<?php echo $selected_event && $single_event ? ' — ' . esc_html($single_event->name) : ''; ?></h1><?php endif; ?>
            <p>Les dossiers famille déposés via le code d'invitation attendent votre validation.
               L'approbation crée <strong>un seul participant famille</strong> avec un QR code unique pour toute la famille.</p>
            
            <?php foreach ($messages as $msg): ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html($msg); ?></p></div>
            <?php endforeach; ?>
            <?php foreach ($warnings as $warn): ?>
                <div class="notice notice-warning is-dismissible"><p><?php echo esc_html($warn); ?></p></div>
            <?php endforeach; ?>
            <?php foreach ($errors as $err): ?>
                <div class="notice notice-error is-dismissible"><p><?php echo esc_html($err); ?></p></div>
            <?php endforeach; ?>
            <?php if ($edit_saved): ?>
                <div class="notice notice-success is-dismissible"><p><strong>✅ Dossier famille mis à jour.</strong></p></div>
            <?php endif; ?>
            
            <?php if ($edit_family): ?>
                <?php
                if (!isset($edit_family->children)) {
                    $edit_family->children = $database->get_results(
                        "SELECT * FROM {$database->get_table_name('family_children')} WHERE family_id = %d ORDER BY id ASC",
                        [$edit_family->id]
                    );
                }
                if (!isset($edit_family->guests)) {
                    $edit_family->guests = $database->get_results(
                        "SELECT * FROM {$database->get_table_name('family_guests')} WHERE family_id = %d ORDER BY id ASC",
                        [$edit_family->id]
                    );
                }
                $status_labels = ['pending' => 'En attente', 'approved' => 'Approuvée', 'rejected' => 'Rejetée'];
                ?>
                <div class="card" id="qrk-edit-family-card" style="max-width:900px;padding:8px 16px;margin-bottom:16px;">
                    <h2 style="margin-top:8px;">✏️ Modifier le dossier — <?php echo esc_html($edit_family->adult1_first_name . ' ' . $edit_family->adult1_last_name); ?>
                        <span style="font-size:0.6em;vertical-align:middle;background:#eef;color:#224;padding:2px 8px;border-radius:4px;"><?php echo esc_html($status_labels[$edit_family->status] ?? $edit_family->status); ?></span>
                    </h2>
                    <p class="description">Corrigez les informations du dossier. <?php if ($edit_family->status === 'approved'): ?>Le participant famille et son QR code sont synchronisés (nombre de personnes).<?php endif; ?> Les invités nommés ne sont pas modifiés ici.</p>
                    <form method="post">
                        <?php wp_nonce_field('qr_kermesse_families', 'qr_kermesse_families_nonce'); ?>
                        <input type="hidden" name="families_action" value="edit_save">
                        <input type="hidden" name="family_id" value="<?php echo esc_attr($edit_family->id); ?>">
                        <table class="form-table">
                            <tr>
                                <th><label for="qrk-ed-email">Email adulte 1 (titulaire)</label></th>
                                <td><input type="email" id="qrk-ed-email" name="email" value="<?php echo esc_attr($edit_family->email); ?>" class="regular-text">
                                    <?php if ($edit_family->status === 'approved'): ?><p class="description">Si vous changez l'email, le participant famille est mis à jour — pensez à renvoyer le QR code depuis la liste des participants.</p><?php endif; ?></td>
                            </tr>
                            <tr>
                                <th><label>Adulte 1</label></th>
                                <td>
                                    <input type="text" name="adult1_first_name" value="<?php echo esc_attr($edit_family->adult1_first_name); ?>" placeholder="Prénom" class="regular-text" style="width:180px;">
                                    <input type="text" name="adult1_last_name" value="<?php echo esc_attr($edit_family->adult1_last_name); ?>" placeholder="Nom" class="regular-text" style="width:180px;">
                                </td>
                            </tr>
                            <tr>
                                <th><label for="qrk-ed-a2f">Adulte 2 (facultatif)</label></th>
                                <td>
                                    <input type="text" id="qrk-ed-a2f" name="adult2_first_name" value="<?php echo esc_attr($edit_family->adult2_first_name ?? ''); ?>" placeholder="Prénom" class="regular-text" style="width:180px;">
                                    <input type="text" name="adult2_last_name" value="<?php echo esc_attr($edit_family->adult2_last_name ?? ''); ?>" placeholder="Nom" class="regular-text" style="width:180px;">
                                    <input type="email" name="adult2_email" value="<?php echo esc_attr($edit_family->adult2_email ?? ''); ?>" placeholder="Email" class="regular-text">
                                    <p class="description">L'email de l'adulte 2 est obligatoire si vous le renseignez — il recevra le mail QR à la validation.</p>
                                </td>
                            </tr>
                        </table>
                        <h3 style="margin-bottom:4px;">Enfants du dossier</h3>
                        <div id="qrk-children-rows">
                            <?php foreach (($edit_family->children ?: []) as $child): ?>
                                <div class="qrk-child-row" style="margin-bottom:6px;">
                                    <input type="text" name="child_first[]" value="<?php echo esc_attr($child->first_name); ?>" placeholder="Prénom" style="width:160px;">
                                    <input type="text" name="child_last[]" value="<?php echo esc_attr($child->last_name); ?>" placeholder="Nom" style="width:160px;">
                                    <input type="text" name="child_class[]" value="<?php echo esc_attr($child->class_name ?? ''); ?>" placeholder="Classe (facultatif)" style="width:160px;">
                                    <button type="button" class="button button-small button-link-delete" onclick="this.closest('.qrk-child-row').remove();">Retirer</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p>
                            <button type="button" class="button button-small" id="qrk-add-child">＋ Ajouter un enfant</button>
                            <span class="description" style="display:inline-block;margin-left:8px;">Maximum 10 — les lignes vides sont ignorées.</span>
                        </p>
                        <?php if (!empty($edit_family->guests)): ?>
                            <p class="description"><strong>Invités nommés (inchangés) :</strong>
                                <?php
                                $glabels = [];
                                foreach ($edit_family->guests as $g) { $glabels[] = esc_html($g->first_name . ' ' . $g->last_name); }
                                echo implode(', ', $glabels);
                                ?>
                            </p>
                        <?php endif; ?>
                        <p>
                            <button type="submit" class="button button-primary">💾 Enregistrer les modifications</button>
                            <a href="<?php echo esc_url($self_url . ($selected_event ? '&event_id=' . $selected_event : '')); ?>" class="button">Annuler</a>
                        </p>
                    </form>
                </div>
                <script>
                (function() {
                    var container = document.getElementById('qrk-children-rows');
                    var addBtn = document.getElementById('qrk-add-child');
                    if (addBtn && container) {
                        addBtn.addEventListener('click', function() {
                            if (container.querySelectorAll('.qrk-child-row').length >= 10) { alert('Maximum 10 enfants par dossier.'); return; }
                            var div = document.createElement('div');
                            div.className = 'qrk-child-row';
                            div.style.marginBottom = '6px';
                            div.innerHTML = '<input type="text" name="child_first[]" value="" placeholder="Prénom" style="width:160px;"> ' +
                                '<input type="text" name="child_last[]" value="" placeholder="Nom" style="width:160px;"> ' +
                                '<input type="text" name="child_class[]" value="" placeholder="Classe (facultatif)" style="width:160px;"> ' +
                                '<button type="button" class="button button-small button-link-delete" onclick="this.closest(\'.qrk-child-row\').remove();">Retirer</button>';
                            container.appendChild(div);
                        });
                    }
                })();
                </script>
            <?php endif; ?>
            
            <?php if (!$single_event): ?>
            <form method="get">
                <input type="hidden" name="page" value="<?php echo esc_attr($self_page_name); ?>">
                <?php if ($embed_validations): ?>
                <input type="hidden" name="tab" value="families">
                <input type="hidden" name="embed" value="validations">
                <?php endif; ?>
                <label for="families-event-select"><strong>Événement :</strong></label>
                <select id="families-event-select" name="event_id" onchange="this.form.submit()">
                    <option value="0">— Choisir un événement —</option>
                    <?php foreach ($events as $ev): ?>
                        <option value="<?php echo esc_attr($ev->id); ?>" <?php selected($selected_event, $ev->id); ?>>
                            <?php echo esc_html('#' . $ev->id . ' — ' . $ev->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php endif; ?>
            
            <?php if ($selected_event && !empty($families)): ?>
            <table class="widefat striped" id="qrk-families-table">
                <thead>
                    <tr>
                        <th style="width:2em;"><input type="checkbox" id="qrk-select-all" title="Tout cocher"></th>
                        <th>Adulte 1</th>
                        <th>Adulte 2</th>
                        <th>Enfants</th>
                        <th>Invités</th>
                        <th>Email</th>
                        <th>École</th>
                        <th>Total personnes</th>
                        <th>Date</th>
                        <th>Statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($families as $family):
                    $proposal = $this->get_family_pending_proposal($family);
                    $diff = $proposal ? $this->build_family_changes_diff($family, $proposal) : null;
                ?>
                    <tr>
                        <td><input type="checkbox" class="qrk-family-check" value="<?php echo esc_attr($family->id); ?>"></td>
                        <td><?php echo esc_html($family->adult1_first_name . ' ' . $family->adult1_last_name); ?></td>
                        <td><?php echo (!empty($family->adult2_first_name) || !empty($family->adult2_last_name))
                            ? esc_html(trim($family->adult2_first_name . ' ' . $family->adult2_last_name))
                            : '—'; ?><?php if (!empty($family->adult2_first_name) || !empty($family->adult2_last_name)): ?>
                            <?php if (!empty($family->adult2_email)): ?><br><span style="font-size:0.85em;color:#666;"><?php echo esc_html($family->adult2_email); ?></span><?php endif; ?>
                        <?php endif; ?></td>
                        <td>
                            <?php if (empty($family->children)): ?>
                                —
                            <?php else: ?>
                                <ul style="margin:0;">
                                <?php foreach ($family->children as $child): ?>
                                    <li><?php echo esc_html($child->first_name . ' ' . $child->last_name . ($child->class_name ? ' — ' . $child->class_name : '')); ?></li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (empty($family->guests)): ?>
                                —
                            <?php else: ?>
                                <ul style="margin:0;">
                                <?php foreach ($family->guests as $guest): ?>
                                    <li><?php echo esc_html($guest->first_name . ' ' . $guest->last_name); ?></li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html($family->email); ?></td>
                        <td><?php echo esc_html($family->school ?: '—'); ?></td>
                        <td><strong><?php echo esc_html($family->total); ?></strong></td>
                        <td><?php echo esc_html(mysql2date('d/m/Y H:i', $family->created_at)); ?></td>
                        <td>
                            <?php if ($family->status === 'pending'): ?>
                                <span style="background:#fff3cd;color:#664d03;padding:2px 8px;border-radius:4px;">En attente</span>
                            <?php elseif ($family->status === 'approved'): ?>
                                <span style="background:#d4edda;color:#155724;padding:2px 8px;border-radius:4px;">Approuvée</span>
                            <?php else: ?>
                                <span style="background:#f8d7da;color:#721c24;padding:2px 8px;border-radius:4px;">Rejetée</span>
                            <?php endif; ?>
                            <?php if ($proposal): ?>
                                <span style="background:#cfe2ff;color:#084298;padding:2px 8px;border-radius:4px;margin-left:4px;">Modification en attente</span>
                            <?php endif; ?>
                            <?php if (!empty($family->admin_note)): ?>
                                <p style="font-size:0.85em;color:#666;margin:4px 0 0 0;">Note : <?php echo esc_html($family->admin_note); ?></p>
                            <?php endif; ?>
                            <?php if ($family->status === 'approved' && !empty($family->participant_id)): ?>
                                <p style="font-size:0.85em;color:#666;margin:4px 0 0 0;">
                                    Participant famille #<?php echo esc_html($family->participant_id); ?>
                                    — <a href="<?php echo esc_url(admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $family->event_id)); ?>">voir</a>
                                </p>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?php echo esc_url($self_url . ($selected_event ? '&event_id=' . $selected_event : '') . '&edit_family=' . $family->id); ?>"
                               class="button button-small" style="margin-bottom:4px;<?php echo ($open_edit_id === intval($family->id)) ? 'border-color:#2271b1;color:#2271b1;' : ''; ?>"
                               title="Corriger les adultes, l'email ou les enfants du dossier">✏️ Modifier</a>
                            <?php if ($family->status === 'pending'): ?>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Approuver ce dossier famille et créer le participant avec son QR code ?');">
                                    <?php wp_nonce_field('qr_kermesse_families', 'qr_kermesse_families_nonce'); ?>
                                    <input type="hidden" name="families_action" value="approve">
                                    <input type="hidden" name="family_id" value="<?php echo esc_attr($family->id); ?>">
                                    <button type="submit" class="button button-primary button-small">Approuver</button>
                                </form>
                                <form method="post" style="display:inline;margin-top:4px;" onsubmit="return confirm('Rejeter ce dossier famille ?');">
                                    <?php wp_nonce_field('qr_kermesse_families', 'qr_kermesse_families_nonce'); ?>
                                    <input type="hidden" name="families_action" value="reject">
                                    <input type="hidden" name="family_id" value="<?php echo esc_attr($family->id); ?>">
                                    <input type="text" name="admin_note" maxlength="500" placeholder="Note (facultatif)" style="width:140px;">
                                    <button type="submit" class="button button-small button-link-delete">Rejeter</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($proposal): ?>
                                <button type="button" class="button button-small" style="display:block;margin-top:4px;"
                                        onclick="qrkToggleChanges(<?php echo esc_attr($family->id); ?>)">Voir les modifications</button>
                            <?php endif; ?>
                            <form method="post" style="display:inline;margin-top:4px;" onsubmit="return confirm('Supprimer ce dossier famille ? Le participant famille associé (et son QR code) sera également retiré. Cette action est définitive.');">
                                <?php wp_nonce_field('qr_kermesse_families', 'qr_kermesse_families_nonce'); ?>
                                <input type="hidden" name="families_action" value="delete">
                                <input type="hidden" name="family_id" value="<?php echo esc_attr($family->id); ?>">
                                <button type="submit" class="button button-small button-link-delete">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                    <?php if ($diff): ?>
                    <tr class="qrk-changes-row" id="qrk-changes-row-<?php echo esc_attr($family->id); ?>" style="display:none;">
                        <td colspan="11" style="background:#f6f8fa;">
                            <p style="margin-top:0;"><strong>Modifications proposées par la famille
                                <?php if (!empty($family->pending_changes_at)): ?>(soumises le <?php echo esc_html(mysql2date('d/m/Y H:i', $family->pending_changes_at)); ?>)<?php endif; ?>
                                — les données actuellement approuvées restent actives jusqu'à application.</strong></p>
                            <table class="widefat" style="max-width:900px;">
                                <thead><tr>
                                    <th style="width:120px;">Élément</th>
                                    <th>Ancien (approuvé)</th>
                                    <th>Nouveau (proposé)</th>
                                </tr></thead>
                                <tbody>
                                    <tr>
                                        <td><strong>Adulte 2</strong></td>
                                        <td><?php echo esc_html($diff['adult2']['old'] ?: '—'); ?></td>
                                        <td><?php echo esc_html($diff['adult2']['new'] ?: '—'); ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Enfants</strong></td>
                                        <td><?php echo $diff['children']['old'] ? '<ul style="margin:0;"><li>' . implode('</li><li>', array_map('esc_html', $diff['children']['old'])) . '</li></ul>' : '—'; ?></td>
                                        <td><?php echo $diff['children']['new'] ? '<ul style="margin:0;"><li>' . implode('</li><li>', array_map('esc_html', $diff['children']['new'])) . '</li></ul>' : '—'; ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Invités</strong></td>
                                        <td><?php echo $diff['guests']['old'] ? '<ul style="margin:0;"><li>' . implode('</li><li>', array_map('esc_html', $diff['guests']['old'])) . '</li></ul>' : '—'; ?></td>
                                        <td><?php echo $diff['guests']['new'] ? '<ul style="margin:0;"><li>' . implode('</li><li>', array_map('esc_html', $diff['guests']['new'])) . '</li></ul>' : '—'; ?></td>
                                    </tr>
                                </tbody>
                            </table>
                            <form method="post" style="display:inline;margin:10px 4px 0 0;" onsubmit="return confirm('Appliquer ces modifications au dossier et au participant famille ?');">
                                <?php wp_nonce_field('qr_kermesse_families', 'qr_kermesse_families_nonce'); ?>
                                <input type="hidden" name="families_action" value="apply_changes">
                                <input type="hidden" name="family_id" value="<?php echo esc_attr($family->id); ?>">
                                <button type="submit" class="button button-primary button-small">Appliquer</button>
                            </form>
                            <form method="post" style="display:inline;margin-top:10px;" onsubmit="return confirm('Rejeter ces modifications proposées ?');">
                                <?php wp_nonce_field('qr_kermesse_families', 'qr_kermesse_families_nonce'); ?>
                                <input type="hidden" name="families_action" value="reject_changes">
                                <input type="hidden" name="family_id" value="<?php echo esc_attr($family->id); ?>">
                                <input type="text" name="admin_note" maxlength="500" placeholder="Note (facultatif)" style="width:140px;">
                                <button type="submit" class="button button-small button-link-delete">Rejeter</button>
                            </form>
                        </td>
                    </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
            
            <form method="post" style="margin-top:12px;" onsubmit="return qrkBulkSubmit(this, 'Approuver la sélection ? Les dossiers non en attente seront ignorés.');">
                <?php wp_nonce_field('qr_kermesse_families', 'qr_kermesse_families_nonce'); ?>
                <input type="hidden" name="families_action" value="bulk_approve">
                <input type="hidden" name="family_ids" value="">
                <button type="submit" class="button button-primary">Approuver la sélection</button>
            </form>
            <form method="post" style="margin-top:8px;" onsubmit="return qrkBulkSubmit(this, 'Supprimer la sélection ? Le participant famille associé (et son QR code) de chaque dossier sera également retiré. Cette action est définitive.');">
                <?php wp_nonce_field('qr_kermesse_families', 'qr_kermesse_families_nonce'); ?>
                <input type="hidden" name="families_action" value="bulk_delete">
                <input type="hidden" name="family_ids" value="">
                <button type="submit" class="button button-link-delete">Supprimer la sélection</button>
            </form>
            <?php elseif ($selected_event): ?>
                <p>Aucun dossier famille pour cet événement.</p>
            <?php else: ?>
                <p>Sélectionnez un événement pour voir les dossiers famille à valider.</p>
            <?php endif; ?>
        </div>
        
        <script>
        function qrkToggleChanges(familyId) {
            var row = document.getElementById('qrk-changes-row-' + familyId);
            if (row) {
                row.style.display = (row.style.display === 'none') ? '' : 'none';
            }
        }
        (function() {
            var selectAll = document.getElementById('qrk-select-all');
            if (selectAll) {
                selectAll.addEventListener('change', function() {
                    document.querySelectorAll('#qrk-families-table .qrk-family-check').forEach(function(cb) {
                        cb.checked = selectAll.checked;
                    });
                });
            }
        })();
        function qrkBulkSubmit(form, confirmMessage) {
            var ids = [];
            document.querySelectorAll('#qrk-families-table .qrk-family-check:checked').forEach(function(cb) {
                ids.push(cb.value);
            });
            if (ids.length === 0) {
                alert('Veuillez cocher au moins un dossier.');
                return false;
            }
            if (!confirm(confirmMessage)) {
                return false;
            }
            form.querySelector('input[name="family_ids"]').value = ids.join(',');
            return true;
        }
        </script>
        <?php
    }
    
    /**
     * Approuver un dossier famille : créer UN participant famille (QR unique),
     * l'associer au dossier, puis envoyer l'email de bienvenue avec le QR au titulaire.
     * Retourne ['email' => ..., 'email_failed' => bool] ou WP_Error.
     */
    public function approve_family($family_id) {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', 'Permissions insuffisantes');
        }
        $database = QR_Kermesse_Database::get_instance();
        
        $family = $database->get_row(
            "SELECT * FROM {$database->get_table_name('families')} WHERE id = %d",
            [$family_id]
        );
        if (!$family) {
            return new WP_Error('not_found', 'Dossier famille introuvable');
        }
        if ($family->status !== 'pending') {
            return new WP_Error('invalid_state', 'Ce dossier a déjà été traité');
        }
        
        $children = $database->get_results(
            "SELECT * FROM {$database->get_table_name('family_children')} WHERE family_id = %d ORDER BY id ASC",
            [$family->id]
        );

        // Invités nommés déclarés dans le dossier (table family_guests)
        $guests = $database->get_results(
            "SELECT * FROM {$database->get_table_name('family_guests')} WHERE family_id = %d ORDER BY id ASC",
            [$family->id]
        );

        // Total : adultes présents + enfants + invités nommés
        $has_adult2 = (!empty($family->adult2_first_name) || !empty($family->adult2_last_name));
        $adults = $has_adult2 ? 2 : 1;
        $total = $adults + count($children) + count($guests);
        
        // Création du participant famille (UN seul QR pour toute la famille)
        // Contrainte UNIQUE (event_id, email) : si un participant existe déjà pour ce couple,
        // on le RÉUTILISE au lieu d'échouer (ex : approbation précédente interrompue)
        $security = QR_Kermesse_Security::get_instance();
        $existing = $database->get_row(
            "SELECT id, source FROM {$database->get_table_name('participants')} WHERE event_id = %d AND email = %s",
            [intval($family->event_id), $family->email]
        );
        $p_data = [
            'event_id' => intval($family->event_id),
            'name' => 'FAMILLE ' . $family->adult1_last_name,
            'first_name' => $family->adult1_first_name,
            'email' => $family->email,
            'status' => 'registered',
            'guest_quota' => $total,
            'qr_code' => $security->generate_unique_qr_code('QRK', 10),
            'modification_token' => $security->generate_secure_token(32),
            'token_expires_at' => date('Y-m-d H:i:s', strtotime('+1 year')),
            'school' => $family->school,
            'source' => 'self_family',
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql')
        ];
        $p_columns = $database->get_results("SHOW COLUMNS FROM {$database->get_table_name('participants')}");
        $p_existing = array_map(function($c) { return $c->Field; }, (array)$p_columns);
        foreach (array_keys($p_data) as $k) {
            if (!in_array($k, $p_existing, true)) {
                unset($p_data[$k]);
            }
        }
        if ($existing && $existing->id) {
            // Réutiliser le participant existant : mettre à jour nom/quota/QR sans dupliquer
            $participant_id = (int)$existing->id;
            $upd = $p_data;
            unset($upd['created_at']);
            $database->update('participants', $upd, ['id' => $participant_id]);
            error_log('QR Kermesse: participant famille réutilisé #' . $participant_id . ' (email déjà présent dans cet événement)');
        } else {
            $participant_id = $database->insert('participants', $p_data);
        }
        if (!$participant_id) {
            $db_err = method_exists($database, 'get_last_error') ? $database->get_last_error() : '';
            error_log('QR Kermesse: Échec création participant famille - ' . $db_err);
            return new WP_Error('db_error', 'Échec de la création du participant famille' . ($db_err ? ' : ' . $db_err : ''));
        }
        
        // Lier le participant au dossier et marquer approuvé
        $database->update('families', [
            'status' => 'approved',
            'participant_id' => $participant_id,
            'decided_at' => current_time('mysql'),
            'updated_at' => current_time('mysql')
        ], ['id' => $family->id]);
        
        // Email de bienvenue au titulaire avec le QR du dossier (type welcome, {{prenom}} = adulte 1)
        $email_failed = true;
        $email_error = '';
        try {
            if (class_exists('QR_Kermesse_Email')) {
                $email_handler = QR_Kermesse_Email::get_instance();
                $participant = $database->get_row(
                    "SELECT p.*, e.name as event_name, e.date_start, e.date_end, e.location
                     FROM {$database->get_table_name('participants')} p
                     JOIN {$database->get_table_name('events')} e ON p.event_id = e.id
                     WHERE p.id = %d",
                    [$participant_id]
                );
                if ($participant) {
                    $qr = $email_handler->generate_qr_code_image($participant->qr_code);
                    $qr_image = $qr ? $qr['url'] : '';
                    $modification_link = home_url('/qr-modify?token=' . $participant->modification_token);
                    
                    // Template de l'événement si personnalisé, sinon modèle par défaut 'welcome'
                    $template = null;
                    if (class_exists('QR_Kermesse_Email_Template')) {
                        $tpl_handler = new QR_Kermesse_Email_Template();
                        $template = $tpl_handler->get_by_event_type($family->event_id, 'welcome');
                    }
                    $body = ($template && !empty($template->body))
                        ? $email_handler->process_email_variables($template->body, $participant, $qr_image, $modification_link)
                        : $email_handler->process_email_variables(QR_Kermesse_Email_Template::default_body('welcome'), $participant, $qr_image, $modification_link);
                    $subject = ($template && !empty($template->subject))
                        ? $email_handler->process_email_variables($template->subject, $participant, $qr_image, $modification_link)
                        : $email_handler->process_email_variables(QR_Kermesse_Email_Template::default_subject('welcome'), $participant, $qr_image, $modification_link);
                    
                    $sent = $email_handler->send_email($family->email, $subject, $body, [], ['max_attempts' => 1]);
                    if (!empty($sent['success'])) {
                        $email_failed = false;
                        $database->update('participants',
                            ['email_sent' => 1, 'email_sent_at' => current_time('mysql')],
                            ['id' => $participant_id]
                        );
                    } else {
                        $email_error = $sent['error'] ?? 'erreur inconnue';
                    }
                }
                
                // Email adulte 2 : même mail de bienvenue/QR si une adresse distincte est renseignée
                $adult2_email = trim((string) ($family->adult2_email ?? ''));
                if ($adult2_email !== '' && strcasecmp($adult2_email, (string) $family->email) !== 0) {
                    $sent2 = $email_handler->send_email($adult2_email, $subject, $body, [], ['max_attempts' => 1]);
                    if (empty($sent2['success'])) {
                        error_log('QR Kermesse: Envoi email adulte 2 échoué (participant #' . $participant_id . ' → ' . $adult2_email . '): ' . ($sent2['error'] ?? 'erreur inconnue'));
                    }
                }
            }
        } catch (Exception $e) {
            $email_error = $e->getMessage();
        }
        if ($email_failed) {
            error_log('QR Kermesse: Envoi email famille échoué (participant #' . $participant_id . '): ' . $email_error);
        }
        
        return ['participant_id' => $participant_id, 'email' => $family->email, 'email_failed' => $email_failed];
    }
    
    /**
     * Rejeter un dossier famille : statut 'rejected' + admin_note.
     * Aucun email automatique ; le compteur du code n'est PAS restitué (simplicité).
     */
    public function reject_family($family_id, $admin_note = '') {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', 'Permissions insuffisantes');
        }
        $database = QR_Kermesse_Database::get_instance();
        
        $family = $database->get_row(
            "SELECT id, status FROM {$database->get_table_name('families')} WHERE id = %d",
            [$family_id]
        );
        if (!$family) {
            return new WP_Error('not_found', 'Dossier famille introuvable');
        }
        if ($family->status !== 'pending') {
            return new WP_Error('invalid_state', 'Ce dossier a déjà été traité');
        }
        
        $database->update('families', [
            'status' => 'rejected',
            'admin_note' => mb_substr($admin_note, 0, 500),
            'decided_at' => current_time('mysql'),
            'updated_at' => current_time('mysql')
        ], ['id' => $family->id]);
        
        return true;
    }
    
    /**
     * Décoder la proposition de modification en attente d'un dossier famille.
     * Retourne un tableau associatif ou null si aucune proposition valide.
     */
    private function get_family_pending_proposal($family) {
        if (empty($family->pending_changes)) {
            return null;
        }
        $proposal = json_decode((string) $family->pending_changes, true);
        return is_array($proposal) ? $proposal : null;
    }
    
    /**
     * Construire le diff Ancien → Nouveau d'une proposition de modification
     * (adulte 2, enfants, invités).
     */
    private function build_family_changes_diff($family, $proposal) {
        // Adulte 2
        $old_has_adult2 = (!empty($family->adult2_first_name) || !empty($family->adult2_last_name));
        $old_adult2 = $old_has_adult2 ? trim($family->adult2_first_name . ' ' . $family->adult2_last_name) : '';
        if ($old_adult2 !== '' && !empty($family->adult2_email)) {
            $old_adult2 .= ' — ' . $family->adult2_email;
        }
        $new_has_adult2 = (!empty($proposal['adult2_first_name']) || !empty($proposal['adult2_last_name']));
        $new_adult2 = $new_has_adult2 ? trim(($proposal['adult2_first_name'] ?? '') . ' ' . ($proposal['adult2_last_name'] ?? '')) : '';
        if ($new_adult2 !== '' && !empty($proposal['adult2_email'])) {
            $new_adult2 .= ' — ' . $proposal['adult2_email'];
        }
        
        // Enfants
        $children_old = [];
        foreach ((array) $family->children as $child) {
            $children_old[] = $child->first_name . ' ' . $child->last_name . ($child->class_name ? ' — ' . $child->class_name : '');
        }
        $children_new = [];
        foreach ((array) ($proposal['children'] ?? []) as $child) {
            $children_new[] = trim(($child['first_name'] ?? '') . ' ' . ($child['last_name'] ?? ''))
                . (!empty($child['class_name']) ? ' — ' . $child['class_name'] : '');
        }
        
        // Invités
        $guests_old = [];
        foreach ((array) $family->guests as $guest) {
            $guests_old[] = $guest->first_name . ' ' . $guest->last_name;
        }
        $guests_new = [];
        foreach ((array) ($proposal['guests'] ?? []) as $guest) {
            $guests_new[] = trim(($guest['first_name'] ?? '') . ' ' . ($guest['last_name'] ?? ''));
        }
        
        return [
            'adult2' => ['old' => $old_adult2, 'new' => $new_adult2],
            'children' => ['old' => $children_old, 'new' => $children_new],
            'guests' => ['old' => $guests_old, 'new' => $guests_new]
        ];
    }
    
    /**
     * Appliquer la proposition de modification d'un dossier famille approuvé :
     * mettre à jour families/family_children/family_guests + adult2_*, recalculer
     * le guest_quota du participant lié, puis vider pending_changes.
     */
    public function apply_family_changes($family_id) {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', 'Permissions insuffisantes');
        }
        $database = QR_Kermesse_Database::get_instance();
        
        $family = $database->get_row(
            "SELECT * FROM {$database->get_table_name('families')} WHERE id = %d",
            [$family_id]
        );
        if (!$family) {
            return new WP_Error('not_found', 'Dossier famille introuvable');
        }
        $proposal = $this->get_family_pending_proposal($family);
        if (!$proposal) {
            return new WP_Error('no_pending_changes', 'Aucune modification en attente pour ce dossier');
        }
        
        // Adulte 2 (noms + email)
        $adult2_first_name = sanitize_text_field($proposal['adult2_first_name'] ?? (string) $family->adult2_first_name);
        $adult2_last_name = sanitize_text_field($proposal['adult2_last_name'] ?? (string) $family->adult2_last_name);
        $adult2_email = sanitize_email($proposal['adult2_email'] ?? '');
        if ($adult2_email !== '' && !is_email($adult2_email)) {
            return new WP_Error('invalid_email', 'L\'adresse email de l\'adulte 2 proposée n\'est pas valide');
        }
        
        // Enfants proposés (remplacement complet)
        $children = [];
        foreach ((array) ($proposal['children'] ?? []) as $child) {
            $first = sanitize_text_field($child['first_name'] ?? '');
            $last = sanitize_text_field($child['last_name'] ?? '');
            if ($first === '' || $last === '') {
                continue;
            }
            $children[] = [
                'first_name' => $first,
                'last_name' => $last,
                'class_name' => mb_substr(sanitize_text_field($child['class_name'] ?? ''), 0, 50)
            ];
        }
        if (count($children) < 1) {
            return new WP_Error('no_children', 'La proposition doit comporter au moins un enfant');
        }
        
        // Invités proposés (remplacement complet)
        $guests = [];
        foreach ((array) ($proposal['guests'] ?? []) as $guest) {
            $first = sanitize_text_field($guest['first_name'] ?? '');
            $last = sanitize_text_field($guest['last_name'] ?? '');
            if ($first === '' || $last === '') {
                continue;
            }
            if (count($guests) >= 10) {
                break;
            }
            $guests[] = ['first_name' => $first, 'last_name' => $last];
        }
        
        // Mise à jour du dossier
        $database->update('families', [
            'adult2_first_name' => $adult2_first_name,
            'adult2_last_name' => $adult2_last_name,
            'adult2_email' => $adult2_email !== '' ? $adult2_email : null,
            'updated_at' => current_time('mysql')
        ], ['id' => $family->id]);
        
        // Remplacer les enfants (suppression + réinsertion)
        $database->delete('family_children', ['family_id' => $family->id]);
        foreach ($children as $child) {
            $database->insert('family_children', [
                'family_id' => $family->id,
                'first_name' => $child['first_name'],
                'last_name' => $child['last_name'],
                'class_name' => $child['class_name'],
                'created_at' => current_time('mysql')
            ]);
        }
        
        // Remplacer les invités nommés (suppression + réinsertion)
        $database->delete('family_guests', ['family_id' => $family->id]);
        foreach ($guests as $guest) {
            $database->insert('family_guests', [
                'family_id' => $family->id,
                'first_name' => $guest['first_name'],
                'last_name' => $guest['last_name'],
                'created_at' => current_time('mysql')
            ]);
        }
        
        // Recalcul du guest_quota du participant lié (adultes + enfants + invités si autorisés)
        $event = $database->get_row(
            "SELECT family_guests_enabled FROM {$database->get_table_name('events')} WHERE id = %d",
            [$family->event_id]
        );
        $guests_enabled = !empty($event->family_guests_enabled);
        $has_adult2 = ($adult2_first_name !== '' || $adult2_last_name !== '');
        $adults = $has_adult2 ? 2 : 1;
        $total = $adults + count($children) + ($guests_enabled ? count($guests) : 0);
        
        $participant_updated = false;
        if (!empty($family->participant_id)) {
            $participant_updated = $database->update('participants', [
                'guest_quota' => $total,
                'updated_at' => current_time('mysql')
            ], ['id' => intval($family->participant_id)]) !== false;
        }
        
        // Vider la proposition + horodater la décision
        $database->query(
            "UPDATE {$database->get_table_name('families')}
             SET pending_changes = NULL, pending_changes_at = NULL, decided_at = %s
             WHERE id = %d",
            [current_time('mysql'), $family->id]
        );
        
        return ['total' => $total, 'participant_updated' => $participant_updated];
    }
    
    /**
     * Éditer un dossier famille (admin) : adultes + email + enfants.
     * Les invités nommés ne sont pas modifiés ici (ils ne changent pas).
     * Si le dossier est approuvé, le participant famille lié est synchronisé
     * (nom, prénom adulte 1, email, guest_quota recalculé).
     * Retourne ['total' => int, 'participant_updated' => bool, 'email_changed' => bool] ou WP_Error.
     */
    public function edit_family($family_id, $post_data) {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', 'Permissions insuffisantes');
        }
        $database = QR_Kermesse_Database::get_instance();
        
        $family = $database->get_row(
            "SELECT * FROM {$database->get_table_name('families')} WHERE id = %d",
            [$family_id]
        );
        if (!$family) {
            return new WP_Error('not_found', 'Dossier famille introuvable');
        }
        
        if (!empty($family->pending_changes)) {
            return new WP_Error('proposal_pending',
                'Une modification proposée par la famille est en attente de décision : appliquez-la ou rejetez-la d\'abord, puis éditez le dossier.');
        }
        
        // Adulte 1 obligatoire
        $adult1_first = sanitize_text_field(trim((string) ($post_data['adult1_first_name'] ?? '')));
        $adult1_last = sanitize_text_field(trim((string) ($post_data['adult1_last_name'] ?? '')));
        if ($adult1_first === '' || $adult1_last === '') {
            return new WP_Error('invalid_adult1', 'Le prénom et le nom de l\'adulte 1 sont obligatoires.');
        }
        
        // Adulte 2 : facultatif, email obligatoire dès qu'un nom est saisi
        $adult2_first = sanitize_text_field(trim((string) ($post_data['adult2_first_name'] ?? '')));
        $adult2_last = sanitize_text_field(trim((string) ($post_data['adult2_last_name'] ?? '')));
        $adult2_email = sanitize_email(trim((string) ($post_data['adult2_email'] ?? '')));
        $has_adult2 = ($adult2_first !== '' || $adult2_last !== '');
        if ($has_adult2 && $adult2_email === '') {
            return new WP_Error('adult2_email_missing', 'L\'email de l\'adulte 2 est obligatoire dès qu\'il est renseigné.');
        }
        if ($adult2_email !== '' && !is_email($adult2_email)) {
            return new WP_Error('adult2_email_invalid', 'L\'email de l\'adulte 2 n\'est pas valide.');
        }
        if (!$has_adult2) {
            $adult2_first = '';
            $adult2_last = '';
        }
        
        // Email adulte 1 (titulaire) obligatoire + valide
        $email = sanitize_email(trim((string) ($post_data['email'] ?? '')));
        if ($email === '' || !is_email($email)) {
            return new WP_Error('invalid_email', 'L\'email de l\'adulte 1 est obligatoire et doit être valide.');
        }
        $email_changed = strcasecmp($email, (string) $family->email) !== 0;
        
        // Enfants : prénom/nom obligatoires (l'un des deux au minimum, classe facultative), max 10
        $children = [];
        $c_firsts = (array) ($post_data['child_first'] ?? []);
        $c_lasts = (array) ($post_data['child_last'] ?? []);
        $c_classes = (array) ($post_data['child_class'] ?? []);
        $count = max(count($c_firsts), count($c_lasts), count($c_classes));
        for ($i = 0; $i < $count; $i++) {
            $first = sanitize_text_field(trim((string) ($c_firsts[$i] ?? '')));
            $last = sanitize_text_field(trim((string) ($c_lasts[$i] ?? '')));
            $class = sanitize_text_field(trim((string) ($c_classes[$i] ?? '')));
            if ($first === '' && $last === '') {
                continue; // ligne vide ignorée
            }
            if (count($children) >= 10) {
                return new WP_Error('too_many_children', 'Maximum 10 enfants par dossier.');
            }
            $children[] = [
                'first_name' => $first,
                'last_name' => $last,
                'class_name' => $class,
            ];
        }
        if (count($children) < 1) {
            return new WP_Error('no_children', 'Le dossier doit comporter au moins un enfant (prénom ou nom).');
        }
        
        // Unicité email : refus si l'email devient celui d'un AUTRE participant de l'événement
        if ($email_changed) {
            $other = $database->get_row(
                "SELECT id FROM {$database->get_table_name('participants')}
                 WHERE event_id = %d AND email = %s AND id <> %d LIMIT 1",
                [$family->event_id, $email, intval($family->participant_id ?: -1)]
            );
            if ($other) {
                return new WP_Error('email_taken',
                    'Cet email est déjà utilisé par un autre participant de cet événement.');
            }
        }
        
        // Mise à jour du dossier
        $database->update('families', [
            'email' => $email,
            'adult1_first_name' => $adult1_first,
            'adult1_last_name' => $adult1_last,
            'adult2_first_name' => $adult2_first !== '' ? $adult2_first : null,
            'adult2_last_name' => $adult2_last !== '' ? $adult2_last : null,
            'adult2_email' => $adult2_email !== '' ? $adult2_email : null,
            'updated_at' => current_time('mysql'),
        ], ['id' => $family->id]);
        
        // Remplacer les enfants en bloc (suppression + réinsertion)
        $database->delete('family_children', ['family_id' => $family->id]);
        foreach ($children as $child) {
            $database->insert('family_children', [
                'family_id' => $family->id,
                'first_name' => $child['first_name'],
                'last_name' => $child['last_name'],
                'class_name' => $child['class_name'],
                'created_at' => current_time('mysql'),
            ]);
        }
        
        // Invités nommés inchangés (rechargés pour le calcul du total)
        $guests = $database->get_results(
            "SELECT * FROM {$database->get_table_name('family_guests')} WHERE family_id = %d",
            [$family->id]
        );
        $event = $database->get_row(
            "SELECT family_guests_enabled FROM {$database->get_table_name('events')} WHERE id = %d",
            [$family->event_id]
        );
        $guests_enabled = !empty($event->family_guests_enabled);
        $adults = $has_adult2 ? 2 : 1;
        $total = $adults + count($children) + ($guests_enabled ? count($guests) : 0);
        
        // Synchroniser le participant famille si le dossier est approuvé
        $participant_updated = false;
        if ($family->status === 'approved' && !empty($family->participant_id)) {
            $p_columns = $database->get_results("SHOW COLUMNS FROM {$database->get_table_name('participants')}");
            $p_names = wp_list_pluck($p_columns, 'Field');
            $pupd = [];
            if (in_array('name', $p_names, true)) {
                $pupd['name'] = 'FAMILLE ' . $adult1_last;
            }
            if (in_array('first_name', $p_names, true)) {
                $pupd['first_name'] = $adult1_first;
            }
            if (in_array('guest_quota', $p_names, true)) {
                $pupd['guest_quota'] = $total;
            }
            if ($email_changed && in_array('email', $p_names, true)) {
                $pupd['email'] = $email;
            }
            if (in_array('updated_at', $p_names, true)) {
                $pupd['updated_at'] = current_time('mysql');
            }
            if (!empty($pupd)) {
                $participant_updated = $database->update('participants', $pupd, ['id' => intval($family->participant_id)]) !== false;
            }
        }
        
        return [
            'total' => $total,
            'participant_updated' => $participant_updated,
            'email_changed' => $email_changed,
            'status' => $family->status,
        ];
    }
    
    /**
     * Copier les participants (et dossiers famille) d'un événement vers un autre :
     * réutiliser une liste d'inscrits pour un événement ultérieur, tout en laissant
     * l'inscription du nouvel événement ouverte. Nouveaux QR codes et tokens de
     * modification, emails marqués à renvoyer (email_sent=0).
     * Retourne ['copied' => int, 'failed' => int, 'families' => int] ou WP_Error.
     */
    public function copy_participants($source_event_id, $target_event_id) {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', 'Permissions insuffisantes');
        }
        $database = QR_Kermesse_Database::get_instance();
        
        $source_event = $database->get_row(
            "SELECT id, name FROM {$database->get_table_name('events')} WHERE id = %d",
            [$source_event_id]
        );
        if (!$source_event) {
            return new WP_Error('not_found', 'Événement source introuvable.');
        }
        if (intval($source_event_id) === intval($target_event_id)) {
            return new WP_Error('same_event', 'Impossible de reprendre les participants du même événement.');
        }
        
        $rows = $database->get_results(
            "SELECT * FROM {$database->get_table_name('participants')} WHERE event_id = %d ORDER BY id ASC",
            [$source_event_id]
        );
        if (empty($rows)) {
            return new WP_Error('no_participants', 'L\'événement source n\'a aucun participant.');
        }
        
        // Colonnes réellement présentes (site partiellement migré = insert tolérant)
        $p_columns = $database->get_results("SHOW COLUMNS FROM {$database->get_table_name('participants')}");
        $p_names = wp_list_pluck($p_columns, 'Field');
        // Champs à réinitialiser pour le nouvel événement
        $reset_keys = ['id', 'event_id', 'qr_code', 'modification_token', 'token_expires_at',
                       'email_sent', 'email_sent_at', 'checked_in_at', 'created_at', 'updated_at',
                       'email_bounce_count', 'last_email_attempt'];
        
        $security = QR_Kermesse_Security::get_instance();
        $copied = 0;
        $failed = 0;
        $families_copied = 0;
        
        foreach ($rows as $p) {
            $data = (array) $p;
            foreach ($reset_keys as $k) {
                unset($data[$k]);
            }
            // Garder uniquement les colonnes existantes
            foreach ($data as $k => $v) {
                if (!in_array($k, $p_names, true)) {
                    unset($data[$k]);
                }
            }
            $data['event_id'] = $target_event_id;
            $data['qr_code'] = $security->generate_unique_qr_code('QRK', 10);
            $data['created_at'] = current_time('mysql');
            $data['updated_at'] = current_time('mysql');
            
            $new_pid = $database->insert('participants', $data);
            if (!$new_pid) {
                $failed++;
                error_log('QR Kermesse: copie participant échouée (' . ($p->email ?? '?') . ') événement ' . $source_event_id . ' → ' . $target_event_id);
                continue;
            }
            $copied++;
            
            // Token de modification : 1 an, comme à l'approbation d'un dossier
            if (in_array('modification_token', $p_names, true)) {
                $database->update('participants', [
                    'modification_token' => wp_generate_password(32, false),
                    'token_expires_at' => date('Y-m-d H:i:s', strtotime('+1 year')),
                ], ['id' => $new_pid]);
            }
            
            // Dossier famille lié (participants auto-inscrits) : familles + enfants + invités
            if (($p->source ?? '') === 'self_family') {
                $family = $database->get_row(
                    "SELECT * FROM {$database->get_table_name('families')}
                     WHERE event_id = %d AND participant_id = %d ORDER BY id ASC LIMIT 1",
                    [$source_event_id, $p->id]
                );
                if (!$family) {
                    $family = $database->get_row(
                        "SELECT * FROM {$database->get_table_name('families')}
                         WHERE event_id = %d AND email = %s ORDER BY id ASC LIMIT 1",
                        [$source_event_id, $p->email]
                    );
                }
                if ($family) {
                    $f_columns = $database->get_results("SHOW COLUMNS FROM {$database->get_table_name('families')}");
                    $f_names = wp_list_pluck($f_columns, 'Field');
                    $f_meta = [];
                    foreach ($f_columns as $fc) {
                        if ($fc->Field === 'code_id') {
                            $f_meta['code_nullable'] = ($fc->Null === 'YES' || $fc->Default !== null);
                        }
                    }
                    $fdata = (array) $family;
                    foreach (['id', 'event_id', 'participant_id', 'pending_changes', 'pending_changes_at', 'created_at', 'updated_at', 'decided_at'] as $k) {
                        unset($fdata[$k]);
                    }
                    if (!$f_meta['code_nullable']) {
                        $fdata['code_id'] = 0; // colonne NOT NULL sans défaut : 0 = sans code (dossier repris)
                    } else {
                        $fdata['code_id'] = null;
                    }
                    foreach ($fdata as $k => $v) {
                        if (!in_array($k, $f_names, true)) {
                            unset($fdata[$k]);
                        }
                    }
                    $fdata['event_id'] = $target_event_id;
                    $fdata['participant_id'] = $new_pid;
                    $fdata['status'] = 'approved';
                    $fdata['created_at'] = current_time('mysql');
                    $fdata['updated_at'] = current_time('mysql');
                    $new_fid = $database->insert('families', $fdata);
                    if ($new_fid) {
                        $families_copied++;
                        foreach ($database->get_results(
                            "SELECT * FROM {$database->get_table_name('family_children')} WHERE family_id = %d",
                            [$family->id]
                        ) as $child) {
                            $database->insert('family_children', [
                                'family_id' => $new_fid,
                                'first_name' => $child->first_name,
                                'last_name' => $child->last_name,
                                'class_name' => $child->class_name,
                                'created_at' => current_time('mysql'),
                            ]);
                        }
                        foreach ($database->get_results(
                            "SELECT * FROM {$database->get_table_name('family_guests')} WHERE family_id = %d",
                            [$family->id]
                        ) as $guest) {
                            $database->insert('family_guests', [
                                'family_id' => $new_fid,
                                'first_name' => $guest->first_name,
                                'last_name' => $guest->last_name,
                                'created_at' => current_time('mysql'),
                            ]);
                        }
                    } else {
                        error_log('QR Kermesse: copie dossier famille échouée (participant #' . $new_pid . ')');
                    }
                }
            }
        }
        
        return ['copied' => $copied, 'failed' => $failed, 'families' => $families_copied];
    }
    
    /**
     * Rejeter la proposition de modification d'un dossier famille :
     * vider pending_changes/pending_changes_at, aucune autre donnée modifiée, aucun email.
     */
    public function reject_family_changes($family_id, $admin_note = '') {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', 'Permissions insuffisantes');
        }
        $database = QR_Kermesse_Database::get_instance();
        
        $family = $database->get_row(
            "SELECT id FROM {$database->get_table_name('families')} WHERE id = %d",
            [$family_id]
        );
        if (!$family) {
            return new WP_Error('not_found', 'Dossier famille introuvable');
        }
        
        $update = ['updated_at' => current_time('mysql')];
        if ($admin_note !== '') {
            $update['admin_note'] = mb_substr(sanitize_textarea_field($admin_note), 0, 500);
        }
        $database->update('families', $update, ['id' => $family->id]);
        $database->query(
            "UPDATE {$database->get_table_name('families')}
             SET pending_changes = NULL, pending_changes_at = NULL
             WHERE id = %d",
            [$family->id]
        );
        
        return true;
    }
    
    /**
     * Supprimer un dossier famille : families + family_children + family_guests
     * + le participant famille lié (participant_id) s'il existe.
     * Retourne ['participant_removed' => bool] ou WP_Error.
     */
    public function delete_family($family_id) {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', 'Permissions insuffisantes');
        }
        $database = QR_Kermesse_Database::get_instance();
        
        $family = $database->get_row(
            "SELECT id, participant_id FROM {$database->get_table_name('families')} WHERE id = %d",
            [$family_id]
        );
        if (!$family) {
            return new WP_Error('not_found', 'Dossier famille introuvable');
        }
        
        $database->delete('family_children', ['family_id' => $family->id]);
        $database->delete('family_guests', ['family_id' => $family->id]);
        
        $participant_removed = false;
        if (!empty($family->participant_id)) {
            $result = $database->delete('participants', ['id' => intval($family->participant_id)]);
            $participant_removed = ($result !== false && (int) $result > 0);
        }
        
        $database->delete('families', ['id' => $family->id]);
        
        return ['participant_removed' => $participant_removed];
    }
}


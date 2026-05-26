<?php
/**
 * Plugin Name: QR Kermesse V3 Standalone
 * Plugin URI: https://github.com/GregDepan/qr-kermesse-v3-standalone
 * Description: Système complet de gestion d'événements avec QR codes, gestion des participants et scanner intégré.
 * Version: 3.0.0
 * Author: Greg Depan
 * Author URI: https://github.com/GregDepan
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: qr-kermesse
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.3
 * Requires PHP: 7.4
 * Network: false
 * 
 * ⚠️ FICHIER PRINCIPAL CRITIQUE ⚠️
 * 
 * SYSTÈME D'EMAILS CORRIGÉ ET PROTÉGÉ (23 juin 2025) :
 * ✅ Envoi d'emails d'accueil fonctionnel
 * ✅ Envoi d'emails de quota fonctionnel  
 * ✅ Système de verrouillage anti-conflit
 * ✅ Rate limiting et protection
 * ✅ Erreur syntaxe ligne 275 corrigée
 * 
 * ⚠️ AVANT TOUTE MODIFICATION ⚠️
 * Lire le fichier PROTECTION_GUIDE.md
 * Sauvegarder ce fichier
 * Tester en environnement de développement
 */

// Sécurité : Empêcher l'accès direct au fichier
if (!defined('ABSPATH')) {
    exit;
}

// Définition des constantes du plugin
define('QR_KERMESSE_VERSION', '3.0.0');
define('QR_KERMESSE_FILE', __FILE__);
define('QR_KERMESSE_PATH', plugin_dir_path(__FILE__));
define('QR_KERMESSE_URL', plugin_dir_url(__FILE__));
define('QR_KERMESSE_BASENAME', plugin_basename(__FILE__));

// Versions minimales requises
define('QR_KERMESSE_MIN_WP', '5.0');
define('QR_KERMESSE_MIN_PHP', '7.4');

/**
 * Classe principale du plugin QR Kermesse V3
 * 
 * @since 3.0.0
 */
final class QR_Kermesse_Plugin {
    
    /**
     * Instance unique (Singleton)
     * 
     * @var QR_Kermesse_Plugin
     */
    private static $instance = null;
    
    /**
     * Gestionnaires du plugin
     */
    private $admin = null;
    private $database = null;
    private $scanner = null;
    private $api = null;
    private $cache = null;
    private $logger = null;
    private $security = null;
    private $notifications = null;
    
    /**
     * État du plugin
     */
    private $is_initialized = false;
    
    /**
     * Obtenir l'instance unique
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructeur privé (Singleton)
     */
    private function __construct() {
        // Vérification des prérequis avant initialisation
        if ($this->check_requirements()) {
            $this->init();
        }
    }
    
    /**
     * Vérification des prérequis système
     */
    private function check_requirements() {
        // Vérifier la version PHP
        if (version_compare(PHP_VERSION, QR_KERMESSE_MIN_PHP, '<')) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error"><p>';
                echo sprintf(
                    __('QR Kermesse nécessite PHP %s ou supérieur. Version actuelle : %s', 'qr-kermesse'),
                    QR_KERMESSE_MIN_PHP,
                    PHP_VERSION
                );
                echo '</p></div>';
            });
            return false;
        }
        
        // Vérifier la version WordPress
        if (version_compare(get_bloginfo('version'), QR_KERMESSE_MIN_WP, '<')) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error"><p>';
                echo sprintf(
                    __('QR Kermesse nécessite WordPress %s ou supérieur. Version actuelle : %s', 'qr-kermesse'),
                    QR_KERMESSE_MIN_WP,
                    get_bloginfo('version')
                );
                echo '</p></div>';
            });
            return false;
        }
        
        // Vérifier les extensions PHP requises
        $required_extensions = ['gd', 'curl', 'json'];
        $missing_extensions = [];
        
        foreach ($required_extensions as $ext) {
            if (!extension_loaded($ext)) {
                $missing_extensions[] = $ext;
            }
        }
        
        if (!empty($missing_extensions)) {
            add_action('admin_notices', function() use ($missing_extensions) {
                echo '<div class="notice notice-error"><p>';
                echo sprintf(
                    __('QR Kermesse nécessite les extensions PHP suivantes : %s', 'qr-kermesse'),
                    implode(', ', $missing_extensions)
                );
                echo '</p></div>';
            });
            return false;
        }
        
        return true;
    }
    
    /**
     * Initialisation du plugin
     */
    private function init() {
        // Chargement manuel des classes essentielles d'abord
        $this->load_essential_classes();
        
        // Autoloader pour les autres classes
        spl_autoload_register([$this, 'autoload']);
        
        // Chargement des composants essentiels
        $this->load_core_components();
        
        // Configuration des hooks WordPress
        $this->setup_hooks();
        
        // Marquer comme initialisé
        $this->is_initialized = true;
        
        // Planifier la mise à jour automatique des statuts
        $this->schedule_status_update();
        
        // Action après initialisation
        do_action('qr_kermesse_initialized');
    }
    
    /**
     * Chargement manuel des classes essentielles
     */
    private function load_essential_classes() {
        // Ordre critique : Database en premier, puis les autres
        $essential_classes = [
            'Database',        // Base de données - PREMIER
            'Security',        // Sécurité - indépendant
            'Cache',          // Cache - indépendant  
            'Logger',         // Logger - dépend de Database
            'Notifications',  // Notifications - indépendant
        ];
        
        // Charger les classes de base en premier
        foreach ($essential_classes as $class) {
            $file_name = 'class-qr-kermesse-' . strtolower(str_replace('_', '-', $class)) . '.php';
            $file_path = QR_KERMESSE_PATH . 'includes/' . $file_name;
            
            if (file_exists($file_path)) {
                require_once $file_path;
            }
        }
          // Puis charger les classes de fonctionnalités immédiatement pour les actions AJAX
        $this->load_feature_classes();
    }
    
    /**
     * Chargement différé des classes de fonctionnalités
     */
    public function load_feature_classes() {
        $feature_classes = [
            'Admin',
            'Participants',
            'Email',
            'CSV_Import',
            'Public',
            'Scanner',
            'API'
        ];
        
        foreach ($feature_classes as $class) {
            $file_name = 'class-qr-kermesse-' . strtolower(str_replace('_', '-', $class)) . '.php';
            $file_path = QR_KERMESSE_PATH . 'includes/' . $file_name;
            
            if (file_exists($file_path)) {
                require_once $file_path;
                
                // Debug : vérifier que la classe est bien chargée
                $class_name = 'QR_Kermesse_' . $class;
                if (!class_exists($class_name)) {
                    error_log("QR Kermesse: Erreur chargement classe $class_name depuis $file_path");
                }
            } else {
                error_log("QR Kermesse: Fichier manquant $file_path");
            }
        }
        
        // Charger les composants de fonctionnalités après avoir chargé les classes
        $this->load_feature_components();
    }

    /**
     * Autoloader pour les classes du plugin
     */
    public function autoload($class_name) {
        // Vérifier que c'est une classe de notre plugin
        if (strpos($class_name, 'QR_Kermesse_') !== 0) {
            return;
        }
        
        // Convertir le nom de classe en nom de fichier
        $file_name = 'class-' . strtolower(str_replace('_', '-', $class_name)) . '.php';
        $file_path = QR_KERMESSE_PATH . 'includes/' . $file_name;
        
        // Charger le fichier s'il existe
        if (file_exists($file_path)) {
            require_once $file_path;
        }
    }
    
    /**
     * Chargement des composants essentiels
     */
    private function load_core_components() {
        // Initialiser la base de données et forcer la mise à jour
        if (class_exists('QR_Kermesse_Database')) {
            $this->database = QR_Kermesse_Database::get_instance();
            // Forcer la mise à jour de la structure de la base
            $this->database->update_database_structure();
        }
        
        // 2. Security - Pour la sécurité
        if (class_exists('QR_Kermesse_Security')) {
            $this->security = QR_Kermesse_Security::get_instance();
        }
        
        // 3. Cache - Pour les performances
        if (class_exists('QR_Kermesse_Cache')) {
            $this->cache = QR_Kermesse_Cache::get_instance();
        }
        
        // 4. Logger - Après Database car il en dépend
        if (class_exists('QR_Kermesse_Logger') && $this->database) {
            $this->logger = QR_Kermesse_Logger::get_instance();
        }
          // 5. Notifications - Pour l'UX
        if (class_exists('QR_Kermesse_Notifications')) {
            $this->notifications = QR_Kermesse_Notifications::get_instance();
        }
    }
    
    /**
     * Chargement des composants de fonctionnalités (appelé par load_feature_classes)
     */
    public function load_feature_components() {
        // Components contextuels
        if (is_admin()) {
            if (class_exists('QR_Kermesse_Admin')) {
                $this->admin = QR_Kermesse_Admin::get_instance();
            }
        }
        
        // Charger TOUJOURS la partie publique pour les actions AJAX
        if (class_exists('QR_Kermesse_Public')) {
            QR_Kermesse_Public::get_instance();
        }
        
        // API REST
        if (class_exists('QR_Kermesse_API')) {
            $this->api = QR_Kermesse_API::get_instance();
        }
        
        // Scanner (chargement différé)
        add_action('wp', [$this, 'maybe_load_scanner']);
    }
    
    /**
     * Charger le scanner si nécessaire
     */
    public function maybe_load_scanner() {
        // Charger seulement sur les pages qui en ont besoin
        if (is_page() || is_single() || (is_admin() && isset($_GET['page']) && $_GET['page'] === 'qr-kermesse-scanner')) {
            if (class_exists('QR_Kermesse_Scanner')) {
                $this->scanner = QR_Kermesse_Scanner::get_instance();
            }
        }
    }
    
    /**
     * Configuration des hooks WordPress
     */
    private function setup_hooks() {
        // Hooks d'activation/désactivation
        register_activation_hook(QR_KERMESSE_FILE, [$this, 'activate']);
        register_deactivation_hook(QR_KERMESSE_FILE, [$this, 'deactivate']);
        
        // Initialisation après chargement de WordPress
        add_action('plugins_loaded', [$this, 'load_textdomain']);
        add_action('init', [$this, 'init_features']);
        
        // API REST
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        
        // Nettoyage périodique
        add_action('qr_kermesse_daily_cleanup', [$this, 'daily_cleanup']);
        
        // AJAX endpoints
        add_action('wp_ajax_qr_kermesse_action', [$this, 'handle_ajax']);
        add_action('wp_ajax_nopriv_qr_kermesse_scan', [$this, 'handle_scan_ajax']);
    }
    
    /**
     * Activation du plugin
     */
    public function activate() {
        // Vérification finale des prérequis
        if (!$this->check_requirements()) {
            wp_die(__('Impossible d\'activer QR Kermesse : prérequis non satisfaits.', 'qr-kermesse'));
        }
        
        // Forcer le chargement de la classe Database si pas encore fait
        if (!class_exists('QR_Kermesse_Database')) {
            $db_file = QR_KERMESSE_PATH . 'includes/class-qr-kermesse-database.php';
            if (file_exists($db_file)) {
                require_once $db_file;
            }
        }
        
        // Création des tables de base de données
        if (class_exists('QR_Kermesse_Database')) {
            $database = QR_Kermesse_Database::get_instance();
            
            // Tentative de création des tables
            try {
                $database->create_tables();
                
                // Vérifier que les tables ont été créées
                if (!$database->tables_exist()) {
                    // Si les tables n'existent toujours pas, essayer de les supprimer et recréer
                    $database->drop_tables();
                    $database->create_tables();
                    
                    // Vérification finale
                    if (!$database->tables_exist()) {
                        throw new Exception('Échec de la création des tables après nettoyage');
                    }
                }
            } catch (Exception $e) {
                wp_die(__('Erreur lors de la création des tables de base de données: ' . $e->getMessage(), 'qr-kermesse'));
            }
        } else {
            wp_die(__('Classe Database introuvable.', 'qr-kermesse'));
        }
        
        // Configuration des capacités utilisateur
        $this->setup_capabilities();
        
        // Programmation des tâches CRON
        if (!wp_next_scheduled('qr_kermesse_daily_cleanup')) {
            wp_schedule_event(time(), 'daily', 'qr_kermesse_daily_cleanup');
        }
        
        // Programmation de la mise à jour automatique des statuts (toutes les heures)
        if (!wp_next_scheduled('qr_kermesse_do_update_statuses')) {
            wp_schedule_event(time(), 'hourly', 'qr_kermesse_do_update_statuses');
        }
        
        // Mise à jour immédiate des statuts au chargement de l'admin (pour réactivité)
        add_action('admin_init', [$this, 'maybe_update_statuses_now']);
        
        // Flush des règles de réécriture
        flush_rewrite_rules();
          // Marquer le plugin comme activé avec succès
        update_option('qr_kermesse_activated', true);
        
        // Marquer l'amélioration du système email
        update_option('qr_kermesse_email_improved', time());
        
        // Log de l'activation (si logger disponible)
        if (class_exists('QR_Kermesse_Logger')) {
            $logger = QR_Kermesse_Logger::get_instance();
            $logger->info('Plugin activé avec succès - Tables créées');
        }
    }
    
    /**
     * Planifier la mise à jour automatique des statuts
     */
    public function schedule_status_update() {
        if (!wp_next_scheduled('qr_kermesse_do_update_statuses')) {
            wp_schedule_event(time(), 'hourly', 'qr_kermesse_do_update_statuses');
        }
    }
    
    /**
     * Mettre à jour les statuts immédiatement au chargement de l'admin
     * (pour réactivité sans attendre le cron)
     */
    public function maybe_update_statuses_now() {
        // Vérifier si la dernière mise à jour date de plus de 30 minutes
        $last_update = get_transient('qr_kermesse_last_status_update');
        
        if ($last_update === false) {
            // Première mise à jour ou expiré
            $this->do_status_update();
            set_transient('qr_kermesse_last_status_update', time(), 30 * MINUTE_IN_SECONDS);
        }
    }
    
    /**
     * Exécuter la mise à jour automatique des statuts
     */
    public function do_status_update() {
        if (class_exists('QR_Kermesse_Database')) {
            $database = QR_Kermesse_Database::get_instance();
            $updated = $database->update_event_statuses();
            
            if ($updated > 0) {
                error_log("QR Kermesse: {$updated} événements mis à jour automatiquement");
                
                // Logger si disponible
                if (class_exists('QR_Kermesse_Logger')) {
                    $logger = QR_Kermesse_Logger::get_instance();
                    $logger->info("Mise à jour automatique: {$updated} événements");
                }
            }
        }
    }
    
    /**
     * Désactivation du plugin
     */
    public function deactivate() {
        // Arrêt des tâches CRON
        wp_clear_scheduled_hook('qr_kermesse_daily_cleanup');
        wp_clear_scheduled_hook('qr_kermesse_do_update_statuses');
        
        // Flush des règles de réécriture
        flush_rewrite_rules();
        
        // Log de la désactivation
        if ($this->logger) {            $this->logger->info('Plugin désactivé');
        }
    }
    
    /**
     * Configuration des capacités utilisateur
     */
    private function setup_capabilities() {
        // Créer ou mettre à jour le rôle QR Scanner
        $qr_scanner = get_role('qr_scanner');
        if (!$qr_scanner) {
            add_role('qr_scanner', 'QR Scanner', [
                'read' => true,
                'qr_kermesse_scan' => true,
                'qr_kermesse_view_stats' => true
            ]);
        } else {
            // S'assurer que les permissions sont bien présentes
            $qr_scanner->add_cap('read');
            $qr_scanner->add_cap('qr_kermesse_scan');
            $qr_scanner->add_cap('qr_kermesse_view_stats');
        }
        
        $admin = get_role('administrator');
          if ($admin) {
            $admin->add_cap('qr_kermesse_manage_events');
            $admin->add_cap('qr_kermesse_manage_participants');
            $admin->add_cap('qr_kermesse_scan');
            $admin->add_cap('qr_kermesse_view_stats');
        }
        
        $editor = get_role('editor');
        if ($editor) {
            $editor->add_cap('qr_kermesse_manage_events');
            $editor->add_cap('qr_kermesse_manage_participants');
            $editor->add_cap('qr_kermesse_scan');
        }
    }
    
    /**
     * Chargement des traductions
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'qr-kermesse',
            false,
            dirname(QR_KERMESSE_BASENAME) . '/languages/'
        );
    }
      /**
     * Initialisation des fonctionnalités
     */
    public function init_features() {
        // Enregistrement des types de contenu personnalisés si nécessaire
        // Enregistrement des taxonomies si nécessaire
        
        // Afficher la notice d'amélioration email si nécessaire
        if (is_admin()) {
            add_action('admin_notices', [$this, 'show_email_improvement_notice']);
        }
    }
    
    /**
     * Enregistrement des routes de l'API REST
     */
    public function register_rest_routes() {
        if ($this->api) {
            $this->api->register_routes();
        }
    }
    
    /**
     * Nettoyage quotidien
     */
    public function daily_cleanup() {
        // Nettoyage des logs anciens
        if ($this->logger) {
            $this->logger->cleanup_old_logs();
        }
        
        // Nettoyage du cache
        if ($this->cache) {
            $this->cache->cleanup_expired();
        }
        
        // Nettoyage des tokens expirés
        if ($this->database) {
            $this->database->cleanup_expired_tokens();
        }
    }
    
    /**
     * Gestionnaire AJAX générique
     */
    public function handle_ajax() {
        // Vérification de sécurité
        if (!check_ajax_referer('qr_kermesse_ajax', 'nonce', false)) {
            wp_die('Erreur de sécurité');
        }
        
        $action = sanitize_text_field($_POST['qr_action'] ?? '');
        
        // Dispatcher vers le bon gestionnaire
        do_action('qr_kermesse_ajax_' . $action);
        
        wp_die();
    }
    
    /**
     * Gestionnaire AJAX pour le scan (public)
     */
    public function handle_scan_ajax() {
        if ($this->scanner) {
            $this->scanner->handle_scan_ajax();
        }
        wp_die();
    }
    
    /**
     * Obtenir une instance de composant
     */
    public function get_component($component) {
        switch ($component) {
            case 'database':
                return $this->database;
            case 'logger':
                return $this->logger;
            case 'cache':
                return $this->cache;
            case 'security':
                return $this->security;
            case 'admin':
                return $this->admin;
            case 'scanner':
                return $this->scanner;
            case 'api':
                return $this->api;
            case 'notifications':
                return $this->notifications;
            default:
                return null;        }
    }
    
    /**
     * Afficher la notice d'amélioration du système email
     */
    public function show_email_improvement_notice() {
        // Vérifier si on est sur une page du plugin
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'qr-kermesse') === false) {
            return;
        }
        
        // Vérifier si la notice a déjà été affichée récemment
        $email_improved_time = get_option('qr_kermesse_email_improved');
        $notice_dismissed = get_option('qr_kermesse_email_notice_dismissed');
        
        if (!$email_improved_time || $notice_dismissed) {
            return;
        }
        
        // Afficher la notice seulement pendant 7 jours après l'amélioration
        if (time() - $email_improved_time > (7 * 24 * 60 * 60)) {
            return;
        }
        
        ?>
        <div class="notice notice-success is-dismissible qr-kermesse-email-notice">
            <div style="display: flex; align-items: center; padding: 10px 0;">
                <div style="font-size: 32px; margin-right: 15px;">📧</div>
                <div>
                    <h3 style="margin: 0 0 5px 0; color: #0073aa;">🎉 Système d'envoi de mail entièrement refondu !</h3>
                    <p style="margin: 0;">
                        <strong>Le système d'envoi d'emails a été considérablement amélioré :</strong>
                    </p>
                    <ul style="margin: 5px 0 0 20px;">
                        <li>✅ <strong>Configuration SMTP avancée</strong> avec support Gmail, Outlook, OVH</li>
                        <li>✅ <strong>Templates HTML modernes</strong> et personnalisables</li>
                        <li>✅ <strong>QR codes en images</strong> directement dans les emails</li>
                        <li>✅ <strong>Système de retry automatique</strong> en cas d'échec</li>
                        <li>✅ <strong>Logs détaillés</strong> et statistiques d'envoi</li>
                        <li>✅ <strong>Test de configuration</strong> intégré</li>
                    </ul>
                    <p style="margin: 10px 0 5px 0;">
                        <a href="<?php echo admin_url('admin.php?page=qr-kermesse-email-config'); ?>" class="button button-primary">
                            ⚙️ Configurer maintenant
                        </a>
                        <a href="#" class="button dismiss-notice" style="margin-left: 10px;">
                            ✋ Plus tard
                        </a>
                    </p>
                </div>
            </div>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            // Gérer la fermeture de la notice
            $('.qr-kermesse-email-notice .dismiss-notice, .qr-kermesse-email-notice .notice-dismiss').on('click', function(e) {
                e.preventDefault();
                
                $.post(ajaxurl, {
                    action: 'qr_kermesse_dismiss_email_notice',
                    nonce: '<?php echo wp_create_nonce('qr_kermesse_admin'); ?>'
                });
                
                $('.qr-kermesse-email-notice').fadeOut();
            });
        });
        </script>
        
        <style>
        .qr-kermesse-email-notice {
            border-left: 4px solid #00a32a !important;
        }
        .qr-kermesse-email-notice ul li {
            margin-bottom: 3px;
        }
        </style>
        <?php
    }
    
    /**
     * Vérifier si le plugin est initialisé
     */
    public function is_initialized() {
        return $this->is_initialized;
    }
}

/**
 * Fonction d'accès global au plugin
 */
function qr_kermesse() {
    return QR_Kermesse_Plugin::get_instance();
}

// Initialisation du plugin
qr_kermesse();
?>

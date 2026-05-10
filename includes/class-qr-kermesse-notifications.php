<?php
/**
 * Classe de notifications
 */

if (!defined('ABSPATH')) {
    exit;
}

class QR_Kermesse_Notifications {
    
    private static $instance = null;
    
    private function __construct() {
        add_action('admin_notices', [$this, 'display_admin_notices']);
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function add_notice($message, $type = 'info') {
        $notices = get_transient('qr_kermesse_notices') ?: [];
        $notices[] = ['message' => $message, 'type' => $type];
        set_transient('qr_kermesse_notices', $notices, 300);
    }
    
    /**
     * Ajouter une notice admin
     */
    public function add_admin_notice($type, $message) {
        $this->add_notice($message, $type);
    }
    
    public function display_admin_notices() {
        $notices = get_transient('qr_kermesse_notices');
        if (!$notices) {
            return;
        }
        
        foreach ($notices as $notice) {
            echo "<div class='notice notice-{$notice['type']} is-dismissible'>";
            echo "<p>" . esc_html($notice['message']) . "</p>";
            echo "</div>";
        }
        
        delete_transient('qr_kermesse_notices');
    }
}

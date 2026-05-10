<?php
/**
 * Classe API REST
 */

if (!defined('ABSPATH')) {
    exit;
}

class QR_Kermesse_API {
    
    private static $instance = null;
    private $security;
    
    private function __construct() {
        $this->security = QR_Kermesse_Security::get_instance();
        add_action('rest_api_init', [$this, 'register_routes']);
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function register_routes() {
        register_rest_route('qr-kermesse/v1', '/scan', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_scan'],
            'permission_callback' => [$this->security, 'can_scan']
        ]);
    }
    
    public function handle_scan($request) {
        return rest_ensure_response([
            'success' => true,
            'message' => 'API fonctionnelle'
        ]);
    }
}

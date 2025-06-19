<?php
/**
 * Classe de gestion du cache
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_Cache
 * 
 * Système de cache pour optimiser les performances
 */
class QR_Kermesse_Cache {
    
    /**
     * Instance unique
     */
    private static $instance = null;
    
    /**
     * Préfixe pour les clés de cache
     */
    private $cache_prefix = 'qr_kermesse_';
    
    /**
     * Durée par défaut du cache (en secondes)
     */
    private $default_expiration = 3600; // 1 heure
    
    /**
     * Cache activé ou non
     */
    private $cache_enabled = true;
    
    /**
     * Constructeur privé
     */
    private function __construct() {
        $this->cache_enabled = get_option('qr_kermesse_cache_enabled', true);
        $this->default_expiration = get_option('qr_kermesse_cache_expiration', 3600);
    }
    
    /**
     * Obtenir l'instance unique
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Obtenir une valeur du cache
     */
    public function get($key, $default = null) {
        if (!$this->cache_enabled) {
            return $default;
        }
        
        $cache_key = $this->get_cache_key($key);
        $value = wp_cache_get($cache_key, 'qr_kermesse');
        
        if ($value === false) {
            // Essayer avec les transients WordPress si wp_cache ne fonctionne pas
            $value = get_transient($cache_key);
            if ($value === false) {
                return $default;
            }
        }
        
        return $value;
    }
    
    /**
     * Définir une valeur en cache
     */
    public function set($key, $value, $expiration = null) {
        if (!$this->cache_enabled) {
            return false;
        }
        
        if ($expiration === null) {
            $expiration = $this->default_expiration;
        }
        
        $cache_key = $this->get_cache_key($key);
        
        // Essayer wp_cache d'abord
        $result = wp_cache_set($cache_key, $value, 'qr_kermesse', $expiration);
        
        // Fallback avec les transients WordPress
        if (!$result) {
            $result = set_transient($cache_key, $value, $expiration);
        }
        
        return $result;
    }
    
    /**
     * Supprimer une valeur du cache
     */
    public function delete($key) {
        $cache_key = $this->get_cache_key($key);
        
        // Supprimer de wp_cache
        wp_cache_delete($cache_key, 'qr_kermesse');
        
        // Supprimer des transients
        delete_transient($cache_key);
        
        return true;
    }
    
    /**
     * Vider tout le cache du plugin
     */
    public function flush() {
        // Vider le cache WordPress pour notre groupe
        wp_cache_flush_group('qr_kermesse');
        
        // Supprimer tous les transients du plugin
        global $wpdb;
        
        $prefix = $wpdb->prefix . 'transient_' . $this->cache_prefix;
        $timeout_prefix = $wpdb->prefix . 'transient_timeout_' . $this->cache_prefix;
        
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $prefix . '%',
            $timeout_prefix . '%'
        ));
        
        return true;
    }
    
    /**
     * Obtenir ou définir une valeur (avec callback)
     */
    public function remember($key, $callback, $expiration = null) {
        $value = $this->get($key);
        
        if ($value === null && is_callable($callback)) {
            $value = call_user_func($callback);
            $this->set($key, $value, $expiration);
        }
        
        return $value;
    }
    
    /**
     * Incrémenter une valeur
     */
    public function increment($key, $step = 1) {
        $value = (int) $this->get($key, 0);
        $new_value = $value + $step;
        $this->set($key, $new_value);
        return $new_value;
    }
    
    /**
     * Décrémenter une valeur
     */
    public function decrement($key, $step = 1) {
        $value = (int) $this->get($key, 0);
        $new_value = max(0, $value - $step);
        $this->set($key, $new_value);
        return $new_value;
    }
    
    /**
     * Mettre en cache les données d'un événement
     */
    public function cache_event($event_id, $data, $expiration = null) {
        $key = "event_{$event_id}";
        return $this->set($key, $data, $expiration);
    }
    
    /**
     * Obtenir les données d'un événement depuis le cache
     */
    public function get_cached_event($event_id) {
        $key = "event_{$event_id}";
        return $this->get($key);
    }
    
    /**
     * Invalider le cache d'un événement
     */
    public function invalidate_event($event_id) {
        $key = "event_{$event_id}";
        return $this->delete($key);
    }
    
    /**
     * Mettre en cache les statistiques
     */
    public function cache_stats($type, $data, $expiration = 300) { // 5 minutes par défaut
        $key = "stats_{$type}";
        return $this->set($key, $data, $expiration);
    }
    
    /**
     * Obtenir les statistiques depuis le cache
     */
    public function get_cached_stats($type) {
        $key = "stats_{$type}";
        return $this->get($key);
    }
    
    /**
     * Mettre en cache les résultats d'une requête
     */
    public function cache_query($query_hash, $results, $expiration = null) {
        $key = "query_{$query_hash}";
        return $this->set($key, $results, $expiration);
    }
    
    /**
     * Obtenir les résultats d'une requête depuis le cache
     */
    public function get_cached_query($query_hash) {
        $key = "query_{$query_hash}";
        return $this->get($key);
    }
    
    /**
     * Générer une clé de cache pour une requête
     */
    public function generate_query_hash($sql, $params = []) {
        $data = $sql . serialize($params);
        return md5($data);
    }
    
    /**
     * Obtenir la clé de cache complète
     */
    private function get_cache_key($key) {
        return $this->cache_prefix . $key;
    }
    
    /**
     * Activer/désactiver le cache
     */
    public function set_cache_enabled($enabled) {
        $this->cache_enabled = (bool) $enabled;
        update_option('qr_kermesse_cache_enabled', $this->cache_enabled);
        
        if (!$enabled) {
            $this->flush();
        }
    }
    
    /**
     * Vérifier si le cache est activé
     */
    public function is_cache_enabled() {
        return $this->cache_enabled;
    }
    
    /**
     * Définir la durée par défaut du cache
     */
    public function set_default_expiration($seconds) {
        $this->default_expiration = (int) $seconds;
        update_option('qr_kermesse_cache_expiration', $this->default_expiration);
    }
    
    /**
     * Obtenir la durée par défaut du cache
     */
    public function get_default_expiration() {
        return $this->default_expiration;
    }
    
    /**
     * Obtenir les statistiques du cache
     */
    public function get_cache_stats() {
        // Compter les transients du plugin
        global $wpdb;
        
        $prefix = $wpdb->prefix . 'transient_' . $this->cache_prefix;
        
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
            $prefix . '%'
        ));
        
        return [
            'enabled' => $this->cache_enabled,
            'default_expiration' => $this->default_expiration,
            'cached_items' => (int) $count,
            'cache_prefix' => $this->cache_prefix
        ];
    }
    
    /**
     * Nettoyer les caches expirés
     */
    public function cleanup_expired() {
        global $wpdb;
        
        // Les transients expirés sont automatiquement nettoyés par WordPress
        // mais on peut forcer le nettoyage
        $timeout_prefix = $wpdb->prefix . 'transient_timeout_' . $this->cache_prefix;
        $current_time = time();
        
        $expired = $wpdb->get_results($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} 
             WHERE option_name LIKE %s AND option_value < %d",
            $timeout_prefix . '%',
            $current_time
        ));
        
        $deleted = 0;
        foreach ($expired as $timeout) {
            $transient_name = str_replace('_transient_timeout_', '_transient_', $timeout->option_name);
            delete_option($timeout->option_name);
            delete_option($transient_name);
            $deleted++;
        }
        
        return $deleted;
    }
}

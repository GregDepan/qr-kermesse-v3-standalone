<?php
/**
 * Classe modèle pour les templates d'emails QR Kermesse
 * 
 * ⚠️ ATTENTION - CODE VALIDÉ ET FONCTIONNEL ⚠️
 * Cette classe a été validée le 23/06/2025 et fonctionne correctement.
 * NE PAS MODIFIER sans accord préalable avec l'utilisateur.
 * 
 * Fonctionnalités implémentées :
 * - CRUD complet pour les templates d'emails
 * - Intégration avec admin-emails-tab.php
 * - Support des types : welcome, reminder, quota_approved, quota_refused
 * - Utilisée par ajax_approve_request pour les emails de quota
 * 
 * @version 1.0 - Stable
 * @last_validated 2025-06-23
 * @used_by admin-emails-tab.php, ajax_approve_request
 */
if (!defined('ABSPATH')) exit;

/**
 * ⚠️ CLASSE CRITIQUE - NE PAS MODIFIER ⚠️
 * Cette classe est utilisée par le système de templates d'emails
 * et par les fonctions AJAX de gestion des quotas
 */
class QR_Kermesse_Email_Template {
    private $table;
    private $wpdb;    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table = $wpdb->prefix . 'qr_kermesse_email_templates';
    }

    /**
     * ⚠️ MÉTHODES CRITIQUES - VALIDÉES ET UTILISÉES ⚠️
     * Ces méthodes sont utilisées par admin-emails-tab.php et ajax_approve_request
     * NE PAS MODIFIER la structure ou les noms de méthodes
     */

    public function get($id) {
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id));
    }    public function get_by_event_type($event_id, $type) {
        // ⚠️ MÉTHODE CRITIQUE utilisée par ajax_approve_request
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$this->table} WHERE event_id = %d AND type = %s", $event_id, $type));
    }    public function insert($data) {
        // ⚠️ MÉTHODE CRITIQUE utilisée par admin-emails-tab.php
        $this->wpdb->insert($this->table, $data);
        return $this->wpdb->insert_id;
    }

    public function update($id, $data) {
        // ⚠️ MÉTHODE CRITIQUE utilisée par admin-emails-tab.php
        return $this->wpdb->update($this->table, $data, ['id' => $id]);
    }

    public function delete($id) {
        return $this->wpdb->delete($this->table, ['id' => $id]);
    }    public function all($event_id = null) {
        if ($event_id) {
            return $this->wpdb->get_results($this->wpdb->prepare("SELECT * FROM {$this->table} WHERE event_id = %d", $event_id));
        }
        return $this->wpdb->get_results("SELECT * FROM {$this->table}");
    }
}

/*
 * ⚠️ FIN DE CLASSE VALIDÉE ⚠️
 * Cette classe est intégrée et fonctionnelle
 * Validée le 23/06/2025 pour le système de templates d'emails
 * Utilisée par : admin-emails-tab.php, ajax_approve_request, create-quota-templates.php
 */

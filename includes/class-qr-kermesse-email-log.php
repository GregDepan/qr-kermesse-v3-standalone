<?php
/**
 * Classe modèle pour les logs d'emails QR Kermesse
 */
if (!defined('ABSPATH')) exit;

class QR_Kermesse_Email_Log {
    private $table;
    private $wpdb;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table = $wpdb->prefix . 'qr_kermesse_email_logs';
    }

    public function get($id) {
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id));
    }

    public function insert($data) {
        $this->wpdb->insert($this->table, $data);
        return $this->wpdb->insert_id;
    }

    public function update($id, $data) {
        return $this->wpdb->update($this->table, $data, ['id' => $id]);
    }

    public function delete($id) {
        return $this->wpdb->delete($this->table, ['id' => $id]);
    }

    public function all($event_id = null, $participant_id = null) {
        $where = [];
        $params = [];
        if ($event_id) {
            $where[] = 'event_id = %d';
            $params[] = $event_id;
        }
        if ($participant_id) {
            $where[] = 'participant_id = %d';
            $params[] = $participant_id;
        }
        $sql = "SELECT * FROM {$this->table}";
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
            return $this->wpdb->get_results($this->wpdb->prepare($sql, ...$params));
        }
        return $this->wpdb->get_results($sql);
    }
}

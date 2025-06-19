<?php
/**
 * Classe d'import CSV
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_CSV_Import
 */
class QR_Kermesse_CSV_Import {
    
    private static $instance = null;
    private $database;
    private $participants;
    
    private function __construct() {
        if (class_exists('QR_Kermesse_Database')) {
            $this->database = QR_Kermesse_Database::get_instance();
        }
        
        if (class_exists('QR_Kermesse_Participants')) {
            $this->participants = QR_Kermesse_Participants::get_instance();
        }
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Importer un fichier CSV
     */
    public function import_file($file, $options = []) {
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'Erreur lors du téléchargement du fichier'];
        }
        
        // Vérifier le type de fichier
        $file_type = wp_check_filetype($file['name']);
        if ($file_type['ext'] !== 'csv') {
            return ['success' => false, 'message' => 'Le fichier doit être au format CSV'];
        }
        
        // Lire le fichier CSV
        $handle = fopen($file['tmp_name'], 'r');
        if (!$handle) {
            return ['success' => false, 'message' => 'Impossible de lire le fichier'];
        }
        
        $results = [
            'success' => true,
            'imported' => 0,
            'errors' => [],
            'total_rows' => 0
        ];
        
        $event_id = intval($options['event_id'] ?? 0);
        if (!$event_id) {
            fclose($handle);
            return ['success' => false, 'message' => 'ID d\'événement requis'];
        }
        
        // Lire l'en-tête
        $headers = fgetcsv($handle);
        if (!$headers) {
            fclose($handle);
            return ['success' => false, 'message' => 'En-têtes CSV non trouvés'];
        }
        
        // Mapper les colonnes
        $column_map = $this->map_columns($headers, $options['column_mapping'] ?? []);
        
        $row_number = 1;
        while (($data = fgetcsv($handle)) !== false) {
            $row_number++;
            $results['total_rows']++;
            
            // Mapper les données
            $participant_data = $this->map_row_data($data, $column_map);
            $participant_data['event_id'] = $event_id;
            
            // Valider et importer
            $validation = $this->validate_participant_data($participant_data);
            if ($validation['valid']) {
                if ($this->participants && $this->participants->add_participant($participant_data)) {
                    $results['imported']++;
                } else {
                    $results['errors'][] = "Ligne {$row_number}: Erreur lors de l'ajout";
                }
            } else {
                $results['errors'][] = "Ligne {$row_number}: " . $validation['message'];
            }
        }
        
        fclose($handle);
        return $results;
    }
    
    /**
     * Mapper les colonnes CSV
     */
    private function map_columns($headers, $mapping = []) {
        $default_mapping = [
            'name' => ['nom', 'name', 'prénom nom', 'prenom nom'],
            'email' => ['email', 'e-mail', 'mail'],
            'phone' => ['téléphone', 'telephone', 'phone', 'tel'],
            'guest_quota' => ['invités', 'invites', 'quota', 'guests']
        ];
        
        $column_map = [];
        
        foreach ($headers as $index => $header) {
            $header = strtolower(trim($header));
            
            // Vérifier le mapping personnalisé
            if (isset($mapping[$index])) {
                $column_map[$mapping[$index]] = $index;
                continue;
            }
            
            // Mapping automatique
            foreach ($default_mapping as $field => $possible_names) {
                if (in_array($header, $possible_names)) {
                    $column_map[$field] = $index;
                    break;
                }
            }
        }
        
        return $column_map;
    }
    
    /**
     * Mapper les données d'une ligne
     */
    private function map_row_data($data, $column_map) {
        $participant_data = [
            'name' => '',
            'email' => '',
            'phone' => '',
            'guest_quota' => 0
        ];
        
        foreach ($column_map as $field => $index) {
            if (isset($data[$index])) {
                $participant_data[$field] = trim($data[$index]);
            }
        }
        
        return $participant_data;
    }
    
    /**
     * Valider les données d'un participant
     */
    private function validate_participant_data($data) {
        // Nom requis
        if (empty($data['name'])) {
            return ['valid' => false, 'message' => 'Nom requis'];
        }
        
        // Email requis et valide
        if (empty($data['email'])) {
            return ['valid' => false, 'message' => 'Email requis'];
        }
        
        if (!is_email($data['email'])) {
            return ['valid' => false, 'message' => 'Email invalide'];
        }
        
        // Vérifier si l'email existe déjà pour cet événement
        if ($this->database) {
            $existing = $this->database->get_var(
                "SELECT id FROM {$this->database->get_table_name('participants')} 
                 WHERE event_id = %d AND email = %s",
                [$data['event_id'], $data['email']]
            );
            
            if ($existing) {
                return ['valid' => false, 'message' => 'Email déjà utilisé pour cet événement'];
            }
        }
        
        // Quota d'invités (nombre entier positif)
        $data['guest_quota'] = intval($data['guest_quota'] ?? 0);
        if ($data['guest_quota'] < 0) {
            $data['guest_quota'] = 0;
        }
        
        return ['valid' => true, 'data' => $data];
    }
    
    /**
     * Générer un template CSV pour téléchargement
     */
    public function generate_template() {
        $headers = ['Nom', 'Email', 'Téléphone', 'Quota invités'];
        $sample_data = [
            ['Jean Dupont', 'jean.dupont@email.com', '0123456789', '2'],
            ['Marie Martin', 'marie.martin@email.com', '0987654321', '1']
        ];
        
        // Créer le CSV
        $output = fopen('php://temp', 'r+');
        fputcsv($output, $headers);
        
        foreach ($sample_data as $row) {
            fputcsv($output, $row);
        }
        
        rewind($output);
        $csv_content = stream_get_contents($output);
        fclose($output);
        
        return $csv_content;
    }
}
?>

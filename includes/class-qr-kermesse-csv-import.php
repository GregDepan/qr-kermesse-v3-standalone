<?php
/**
 * Classe d'import CSV pour les participants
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
     * Importer un fichier CSV de participants
     * 
     * @param array $file Fichier uploadé ($_FILES['csv_file'])
     * @param array $options Options d'import (event_id requis)
     * @return array Résultat de l'import
     */
    public function import_file($file, $options = []) {
        // Vérifier les dépendances
        if (!$this->database || !$this->participants) {
            return [
                'success' => false,
                'message' => 'Classes requises non disponibles',
                'imported' => 0,
                'total_rows' => 0,
                'errors' => []
            ];
        }
        
        // Vérifier l'event_id
        $event_id = intval($options['event_id'] ?? 0);
        if (!$event_id) {
            return [
                'success' => false,
                'message' => 'ID d\'événement requis',
                'imported' => 0,
                'total_rows' => 0,
                'errors' => []
            ];
        }
        
        // Vérifier le fichier
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return [
                'success' => false,
                'message' => 'Fichier invalide ou non uploadé',
                'imported' => 0,
                'total_rows' => 0,
                'errors' => []
            ];
        }
        
        // Vérifier l'extension
        $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($file_extension !== 'csv') {
            return [
                'success' => false,
                'message' => 'Le fichier doit être un CSV',
                'imported' => 0,
                'total_rows' => 0,
                'errors' => []
            ];
        }
        
        // Ouvrir le fichier
        $handle = @fopen($file['tmp_name'], 'r');
        if ($handle === false) {
            return [
                'success' => false,
                'message' => 'Impossible d\'ouvrir le fichier CSV',
                'imported' => 0,
                'total_rows' => 0,
                'errors' => []
            ];
        }
        
        // Lire l'en-tête (première ligne)
        $header = fgetcsv($handle, 1000, ',');
        if ($header === false) {
            fclose($handle);
            return [
                'success' => false,
                'message' => 'Le fichier CSV est vide ou invalide',
                'imported' => 0,
                'total_rows' => 0,
                'errors' => []
            ];
        }
        
        // Normaliser les noms de colonnes (enlever espaces, mettre en minuscules)
        $header = array_map(function($col) {
            return strtolower(trim($col));
        }, $header);
        
        // Vérifier que les colonnes essentielles existent (email OPTIONNEL depuis 3.0.49 :
        // import de participants sans adresse mail — recherche au scanner par leur nom)
        $email_index = array_search('email', $header);
        $name_index = array_search('nom', $header);
        if ($name_index === false && $email_index === false) {
            fclose($handle);
            return [
                'success' => false,
                'message' => 'Le CSV doit contenir au moins une colonne "Nom" (les colonnes reconnues : Nom, Prénom, Email, Téléphone, Quota invités)',
                'imported' => 0,
                'total_rows' => 0,
                'errors' => []
            ];
        }
        
        // Trouver les indices des autres colonnes optionnelles
        $name_index = array_search('nom', $header);
        $first_name_index = array_search('prénom', $header);
        $phone_index = array_search('téléphone', $header);
        $quota_index = array_search('quota invités', $header);
        
        // Si les colonnes ne sont pas trouvées avec accents, essayer sans accents
        if ($first_name_index === false) {
            $first_name_index = array_search('prenom', $header);
        }
        if ($phone_index === false) {
            $phone_index = array_search('telephone', $header);
        }
        if ($quota_index === false) {
            $quota_index = array_search('quota invites', $header);
        }
        
        // Compteurs
        $imported = 0;
        $total_rows = 0;
        $errors = [];
        
        // Lire les lignes de données
        while (($row = fgetcsv($handle, 1000, ',')) !== false) {
            $total_rows++;
            $line_number = $total_rows + 1; // +1 pour l'en-tête
            
            // Ignorer les lignes vides
            if (empty(array_filter($row))) {
                continue;
            }
            
            // Récupérer l'email (OPTIONNEL depuis 3.0.49)
            $email = ($email_index !== false && isset($row[$email_index])) ? trim($row[$email_index]) : '';
            if (!empty($email) && !is_email($email)) {
                $errors[] = "Ligne $line_number : Email invalide ($email)";
                continue;
            }
            
            // Préparer les données du participant
            $participant_data = [
                'event_id' => $event_id,
                'email' => $email,
                'email_optional' => empty($email),
                'name' => ($name_index !== false && isset($row[$name_index])) ? trim($row[$name_index]) : '',
                'first_name' => ($first_name_index !== false && isset($row[$first_name_index])) ? trim($row[$first_name_index]) : '',
                'phone' => ($phone_index !== false && isset($row[$phone_index])) ? trim($row[$phone_index]) : '',
                'guest_quota' => ($quota_index !== false && isset($row[$quota_index])) ? intval($row[$quota_index]) : 0
            ];
            
            // Ajouter le participant
            $result = $this->participants->add_participant($participant_data);
            
            if ($result) {
                $imported++;
            } else {
                // Vérifier si c'est un doublon (seulement si un email est renseigné ;
                // sans email, l'échec est une erreur SQL — lire la vraie cause)
                $existing = !empty($email) ? $this->database->get_var(
                    "SELECT id FROM {$this->database->get_table_name('participants')} 
                     WHERE event_id = %d AND email = %s",
                    [$event_id, $email]
                ) : null;
                
                if ($existing) {
                    $errors[] = "Ligne $line_number : Email déjà existant ($email)";
                } else {
                    $errors[] = "Ligne $line_number : Erreur lors de l'ajout du participant ($email)";
                }
            }
        }
        
        fclose($handle);
        
        // Retourner le résultat
        return [
            'success' => true,
            'message' => sprintf(
                '%d participant(s) importé(s) sur %d ligne(s) traitée(s)',
                $imported,
                $total_rows
            ),
            'imported' => $imported,
            'total_rows' => $total_rows,
            'errors' => $errors
        ];
    }
}


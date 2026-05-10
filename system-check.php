<?php
/**
 * ⚠️ SCRIPT DE VÉRIFICATION SYSTÈME QR KERMESSE ⚠️
 * 
 * Ce script vérifie l'intégrité du système d'emails
 * À exécuter après toute modification des fichiers critiques
 * 
 * Usage : Inclure ce fichier dans WordPress ou l'exécuter via WP-CLI
 */

// Sécurité WordPress
if (!defined('ABSPATH')) {
    // Si exécuté en ligne de commande, charger WordPress
    require_once __DIR__ . '/../../../wp-load.php';
}

/**
 * Vérifications d'intégrité du système QR Kermesse
 */
class QR_Kermesse_System_Check {
    
    private $errors = [];
    private $warnings = [];
    private $success = [];
    
    public function run_all_checks() {
        echo "🛡️ VÉRIFICATION SYSTÈME QR KERMESSE V3 🛡️\n";
        echo "=" . str_repeat("=", 50) . "\n\n";
        
        $this->check_file_integrity();
        $this->check_class_loading();
        $this->check_method_visibility();
        $this->check_database_tables();
        $this->check_email_system();
        
        $this->display_results();
    }
    
    private function check_file_integrity() {
        echo "📁 Vérification des fichiers critiques...\n";
        
        $critical_files = [
            'includes/class-qr-kermesse-admin.php',
            'includes/class-qr-kermesse-email.php',
            'includes/class-qr-kermesse-email-template.php',
            'qr-kermesse.php'
        ];
        
        foreach ($critical_files as $file) {
            $path = QR_KERMESSE_PATH . $file;
            if (!file_exists($path)) {
                $this->errors[] = "❌ Fichier manquant : $file";
            } else {
                // Vérifier la syntaxe PHP
                $syntax_check = shell_exec("php -l \"$path\" 2>&1");
                if (strpos($syntax_check, 'No syntax errors') === false) {
                    $this->errors[] = "❌ Erreur syntaxe dans $file : " . trim($syntax_check);
                } else {
                    $this->success[] = "✅ $file : OK";
                }
            }
        }
    }
    
    private function check_class_loading() {
        echo "🔧 Vérification du chargement des classes...\n";
        
        $critical_classes = [
            'QR_Kermesse_Admin',
            'QR_Kermesse_Email',
            'QR_Kermesse_Email_Template'
        ];
        
        foreach ($critical_classes as $class) {
            if (!class_exists($class)) {
                $this->errors[] = "❌ Classe non chargée : $class";
            } else {
                $this->success[] = "✅ Classe $class : OK";
            }
        }
    }
    
    private function check_method_visibility() {
        echo "👁️ Vérification des méthodes critiques...\n";
        
        if (class_exists('QR_Kermesse_Email')) {
            $reflection = new ReflectionClass('QR_Kermesse_Email');
            
            $critical_methods = [
                'generate_qr_code_image',
                'generate_modification_token',
                'process_email_variables',
                'send_email'
            ];
            
            foreach ($critical_methods as $method) {
                if (!$reflection->hasMethod($method)) {
                    $this->errors[] = "❌ Méthode manquante : QR_Kermesse_Email::$method";
                } else {
                    $method_obj = $reflection->getMethod($method);
                    if (!$method_obj->isPublic()) {
                        $this->errors[] = "❌ Méthode non publique : QR_Kermesse_Email::$method (doit être PUBLIC)";
                    } else {
                        $this->success[] = "✅ Méthode QR_Kermesse_Email::$method : PUBLIC OK";
                    }
                }
            }
        }
        
        if (class_exists('QR_Kermesse_Admin')) {
            $reflection = new ReflectionClass('QR_Kermesse_Admin');
            
            $ajax_methods = [
                'ajax_send_participant_email',
                'ajax_approve_request'
            ];
            
            foreach ($ajax_methods as $method) {
                if (!$reflection->hasMethod($method)) {
                    $this->errors[] = "❌ Méthode AJAX manquante : QR_Kermesse_Admin::$method";
                } else {
                    $this->success[] = "✅ Méthode AJAX QR_Kermesse_Admin::$method : OK";
                }
            }
        }
    }
    
    private function check_database_tables() {
        echo "🗄️ Vérification des tables de base de données...\n";
        
        if (class_exists('QR_Kermesse_Database')) {
            $db = QR_Kermesse_Database::get_instance();
            if ($db && $db->tables_exist()) {
                $this->success[] = "✅ Tables de base de données : OK";
            } else {
                $this->warnings[] = "⚠️ Tables de base de données non créées";
            }
        } else {
            $this->warnings[] = "⚠️ Classe QR_Kermesse_Database non disponible";
        }
    }
    
    private function check_email_system() {
        echo "📧 Vérification du système d'emails...\n";
        
        // Vérifier les hooks AJAX
        $ajax_actions = [
            'wp_ajax_qr_kermesse_send_participant_email',
            'wp_ajax_qr_kermesse_approve_request'
        ];
        
        foreach ($ajax_actions as $action) {
            if (has_action($action)) {
                $this->success[] = "✅ Hook AJAX $action : enregistré";
            } else {
                $this->errors[] = "❌ Hook AJAX $action : non enregistré";
            }
        }
        
        // Vérifier la configuration d'envoi d'emails
        if (function_exists('wp_mail')) {
            $this->success[] = "✅ Fonction wp_mail disponible";
        } else {
            $this->errors[] = "❌ Fonction wp_mail non disponible";
        }
    }
    
    private function display_results() {
        echo "\n" . str_repeat("=", 60) . "\n";
        echo "📊 RÉSULTATS DE VÉRIFICATION\n";
        echo str_repeat("=", 60) . "\n\n";
        
        if (!empty($this->success)) {
            echo "✅ SUCCÈS (" . count($this->success) . "):\n";
            foreach ($this->success as $msg) {
                echo "   $msg\n";
            }
            echo "\n";
        }
        
        if (!empty($this->warnings)) {
            echo "⚠️ AVERTISSEMENTS (" . count($this->warnings) . "):\n";
            foreach ($this->warnings as $msg) {
                echo "   $msg\n";
            }
            echo "\n";
        }
        
        if (!empty($this->errors)) {
            echo "❌ ERREURS (" . count($this->errors) . "):\n";
            foreach ($this->errors as $msg) {
                echo "   $msg\n";
            }
            echo "\n";
        }
        
        // Statut global
        if (empty($this->errors)) {
            echo "🎉 SYSTÈME FONCTIONNEL - Aucune erreur critique détectée\n";
        } else {
            echo "🚨 PROBLÈMES DÉTECTÉS - Corriger les erreurs avant utilisation\n";
        }
        
        echo "\nVérification terminée : " . date('Y-m-d H:i:s') . "\n";
    }
}

// Exécution si appelé directement
if (basename(__FILE__) === basename($_SERVER['SCRIPT_NAME'] ?? '')) {
    $checker = new QR_Kermesse_System_Check();
    $checker->run_all_checks();
}

/**
 * Fonction d'aide pour exécution manuelle
 */
function qr_kermesse_check_system() {
    $checker = new QR_Kermesse_System_Check();
    $checker->run_all_checks();
}
?>

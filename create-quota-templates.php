<?php
/**
 * Script pour créer les templates de quota manquants
 * À exécuter une seule fois après la mise à jour
 */

// Sécurité WordPress
if (!defined('WP_CLI') && !defined('ABSPATH')) {
    // Si on n'est pas en ligne de commande WP-CLI, charger WordPress
    require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/wp-load.php';
}

// Vérifier que nous sommes dans l'admin ou WP-CLI
if (!is_admin() && !defined('WP_CLI')) {
    wp_die('Accès non autorisé');
}

// Charger les classes nécessaires
require_once __DIR__ . '/includes/class-qr-kermesse-database.php';
require_once __DIR__ . '/includes/class-qr-kermesse-email-template.php';

echo "<h1>Création des templates de quota manquants</h1>\n";

try {
    $database = QR_Kermesse_Database::get_instance();
    $email_template = new QR_Kermesse_Email_Template();
    
    // Templates par défaut (comme dans admin-emails-tab.php)
    $default_templates = [
        'quota_approved' => "Bonjour {{prenom}},<br><br>Votre demande de quota a été <b>approuvée</b> pour l'événement {{evenement}} le {{date}}.<br>QR code :<br>{{qr_image}}<br><br>Merci !",
        'quota_refused' => "Bonjour {{prenom}},<br><br>Votre demande de quota a été <b>refusée</b> pour l'événement {{evenement}} le {{date}}.<br>Pour toute question, contactez-nous.<br><br>Merci !"
    ];
    
    // Récupérer tous les événements
    $events = $database->get_results("SELECT id, name FROM {$database->get_table_name('events')}");
    
    echo "<p>Événements trouvés : " . count($events) . "</p>\n";
    
    $created_count = 0;
    
    foreach ($events as $event) {
        echo "<p>Traitement de l'événement : {$event->name} (ID: {$event->id})</p>\n";
        
        foreach ($default_templates as $type => $body) {
            // Vérifier si le template existe
            $existing = $email_template->get_by_event_type($event->id, $type);
            
            if (!$existing) {
                // Créer le template
                $subject = ($type === 'quota_approved') ? 'Quota approuvé' : 'Quota refusé';
                
                $result = $email_template->insert([
                    'event_id' => $event->id,
                    'type' => $type,
                    'subject' => $subject,
                    'body' => $body,
                    'last_update' => current_time('mysql')
                ]);
                
                if ($result) {
                    echo "  - ✅ Template '$type' créé (ID: $result)<br>\n";
                    $created_count++;
                } else {
                    echo "  - ❌ Erreur lors de la création du template '$type'<br>\n";
                }
            } else {
                echo "  - ✓ Template '$type' existe déjà (ID: {$existing->id})<br>\n";
            }
        }
    }
    
    echo "<p><strong>✅ Terminé ! $created_count templates de quota créés.</strong></p>\n";
    
} catch (Exception $e) {
    echo "<p><strong>❌ Erreur : " . $e->getMessage() . "</strong></p>\n";
}

// Si appelé depuis le navigateur, afficher un lien de retour
if (!defined('WP_CLI')) {
    echo '<p><a href="' . admin_url('admin.php?page=qr-kermesse-quota-requests') . '">← Retour aux demandes de quota</a></p>';
    echo '<p><a href="' . admin_url('admin.php?page=qr-kermesse-emails') . '">→ Gérer les templates d\'emails</a></p>';
    echo '<p><em>Note : Pour accéder à ce script via l\'admin, copiez cette URL : ' . plugin_dir_url(__FILE__) . 'create-quota-templates.php</em></p>';
}

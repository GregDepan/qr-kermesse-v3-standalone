<?php
// Sécurité WordPress
if (!defined('ABSPATH')) exit;

/**
 * ⚠️ ATTENTION - CODE VALIDÉ ET FONCTIONNEL ⚠️
 * Ce fichier a été validé le 23/06/2025 et fonctionne correctement.
 * NE PAS MODIFIER sans accord préalable avec l'utilisateur.
 * 
 * Fonctionnalités implémentées :
 * - Sélection d'événement pour configuration des emails
 * - Interface unifiée avec le système de templates existant
 * - Compatibilité avec admin-emails-tab.php
 * 
 * @version 1.0 - Stable
 * @last_validated 2025-06-23
 */

// Affichage de la page de configuration des emails pour un événement
function qr_kermesse_admin_emails_page() {
    $event_id = isset($_GET['event_id']) ? intval($_GET['event_id']) : 0;
    
    if (!$event_id) {
        // Afficher la sélection d'événement
        qr_kermesse_admin_emails_event_selection();
        return;
    }
    
    // Inclure le module d'édition si non déjà chargé
    if (!function_exists('qr_kermesse_admin_event_emails_tab')) {
        require_once __DIR__ . '/admin-emails-tab.php';
    }
    echo '<div class="wrap">';
    echo '<h1>📧 Configuration des emails pour l\'événement #' . $event_id . '</h1>';
    if (function_exists('qr_kermesse_admin_event_emails_tab')) {
        qr_kermesse_admin_event_emails_tab($event_id);
    } else {
        echo '<p>Module d\'édition des emails non disponible.</p>';
    }
    echo '</div>';
}

/**
 * Afficher la sélection d'événement pour la configuration des emails
 * 
 * ⚠️ FONCTION VALIDÉE - NE PAS MODIFIER ⚠️
 * Cette fonction est intégrée au système de templates existant
 * et fonctionne correctement avec admin-emails-tab.php
 */
function qr_kermesse_admin_emails_event_selection() {
    $database = QR_Kermesse_Database::get_instance();
    
    if (!$database) {
        echo '<div class="wrap"><h1>Erreur</h1><p>Base de données non disponible.</p></div>';
        return;
    }
    
    $events = $database->get_results(
        "SELECT * FROM {$database->get_table_name('events')} ORDER BY date_start DESC"
    );
    
    ?>
    <div class="wrap">
        <h1>📧 Configuration des templates d'emails</h1>
        
        <div class="qr-kermesse-card">
            <h2>Sélectionner un événement</h2>
            <p>Choisissez l'événement pour lequel vous souhaitez configurer les templates d'emails :</p>
            
            <?php if (empty($events)): ?>
                <p><em>Aucun événement trouvé. <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=add'); ?>">Créer un événement</a></em></p>
            <?php else: ?>
                <div class="qr-kermesse-events-grid">
                    <?php foreach ($events as $event): ?>
                        <a href="<?php echo admin_url('admin.php?page=qr-kermesse-emails&event_id=' . $event->id); ?>" class="qr-kermesse-event-card">
                            <h3><?php echo esc_html($event->name); ?></h3>
                            <p><?php echo esc_html($event->location); ?></p>
                            <small>
                                <?php echo date('d/m/Y', strtotime($event->date_start)); ?> - 
                                <?php echo date('d/m/Y', strtotime($event->date_end)); ?>
                            </small>
                            <span class="status status-<?php echo esc_attr($event->status); ?>">
                                <?php echo ucfirst($event->status); ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
              <h3>Actions utiles</h3>
            <p>
                <a href="<?php echo admin_url('plugins/qr-kermesse-v3-standalone/create-quota-templates.php'); ?>" class="button button-secondary">
                    🔧 Créer les templates de quota manquants
                </a>
            </p>
            
            <!-- ⚠️ AVERTISSEMENT DÉVELOPPEUR ⚠️ -->
            <div style="margin-top: 20px; padding: 10px; background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 4px;">
                <strong>🔒 Code validé et fonctionnel</strong><br>
                <small>Ce système d'emails est intégré et validé. Toute modification doit être approuvée.</small>
            </div>
        </div>
    </div>
    <?php
}

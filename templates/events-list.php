<?php
/**
 * Template pour la liste des événements
 */

if (!defined('ABSPATH')) {
    exit;
}

// Charger les helpers
require_once QR_KERMESSE_PATH . 'templates/admin-helpers.php';

// Les événements sont préparés par la classe Admin
// Variable $events disponible ici

qr_kermesse_admin_header('Gestion des événements', 'dashicons-calendar-alt', [
    ['url' => admin_url('admin.php?page=qr-kermesse-events&action=add'), 'text' => 'Ajouter un événement']
]);

// Afficher les messages de succès
if (isset($_GET['message'])) {
    switch ($_GET['message']) {
        case 'deleted':
            echo '<div class="notice notice-success is-dismissible"><p>Événement supprimé avec succès !</p></div>';
            break;
    }
}

// Nouveaux messages
if (isset($_GET['created'])) {
    echo '<div class="notice notice-success is-dismissible"><p><strong>🎉 Événement créé avec succès !</strong> Vous pouvez maintenant ajouter des participants.</p></div>';
}
if (isset($_GET['updated'])) {
    echo '<div class="notice notice-success is-dismissible"><p><strong>✅ Événement mis à jour avec succès !</strong></p></div>';
}
if (isset($_GET['deleted'])) {
    echo '<div class="notice notice-success is-dismissible"><p><strong>🗑️ Événement supprimé avec succès !</strong> Toutes les données associées ont été effacées.</p></div>';
}
if (isset($_GET['error']) && $_GET['error'] === 'delete') {
    echo '<div class="notice notice-error is-dismissible"><p><strong>❌ Erreur lors de la suppression !</strong> Veuillez réessayer.</p></div>';
}

// Barre de recherche
?>
<div class="qr-kermesse-card">
    <h2>Rechercher un événement</h2>
    <input type="text" class="qr-kermesse-search" placeholder="Rechercher par nom..." style="width: 100%; max-width: 400px; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
</div>

<?php
// Liste des événements
qr_kermesse_info_card('Liste des événements', '');
echo '<div style="margin-top: -20px;">';

if (empty($events)) {
    qr_kermesse_message('Aucun événement trouvé. Créez votre premier événement !', 'warning');
    qr_kermesse_button('Créer un événement', admin_url('admin.php?page=qr-kermesse-events&action=add'), 'primary', 'dashicons-plus-alt');
} else {
    $headers = ['Nom', 'Date de début', 'Date de fin', 'Statut', 'Participants', 'Actions'];
    $rows = [];
    
    foreach ($events as $event) {
        $delete_url = wp_nonce_url(
            admin_url('admin.php?page=qr-kermesse-events&action=delete&id=' . $event->id),
            'delete_event_' . $event->id
        );
        
        $actions = '<div class="qr-kermesse-actions">';
        $actions .= '<a href="' . admin_url('admin.php?page=qr-kermesse-events&action=edit&id=' . $event->id) . '" class="button">Modifier</a> ';
        $actions .= '<a href="' . admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $event->id) . '" class="button">Participants</a> ';
        $actions .= '<a href="' . admin_url('admin.php?page=qr-kermesse-events&action=duplicate&id=' . $event->id) . '" class="button">Dupliquer</a> ';
        $actions .= '<a href="' . $delete_url . '" class="button button-link-delete" onclick="return confirm(\'Êtes-vous sûr de vouloir supprimer cet événement ? Cette action est irréversible.\');">Supprimer</a>';
        $actions .= '</div>';
        
        $status_badge = '<span class="qr-kermesse-status-badge status-' . esc_attr($event->status) . '">' . esc_html($event->status) . '</span>';
        
        $rows[] = [
            '<strong>' . esc_html($event->name) . '</strong>',
            date('d/m/Y H:i', strtotime($event->date_start)),
            date('d/m/Y H:i', strtotime($event->date_end)),
            $status_badge,
            $event->participant_count,
            $actions
        ];
    }
    
    qr_kermesse_table($headers, $rows);
}

echo '</div>';

// Actions en lot
?>
<div class="qr-kermesse-card">
    <h2>Actions en lot</h2>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <?php 
        qr_kermesse_button('Exporter la liste', '#', 'secondary', 'dashicons-download');
        qr_kermesse_button('Importer événements', '#', 'secondary', 'dashicons-upload');
        qr_kermesse_button('Statistiques globales', admin_url('admin.php?page=qr-kermesse-stats'), 'secondary', 'dashicons-chart-area');
        ?>
    </div>
</div>

<?php
qr_kermesse_admin_footer();
?>

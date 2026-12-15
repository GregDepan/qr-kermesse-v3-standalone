<?php
/**
 * Template moderne pour la liste des événements
 */

if (!defined('ABSPATH')) {
    exit;
}

// Les événements sont préparés par la classe Admin
// Variable $events disponible ici

// Afficher les messages de succès/erreur
if (isset($_GET['created'])) {
    $copied_msg = '';
    if (isset($_GET['copied']) && intval($_GET['copied']) > 0) {
        $copied_msg = '<p><strong>📋 ' . intval($_GET['copied']) . ' participant(s) repris'
            . (isset($_GET['copied_families']) && intval($_GET['copied_families']) > 0 ? ' (dont ' . intval($_GET['copied_families']) . ' dossier(s) famille)' : '')
            . ' :</strong> nouveaux QR codes générés, emails à renvoyer depuis la liste des participants. L\'inscription reste ouverte.</p>';
    }
    if (isset($_GET['copy_error']) && $_GET['copy_error'] !== '') {
        echo '<div class="notice notice-warning is-dismissible"><p><strong>⚠️ ' . esc_html(sanitize_text_field($_GET['copy_error'])) . '</strong></p></div>';
    }
    echo '<div class="notice notice-success is-dismissible"><p><strong>🎉 Événement créé avec succès !</strong> Vous pouvez maintenant ajouter des participants.</p>' . $copied_msg . '</div>';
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
?>

<div class="wrap qr-kermesse-admin">
    <!-- Header moderne avec actions -->
    <div class="qr-kermesse-page-header">
        <div class="qr-kermesse-page-title">
            <h1>
                <span class="dashicons dashicons-calendar-alt"></span>
                Gestion des événements
            </h1>
            <p class="qr-kermesse-page-subtitle">Créez et gérez vos événements</p>
        </div>
        <div class="qr-kermesse-page-actions">
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=add'); ?>" class="qr-kermesse-btn qr-kermesse-btn-primary">
                <span class="dashicons dashicons-plus-alt"></span>
                Nouvel événement
            </a>
        </div>
    </div>

    <!-- Barre de recherche moderne -->
    <div class="qr-kermesse-card qr-kermesse-search-section">
        <div class="qr-kermesse-search-container">
            <div class="qr-kermesse-search-box">
                <span class="dashicons dashicons-search"></span>
                <input type="text" id="events-search" class="qr-kermesse-search-input" placeholder="Rechercher un événement..." autocomplete="off">
            </div>
            <div class="qr-kermesse-search-filters">
                <select id="status-filter" class="qr-kermesse-filter-select">
                    <option value="">Tous les statuts</option>
                    <option value="draft">Brouillon</option>
                    <option value="active">Actif</option>
                    <option value="ended">Terminé</option>
                    <option value="cancelled">Annulé</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Liste des événements -->
    <?php if (empty($events)): ?>
        <div class="qr-kermesse-empty-state">
            <div class="qr-kermesse-empty-icon">
                <span class="dashicons dashicons-calendar-alt"></span>
            </div>
            <h3>Aucun événement trouvé</h3>
            <p>Créez votre premier événement pour commencer à gérer vos participants et leurs QR codes.</p>
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=add'); ?>" class="qr-kermesse-btn qr-kermesse-btn-primary">
                <span class="dashicons dashicons-plus-alt"></span>
                Créer un événement
            </a>
        </div>
    <?php else: ?>
        <div class="qr-kermesse-events-grid" id="events-container">
            <?php foreach ($events as $event): 
                $delete_url = wp_nonce_url(
                    admin_url('admin.php?page=qr-kermesse-events&action=delete&id=' . $event->id),
                    'delete_event_' . $event->id
                );
                
                // Calculer les dates
                $start_date = new DateTime($event->date_start);
                $end_date = new DateTime($event->date_end);
                $now = new DateTime();
                
                // Status avec couleur
                $status_classes = [
                    'draft' => 'status-draft',
                    'active' => 'status-active', 
                    'ended' => 'status-ended',
                    'cancelled' => 'status-cancelled'
                ];
                $status_class = $status_classes[$event->status] ?? 'status-draft';
                
                // Status français
                $status_labels = [
                    'draft' => 'Brouillon',
                    'active' => 'Actif',
                    'ended' => 'Terminé', 
                    'cancelled' => 'Annulé'
                ];
                $status_label = $status_labels[$event->status] ?? 'Inconnu';
            ?>
                <div class="qr-kermesse-event-card" data-status="<?php echo esc_attr($event->status); ?>" data-name="<?php echo esc_attr(strtolower($event->name)); ?>">
                    <div class="qr-kermesse-event-header">
                        <div class="qr-kermesse-event-title">
                            <h3><?php echo esc_html($event->name); ?></h3>
                            <span class="qr-kermesse-status-badge <?php echo $status_class; ?>">
                                <?php echo $status_label; ?>
                            </span>
                        </div>
                        <div class="qr-kermesse-event-actions-dropdown">
                            <button class="qr-kermesse-dropdown-toggle" onclick="toggleEventActions(<?php echo $event->id; ?>)">
                                <span class="dashicons dashicons-ellipsis"></span>
                            </button>
                            <div class="qr-kermesse-dropdown-menu" id="actions-<?php echo $event->id; ?>">
                                <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=edit&id=' . $event->id); ?>" class="qr-kermesse-dropdown-item">
                                    <span class="dashicons dashicons-edit"></span>
                                    Modifier
                                </a>
                                <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $event->id); ?>" class="qr-kermesse-dropdown-item">
                                    <span class="dashicons dashicons-groups"></span>
                                    Participants (<?php echo $event->participant_count; ?>)
                                </a>
                                <a href="<?php echo admin_url('admin.php?page=qr-kermesse-emails&event_id=' . $event->id); ?>" class="qr-kermesse-dropdown-item">
                                    <span class="dashicons dashicons-email"></span>
                                    Configurer emails
                                </a>
                                <div class="qr-kermesse-dropdown-divider"></div>
                                <a href="<?php echo $delete_url; ?>" class="qr-kermesse-dropdown-item qr-kermesse-danger" onclick="return confirm('Êtes-vous sûr de vouloir supprimer cet événement ? Cette action est irréversible.');">
                                    <span class="dashicons dashicons-trash"></span>
                                    Supprimer
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <div class="qr-kermesse-event-content">
                        <?php if ($event->description): ?>
                            <p class="qr-kermesse-event-description"><?php echo esc_html(wp_trim_words($event->description, 20)); ?></p>
                        <?php endif; ?>
                        
                        <div class="qr-kermesse-event-details">
                            <div class="qr-kermesse-event-detail">
                                <span class="dashicons dashicons-location"></span>
                                <span><?php echo esc_html($event->location ?: 'Lieu non précisé'); ?></span>
                            </div>
                            <div class="qr-kermesse-event-detail">
                                <span class="dashicons dashicons-calendar"></span>
                                <span>
                                    <?php echo $start_date->format('d/m/Y H:i'); ?> - 
                                    <?php echo $end_date->format('d/m/Y H:i'); ?>
                                </span>
                            </div>
                            <div class="qr-kermesse-event-detail">
                                <span class="dashicons dashicons-groups"></span>
                                <span><?php echo $event->participant_count; ?> participants</span>
                            </div>
                        </div>
                        
                        <div class="qr-kermesse-event-actions">
                            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $event->id); ?>" class="qr-kermesse-btn qr-kermesse-btn-secondary qr-kermesse-btn-small">
                                <span class="dashicons dashicons-groups"></span>
                                Gérer participants
                            </a>
                            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=edit&id=' . $event->id); ?>" class="qr-kermesse-btn qr-kermesse-btn-primary qr-kermesse-btn-small">
                                <span class="dashicons dashicons-edit"></span>
                                Modifier
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
// Fonction de recherche en temps réel
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('events-search');
    const statusFilter = document.getElementById('status-filter');
    const eventsContainer = document.getElementById('events-container');
    
    if (searchInput && eventsContainer) {
        function filterEvents() {
            const searchTerm = searchInput.value.toLowerCase();
            const statusTerm = statusFilter.value;
            const eventCards = eventsContainer.querySelectorAll('.qr-kermesse-event-card');
            
            eventCards.forEach(card => {
                const name = card.getAttribute('data-name') || '';
                const status = card.getAttribute('data-status') || '';
                
                const matchesSearch = name.includes(searchTerm);
                const matchesStatus = !statusTerm || status === statusTerm;
                
                if (matchesSearch && matchesStatus) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        }
        
        searchInput.addEventListener('input', filterEvents);
        statusFilter.addEventListener('change', filterEvents);
    }
});

// Fonction pour toggle les actions
function toggleEventActions(eventId) {
    const menu = document.getElementById('actions-' + eventId);
    const allMenus = document.querySelectorAll('.qr-kermesse-dropdown-menu');
    
    // Fermer tous les autres menus
    allMenus.forEach(m => {
        if (m !== menu) {
            m.classList.remove('show');
        }
    });
    
    // Toggle le menu actuel
    menu.classList.toggle('show');
}

// Fermer les menus en cliquant ailleurs
document.addEventListener('click', function(e) {
    if (!e.target.closest('.qr-kermesse-event-actions-dropdown')) {
        document.querySelectorAll('.qr-kermesse-dropdown-menu').forEach(menu => {
            menu.classList.remove('show');
        });
    }
});
</script>

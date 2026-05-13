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
?>

<div class="wrap qr-kermesse-admin">
    <!-- Header moderne avec actions -->
    <div class="qr-kermesse-dashboard-header">
        <div class="qr-kermesse-welcome">
            <h1>
                <span class="dashicons dashicons-calendar-alt"></span>
                Gestion des événements
            </h1>
            <p class="qr-kermesse-subtitle">Créez et gérez vos événements</p>
        </div>
        <div class="qr-kermesse-quick-actions">
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=add'); ?>" class="qr-kermesse-button primary">
                <span class="dashicons dashicons-plus-alt"></span>
                Nouvel événement
            </a>
        </div>
    </div>

    <!-- Barre de recherche moderne -->
    <div class="qr-kermesse-card">
        <div class="qr-kermesse-search-container" style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap;">
            <div class="qr-kermesse-search-box" style="flex: 1; min-width: 250px; position: relative;">
                <span class="dashicons dashicons-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--qr-text-light);"></span>
                <input type="text" id="events-search" class="qr-kermesse-search-input" placeholder="Rechercher un événement..." autocomplete="off" style="width: 100%; padding: 0.5rem 0.75rem 0.5rem 2.5rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem;">
            </div>
            <div class="qr-kermesse-search-filters">
                <select id="status-filter" class="qr-kermesse-filter-select" style="padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; background: var(--qr-bg-white);">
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
        <div class="qr-kermesse-card qr-kermesse-empty-state" style="text-align: center; padding: 3rem 2rem;">
            <div class="qr-kermesse-empty-icon" style="margin-bottom: 1.5rem;">
                <span class="dashicons dashicons-calendar-alt" style="font-size: 48px; color: var(--qr-text-light);"></span>
            </div>
            <h3 style="margin-bottom: 0.5rem; color: var(--qr-heading);">Aucun événement trouvé</h3>
            <p style="color: var(--qr-text); margin-bottom: 1.5rem;">Créez votre premier événement pour commencer à gérer vos participants et leurs QR codes.</p>
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=add'); ?>" class="qr-kermesse-button primary">
                <span class="dashicons dashicons-plus-alt"></span>
                Créer un événement
            </a>
        </div>
    <?php else: ?>
        <div class="qr-kermesse-grid cols-3" id="events-container" style="margin-top: 1.5rem;">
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
                    'draft' => 'draft',
                    'active' => 'active', 
                    'ended' => 'ended',
                    'cancelled' => 'cancelled'
                ];
                $status_class = $status_classes[$event->status] ?? 'draft';
                
                // Status français
                $status_labels = [
                    'draft' => 'Brouillon',
                    'active' => 'Actif',
                    'ended' => 'Terminé', 
                    'cancelled' => 'Annulé'
                ];
                $status_label = $status_labels[$event->status] ?? 'Inconnu';
            ?>
                <div class="qr-kermesse-card qr-kermesse-event-card" data-status="<?php echo esc_attr($event->status); ?>" data-name="<?php echo esc_attr(strtolower($event->name)); ?>" style="display: flex; flex-direction: column; padding: 0;">
                    <div class="qr-kermesse-event-header" style="display: flex; justify-content: space-between; align-items: flex-start; padding: 1.5rem; border-bottom: 1px solid var(--qr-border);">
                        <div class="qr-kermesse-event-title" style="flex: 1;">
                            <h3 style="margin: 0 0 0.75rem 0; font-size: 1.125rem; color: var(--qr-heading);"><?php echo esc_html($event->name); ?></h3>
                            <span class="qr-kermesse-status-badge <?php echo $status_class; ?>">
                                <?php echo $status_label; ?>
                            </span>
                        </div>
                        <div class="qr-kermesse-event-actions-dropdown" style="position: relative;">
                            <button class="qr-kermesse-button icon secondary" onclick="toggleEventActions(<?php echo $event->id; ?>)" style="padding: 0.375rem 0.5rem;">
                                <span class="dashicons dashicons-ellipsis"></span>
                            </button>
                            <div class="qr-kermesse-dropdown-menu" id="actions-<?php echo $event->id; ?>" style="position: absolute; right: 0; top: 100%; background: var(--qr-bg-white); border: 1px solid var(--qr-border); border-radius: var(--qr-radius); box-shadow: var(--qr-shadow-md); min-width: 200px; z-index: 100; display: none;">
                                <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=edit&id=' . $event->id); ?>" class="qr-kermesse-dropdown-item" style="display: block; padding: 0.625rem 1rem; color: var(--qr-text); text-decoration: none; transition: var(--qr-transition);">
                                    <span class="dashicons dashicons-edit"></span>
                                    Modifier
                                </a>
                                <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $event->id); ?>" class="qr-kermesse-dropdown-item" style="display: block; padding: 0.625rem 1rem; color: var(--qr-text); text-decoration: none; transition: var(--qr-transition);">
                                    <span class="dashicons dashicons-groups"></span>
                                    Participants (<?php echo $event->participant_count; ?>)
                                </a>
                                <a href="<?php echo admin_url('admin.php?page=qr-kermesse-emails&event_id=' . $event->id); ?>" class="qr-kermesse-dropdown-item" style="display: block; padding: 0.625rem 1rem; color: var(--qr-text); text-decoration: none; transition: var(--qr-transition);">
                                    <span class="dashicons dashicons-email"></span>
                                    Configurer emails
                                </a>
                                <div class="qr-kermesse-dropdown-divider" style="border-top: 1px solid var(--qr-border); margin: 0.25rem 0;"></div>
                                <a href="<?php echo $delete_url; ?>" class="qr-kermesse-dropdown-item qr-kermesse-danger" onclick="return confirm('Êtes-vous sûr de vouloir supprimer cet événement ? Cette action est irréversible.');" style="display: block; padding: 0.625rem 1rem; color: var(--qr-error); text-decoration: none; transition: var(--qr-transition);">
                                    <span class="dashicons dashicons-trash"></span>
                                    Supprimer
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <div class="qr-kermesse-event-content" style="flex: 1; padding: 1.5rem;">
                        <?php if ($event->description): ?>
                            <p class="qr-kermesse-event-description" style="color: var(--qr-text); font-size: 0.875rem; margin-bottom: 1rem; line-height: 1.5;"><?php echo esc_html(wp_trim_words($event->description, 20)); ?></p>
                        <?php endif; ?>
                        
                        <div class="qr-kermesse-event-details" style="display: flex; flex-direction: column; gap: 0.5rem; margin-bottom: 1.5rem;">
                            <div class="qr-kermesse-event-detail" style="display: flex; align-items: center; gap: 0.5rem; color: var(--qr-text); font-size: 0.875rem;">
                                <span class="dashicons dashicons-location" style="color: var(--qr-text-light);"></span>
                                <span><?php echo esc_html($event->location ?: 'Lieu non précisé'); ?></span>
                            </div>
                            <div class="qr-kermesse-event-detail" style="display: flex; align-items: center; gap: 0.5rem; color: var(--qr-text); font-size: 0.875rem;">
                                <span class="dashicons dashicons-calendar" style="color: var(--qr-text-light);"></span>
                                <span>
                                    <?php echo $start_date->format('d/m/Y H:i'); ?> - 
                                    <?php echo $end_date->format('d/m/Y H:i'); ?>
                                </span>
                            </div>
                            <div class="qr-kermesse-event-detail" style="display: flex; align-items: center; gap: 0.5rem; color: var(--qr-text); font-size: 0.875rem;">
                                <span class="dashicons dashicons-groups" style="color: var(--qr-text-light);"></span>
                                <span><?php echo $event->participant_count; ?> participants</span>
                            </div>
                        </div>
                        
                        <div class="qr-kermesse-event-actions" style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: auto;">
                            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $event->id); ?>" class="qr-kermesse-button secondary" style="font-size: 0.8125rem; padding: 0.375rem 0.75rem;">
                                <span class="dashicons dashicons-groups"></span>
                                Gérer participants
                            </a>
                            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=edit&id=' . $event->id); ?>" class="qr-kermesse-button primary" style="font-size: 0.8125rem; padding: 0.375rem 0.75rem;">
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

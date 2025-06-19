<?php
/**
 * Template pour les demandes de quota d'invités
 */

if (!defined('ABSPATH')) {
    exit;
}

// Charger les helpers
require_once QR_KERMESSE_PATH . 'templates/admin-helpers.php';

// Préparer les données
$requests = [];
$stats = [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
    'total' => 0
];

if (isset($this) && $this->database) {
    // Récupérer toutes les demandes avec les informations des participants et événements
    $requests = $this->database->get_results("
        SELECT 
            pr.*,
            p.name as participant_name,
            p.email as participant_email,
            p.guest_quota as current_quota,
            e.name as event_name,
            e.id as event_id,
            u.display_name as processed_by_name
        FROM {$this->database->get_table_name('participant_requests')} pr
        JOIN {$this->database->get_table_name('participants')} p ON pr.participant_id = p.id
        JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
        LEFT JOIN {$this->wpdb->users} u ON pr.processed_by = u.ID
        ORDER BY pr.created_at DESC
    ");
    
    // Calculer les statistiques
    foreach ($requests as $request) {
        $stats[$request->status]++;
        $stats['total']++;
    }
}

qr_kermesse_admin_header('Demandes de quota d\'invités', 'dashicons-groups', [
    ['url' => admin_url('admin.php?page=qr-kermesse-events'), 'text' => '← Retour aux événements']
]);
?>

<!-- Statistiques -->
<div class="qr-kermesse-stats-row">
    <div class="qr-kermesse-stat-card">
        <h3>En attente</h3>
        <div class="stat-number stat-pending"><?php echo $stats['pending']; ?></div>
    </div>
    <div class="qr-kermesse-stat-card">
        <h3>Approuvées</h3>
        <div class="stat-number stat-approved"><?php echo $stats['approved']; ?></div>
    </div>
    <div class="qr-kermesse-stat-card">
        <h3>Rejetées</h3>
        <div class="stat-number stat-rejected"><?php echo $stats['rejected']; ?></div>
    </div>
    <div class="qr-kermesse-stat-card">
        <h3>Total</h3>
        <div class="stat-number"><?php echo $stats['total']; ?></div>
    </div>
</div>

<!-- Filtres -->
<div class="qr-kermesse-card">
    <div class="qr-kermesse-card-header">
        <h3>Filtrer les demandes</h3>
    </div>
    <div class="qr-filters">
        <div class="filter-group">
            <label for="status-filter">Statut :</label>
            <select id="status-filter">
                <option value="">Tous</option>
                <option value="pending">En attente</option>
                <option value="approved">Approuvées</option>
                <option value="rejected">Rejetées</option>
            </select>
        </div>
        <div class="filter-group">
            <label for="event-filter">Événement :</label>
            <select id="event-filter">
                <option value="">Tous les événements</option>
                <?php 
                $events = [];
                foreach ($requests as $request) {
                    if (!isset($events[$request->event_id])) {
                        $events[$request->event_id] = $request->event_name;
                        echo '<option value="' . $request->event_id . '">' . esc_html($request->event_name) . '</option>';
                    }
                }
                ?>
            </select>
        </div>
        <div class="filter-group">
            <input type="text" id="search-filter" placeholder="Rechercher un participant...">
        </div>
        <div class="filter-group">
            <button id="clear-filters" class="qr-btn qr-btn-secondary">Effacer</button>
        </div>
    </div>
</div>

<!-- Liste des demandes -->
<div class="qr-kermesse-card">
    <div class="qr-kermesse-card-header">
        <h3>Liste des demandes</h3>
        <div class="qr-bulk-actions">
            <select id="bulk-action">
                <option value="">Actions en masse</option>
                <option value="approve">Approuver</option>
                <option value="reject">Rejeter</option>
            </select>
            <button id="apply-bulk" class="qr-btn qr-btn-secondary">Appliquer</button>
        </div>
    </div>
    
    <?php if (empty($requests)): ?>
        <div class="qr-empty-state">
            <span class="dashicons dashicons-admin-users"></span>
            <h3>Aucune demande</h3>
            <p>Aucune demande de modification de quota n'a été soumise pour le moment.</p>
        </div>
    <?php else: ?>
        <div class="qr-table-container">
            <table class="qr-table" id="requests-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="select-all-requests"></th>
                        <th>Participant</th>
                        <th>Événement</th>
                        <th>Quota actuel</th>
                        <th>Nouveau quota</th>
                        <th>Raison</th>
                        <th>Date demande</th>
                        <th>Statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $request): ?>
                    <tr class="request-row" 
                        data-status="<?php echo esc_attr($request->status); ?>"
                        data-event-id="<?php echo esc_attr($request->event_id); ?>"
                        data-participant="<?php echo esc_attr(strtolower($request->participant_name . ' ' . $request->participant_email)); ?>">
                        
                        <td>
                            <input type="checkbox" class="request-checkbox" value="<?php echo $request->id; ?>"
                                   <?php echo ($request->status !== 'pending') ? 'disabled' : ''; ?>>
                        </td>
                        
                        <td>
                            <div class="participant-info">
                                <strong><?php echo esc_html($request->participant_name); ?></strong>
                                <small><?php echo esc_html($request->participant_email); ?></small>
                            </div>
                        </td>
                        
                        <td>
                            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $request->event_id); ?>">
                                <?php echo esc_html($request->event_name); ?>
                            </a>
                        </td>
                        
                        <td class="text-center">
                            <span class="quota-badge"><?php echo $request->old_quota; ?></span>
                        </td>
                        
                        <td class="text-center">
                            <span class="quota-badge quota-new"><?php echo $request->new_quota; ?></span>
                            <?php 
                            $diff = $request->new_quota - $request->old_quota;
                            if ($diff > 0): ?>
                                <small class="quota-diff positive">+<?php echo $diff; ?></small>
                            <?php elseif ($diff < 0): ?>
                                <small class="quota-diff negative"><?php echo $diff; ?></small>
                            <?php endif; ?>
                        </td>
                        
                        <td>
                            <div class="reason-text" title="<?php echo esc_attr($request->reason); ?>">
                                <?php echo esc_html(wp_trim_words($request->reason, 10)); ?>
                            </div>
                        </td>
                        
                        <td>
                            <time datetime="<?php echo $request->created_at; ?>">
                                <?php echo date('d/m/Y H:i', strtotime($request->created_at)); ?>
                            </time>
                        </td>
                        
                        <td>
                            <span class="status-badge status-<?php echo esc_attr($request->status); ?>">
                                <?php 
                                switch($request->status) {
                                    case 'pending': echo 'En attente'; break;
                                    case 'approved': echo 'Approuvée'; break;
                                    case 'rejected': echo 'Rejetée'; break;
                                    default: echo ucfirst($request->status);
                                }
                                ?>
                            </span>
                            
                            <?php if ($request->processed_at && $request->processed_by_name): ?>
                                <small class="processed-info">
                                    Par <?php echo esc_html($request->processed_by_name); ?><br>
                                    le <?php echo date('d/m/Y H:i', strtotime($request->processed_at)); ?>
                                </small>
                            <?php endif; ?>
                        </td>
                        
                        <td class="actions">
                            <?php if ($request->status === 'pending'): ?>
                                <button class="qr-btn-icon qr-btn-success approve-request" 
                                        data-request-id="<?php echo $request->id; ?>"
                                        title="Approuver">
                                    <span class="dashicons dashicons-yes"></span>
                                </button>
                                <button class="qr-btn-icon qr-btn-danger reject-request" 
                                        data-request-id="<?php echo $request->id; ?>"
                                        title="Rejeter">
                                    <span class="dashicons dashicons-no"></span>
                                </button>
                            <?php endif; ?>
                            
                            <button class="qr-btn-icon view-details" 
                                    data-request-id="<?php echo $request->id; ?>"
                                    title="Voir les détails">
                                <span class="dashicons dashicons-visibility"></span>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Modal de détails de demande -->
<div id="request-details-modal" class="qr-modal" style="display: none;">
    <div class="qr-modal-content qr-modal-large">
        <div class="qr-modal-header">
            <h3>Détails de la demande</h3>
            <button class="qr-modal-close">&times;</button>
        </div>
        <div class="qr-modal-body" id="request-details-content">
            <!-- Contenu chargé dynamiquement -->
        </div>
        <div class="qr-modal-footer">
            <button type="button" class="qr-btn qr-btn-secondary" onclick="closeModal('request-details-modal')">
                Fermer
            </button>
        </div>
    </div>
</div>

<!-- Modal de confirmation -->
<div id="confirm-action-modal" class="qr-modal" style="display: none;">
    <div class="qr-modal-content">
        <div class="qr-modal-header">
            <h3 id="confirm-title">Confirmer l'action</h3>
            <button class="qr-modal-close">&times;</button>
        </div>
        <div class="qr-modal-body">
            <p id="confirm-message">Êtes-vous sûr de vouloir effectuer cette action ?</p>
        </div>
        <div class="qr-modal-footer">
            <button type="button" class="qr-btn qr-btn-secondary" onclick="closeModal('confirm-action-modal')">
                Annuler
            </button>
            <button type="button" id="confirm-action-btn" class="qr-btn qr-btn-primary">
                Confirmer
            </button>
        </div>
    </div>
</div>

<script>
jQuery(document).ready(function($) {
    
    // Gestion des filtres
    $('#status-filter, #event-filter').on('change', applyFilters);
    $('#search-filter').on('input', applyFilters);
    $('#clear-filters').on('click', clearFilters);
    
    // Sélection multiple
    $('#select-all-requests').on('change', function() {
        $('.request-checkbox:not(:disabled)').prop('checked', $(this).is(':checked'));
    });
    
    // Actions individuelles
    $('.approve-request').on('click', function() {
        const requestId = $(this).data('request-id');
        confirmAction('approve', [requestId], 'Approuver cette demande ?');
    });
    
    $('.reject-request').on('click', function() {
        const requestId = $(this).data('request-id');
        confirmAction('reject', [requestId], 'Rejeter cette demande ?');
    });
    
    // Actions en masse
    $('#apply-bulk').on('click', function() {
        const action = $('#bulk-action').val();
        const selectedIds = [];
        
        $('.request-checkbox:checked').each(function() {
            selectedIds.push($(this).val());
        });
        
        if (!action || selectedIds.length === 0) {
            alert('Veuillez sélectionner une action et au moins une demande.');
            return;
        }
        
        const actionText = action === 'approve' ? 'approuver' : 'rejeter';
        confirmAction(action, selectedIds, `${actionText.charAt(0).toUpperCase() + actionText.slice(1)} ${selectedIds.length} demande(s) ?`);
    });
    
    // Voir les détails
    $('.view-details').on('click', function() {
        const requestId = $(this).data('request-id');
        loadRequestDetails(requestId);
    });
    
    // Fonction pour appliquer les filtres
    function applyFilters() {
        const statusFilter = $('#status-filter').val();
        const eventFilter = $('#event-filter').val();
        const searchFilter = $('#search-filter').val().toLowerCase();
        
        $('.request-row').each(function() {
            const $row = $(this);
            let show = true;
            
            // Filtre par statut
            if (statusFilter && $row.data('status') !== statusFilter) {
                show = false;
            }
            
            // Filtre par événement
            if (eventFilter && $row.data('event-id') != eventFilter) {
                show = false;
            }
            
            // Filtre par recherche
            if (searchFilter && $row.data('participant').indexOf(searchFilter) === -1) {
                show = false;
            }
            
            $row.toggle(show);
        });
    }
    
    // Fonction pour effacer les filtres
    function clearFilters() {
        $('#status-filter, #event-filter').val('');
        $('#search-filter').val('');
        $('.request-row').show();
    }
    
    // Fonction pour confirmer une action
    function confirmAction(action, requestIds, message) {
        $('#confirm-title').text(action === 'approve' ? 'Approuver les demandes' : 'Rejeter les demandes');
        $('#confirm-message').text(message);
        
        $('#confirm-action-btn').off('click').on('click', function() {
            processRequests(action, requestIds);
            closeModal('confirm-action-modal');
        });
        
        $('#confirm-action-modal').show();
    }
    
    // Fonction pour traiter les demandes
    function processRequests(action, requestIds) {
        const ajaxUrl = (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.ajaxurl : '/wp-admin/admin-ajax.php';
        const nonce = (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.nonce : '';
        
        // Désactiver les boutons pendant le traitement
        $('.approve-request, .reject-request, #apply-bulk').prop('disabled', true);
        
        let processed = 0;
        const total = requestIds.length;
        
        // Traiter chaque demande
        requestIds.forEach(function(requestId) {
            $.post(ajaxUrl, {
                action: 'qr_kermesse_approve_request',
                request_id: requestId,
                request_action: action,
                nonce: nonce
            })
            .done(function(response) {
                processed++;
                
                if (response.success) {
                    // Mettre à jour l'interface
                    updateRequestRow(requestId, action);
                }
                
                if (processed === total) {
                    // Toutes les demandes traitées
                    $('.approve-request, .reject-request, #apply-bulk').prop('disabled', false);
                    updateStats();
                    
                    // Afficher un message de succès
                    const actionText = action === 'approve' ? 'approuvées' : 'rejetées';
                    alert(`${total} demande(s) ${actionText} avec succès.`);
                }
            })
            .fail(function() {
                processed++;
                
                if (processed === total) {
                    $('.approve-request, .reject-request, #apply-bulk').prop('disabled', false);
                    alert('Erreur lors du traitement de certaines demandes.');
                }
            });
        });
    }
    
    // Fonction pour mettre à jour une ligne de demande
    function updateRequestRow(requestId, action) {
        const $row = $(`.request-checkbox[value="${requestId}"]`).closest('tr');
        const statusText = action === 'approve' ? 'Approuvée' : 'Rejetée';
        const statusClass = action === 'approve' ? 'status-approved' : 'status-rejected';
        
        // Mettre à jour le statut
        $row.find('.status-badge').removeClass('status-pending status-approved status-rejected')
            .addClass(statusClass).text(statusText);
        
        // Désactiver les actions
        $row.find('.approve-request, .reject-request').remove();
        $row.find('.request-checkbox').prop('disabled', true);
        
        // Mettre à jour data-status pour les filtres
        $row.attr('data-status', action === 'approve' ? 'approved' : 'rejected');
    }
    
    // Fonction pour charger les détails d'une demande
    function loadRequestDetails(requestId) {
        // Ici vous pourriez charger plus de détails via AJAX
        $('#request-details-content').html('<p>Chargement des détails...</p>');
        $('#request-details-modal').show();
    }
    
    // Fonction pour mettre à jour les statistiques
    function updateStats() {
        const stats = {
            pending: $('.request-row[data-status="pending"]').length,
            approved: $('.request-row[data-status="approved"]').length,
            rejected: $('.request-row[data-status="rejected"]').length
        };
        
        $('.stat-pending').text(stats.pending);
        $('.stat-approved').text(stats.approved);
        $('.stat-rejected').text(stats.rejected);
    }
    
    // Fonction pour fermer les modals
    window.closeModal = function(modalId) {
        $('#' + modalId).hide();
    };
    
    // Fermer les modals en cliquant dehors
    $(document).on('click', '.qr-modal', function(e) {
        if (e.target === this) {
            $(this).hide();
        }
    });
    
    // Fermer les modals avec le bouton X
    $('.qr-modal-close').on('click', function() {
        $(this).closest('.qr-modal').hide();
    });
});
</script>

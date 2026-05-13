<?php
/**
 * Template pour les demandes de quota d'invités - Style Sneat Moderne
 * 
 * @package QR_Kermesse
 * @version 3.0.5
 */

if (!defined('ABSPATH')) {
    exit;
}

// Préparer les données
$requests = [];
$stats = [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
    'total' => 0
];

if (isset($this) && $this->database) {
    $sql = "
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
        LEFT JOIN " . $GLOBALS['wpdb']->users . " u ON pr.processed_by = u.ID
        ORDER BY pr.created_at DESC
    ";
    
    $requests = $this->database->get_results($sql);
    
    foreach ($requests as $request) {
        $stats[$request->status]++;
        $stats['total']++;
    }
}
?>

<div class="wrap qr-kermesse-admin">
    <!-- Header moderne -->
    <div class="qr-kermesse-dashboard-header">
        <div class="qr-kermesse-welcome">
            <h1>
                <span class="dashicons dashicons-groups"></span>
                Demandes de quota d'invités
            </h1>
            <p class="qr-kermesse-subtitle">Gérez les demandes de modification de quota</p>
        </div>
        <div class="qr-kermesse-quick-actions">
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events'); ?>" class="qr-kermesse-button secondary">
                ← Retour aux événements
            </a>
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-emails'); ?>" class="qr-kermesse-button secondary">
                📧 Configurer emails
            </a>
        </div>
    </div>

    <!-- Info templates emails -->
    <div class="qr-kermesse-alert info" style="margin-bottom: 1.5rem;">
        <strong>💡 Information :</strong> Les emails d'approbation/rejet utilisent les templates configurés dans 
        <a href="<?php echo admin_url('admin.php?page=qr-kermesse-emails'); ?>" style="color: var(--qr-info); text-decoration: underline;">la gestion des templates d'emails</a>. 
        Si aucun template personnalisé n'est défini, un message par défaut sera envoyé.
    </div>

    <!-- Statistiques en grille -->
    <div class="qr-kermesse-stats-cards qr-kermesse-grid cols-4" style="margin-bottom: 1.5rem;">
        <div class="qr-kermesse-stat-item">
            <div class="qr-kermesse-stat-number" style="color: var(--qr-warning);"><?php echo $stats['pending']; ?></div>
            <div class="qr-kermesse-stat-label">En attente</div>
        </div>
        <div class="qr-kermesse-stat-item">
            <div class="qr-kermesse-stat-number" style="color: var(--qr-success);"><?php echo $stats['approved']; ?></div>
            <div class="qr-kermesse-stat-label">Approuvées</div>
        </div>
        <div class="qr-kermesse-stat-item">
            <div class="qr-kermesse-stat-number" style="color: var(--qr-error);"><?php echo $stats['rejected']; ?></div>
            <div class="qr-kermesse-stat-label">Rejetées</div>
        </div>
        <div class="qr-kermesse-stat-item">
            <div class="qr-kermesse-stat-number" style="color: var(--qr-primary);"><?php echo $stats['total']; ?></div>
            <div class="qr-kermesse-stat-label">Total</div>
        </div>
    </div>

    <!-- Filtres -->
    <div class="qr-kermesse-card" style="margin-bottom: 1.5rem;">
        <h3 style="margin-bottom: 1rem; font-size: 1rem; color: var(--qr-heading);">Filtrer les demandes</h3>
        <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
            <div style="flex: 1; min-width: 200px;">
                <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">Statut :</label>
                <select id="status-filter" style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; background: var(--qr-bg-white);">
                    <option value="">Tous</option>
                    <option value="pending">En attente</option>
                    <option value="approved">Approuvées</option>
                    <option value="rejected">Rejetées</option>
                </select>
            </div>
            <div style="flex: 1; min-width: 200px;">
                <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">Événement :</label>
                <select id="event-filter" style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; background: var(--qr-bg-white);">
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
            <div style="flex: 1; min-width: 200px;">
                <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">Recherche :</label>
                <input type="text" id="search-filter" placeholder="Participant..." style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem;">
            </div>
            <div style="align-self: flex-end;">
                <button id="clear-filters" class="qr-kermesse-button secondary" style="height: 38px;">Effacer</button>
            </div>
        </div>
    </div>

    <!-- Liste des demandes -->
    <div class="qr-kermesse-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 1px solid var(--qr-border);">
            <h3 style="margin: 0; font-size: 1rem; color: var(--qr-heading);">Liste des demandes</h3>
            <div style="display: flex; gap: 0.5rem; align-items: center;">
                <select id="bulk-action" style="padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.875rem; background: var(--qr-bg-white);">
                    <option value="">Actions en masse</option>
                    <option value="approve">Approuver</option>
                    <option value="reject">Rejeter</option>
                    <option value="delete">Supprimer</option>
                </select>
                <button id="apply-bulk" class="qr-kermesse-button secondary" style="font-size: 0.8125rem; padding: 0.375rem 0.75rem;">Appliquer</button>
            </div>
        </div>
        
        <?php if (empty($requests)): ?>
            <div class="qr-kermesse-empty-state" style="text-align: center; padding: 3rem 2rem;">
                <span class="dashicons dashicons-admin-users" style="font-size: 48px; color: var(--qr-text-light); margin-bottom: 1rem; display: block;"></span>
                <h3 style="margin-bottom: 0.5rem; color: var(--qr-heading);">Aucune demande</h3>
                <p style="color: var(--qr-text);">Aucune demande de modification de quota n'a été soumise pour le moment.</p>
            </div>
        <?php else: ?>
            <div class="qr-table-container" style="overflow-x: auto;">
                <table class="qr-kermesse-table" id="requests-table">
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
                                    <small style="color: var(--qr-text-light); font-size: 0.8125rem; display: block; margin-top: 0.25rem;"><?php echo esc_html($request->participant_email); ?></small>
                                </div>
                            </td>
                            
                            <td>
                                <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $request->event_id); ?>" style="color: var(--qr-primary); text-decoration: none;">
                                    <?php echo esc_html($request->event_name); ?>
                                </a>
                            </td>
                            
                            <td style="text-align: center;">
                                <span class="qr-kermesse-badge" style="background: var(--qr-bg-light); color: var(--qr-text);"><?php echo $request->old_quota; ?></span>
                            </td>
                            
                            <td style="text-align: center;">
                                <span class="qr-kermesse-badge" style="background: var(--qr-primary-light); color: var(--qr-primary); font-weight: 600;"><?php echo $request->new_quota; ?></span>
                                <?php 
                                $diff = $request->new_quota - $request->old_quota;
                                if ($diff > 0): ?>
                                    <small style="display: block; color: var(--qr-success); font-size: 0.75rem; margin-top: 0.25rem;">+<?php echo $diff; ?></small>
                                <?php elseif ($diff < 0): ?>
                                    <small style="display: block; color: var(--qr-error); font-size: 0.75rem; margin-top: 0.25rem;"><?php echo $diff; ?></small>
                                <?php endif; ?>
                            </td>
                            
                            <td>
                                <div class="reason-text" title="<?php echo esc_attr($request->reason); ?>" style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--qr-text); font-size: 0.875rem;">
                                    <?php echo esc_html(wp_trim_words($request->reason, 10)); ?>
                                </div>
                            </td>
                            
                            <td>
                                <time datetime="<?php echo $request->created_at; ?>" style="color: var(--qr-text-light); font-size: 0.875rem;">
                                    <?php echo date('d/m/Y H:i', strtotime($request->created_at)); ?>
                                </time>
                            </td>
                            
                            <td>
                                <span class="qr-kermesse-status-badge status-<?php echo esc_attr($request->status); ?>">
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
                                    <small style="display: block; color: var(--qr-text-light); font-size: 0.75rem; margin-top: 0.375rem;">
                                        Par <?php echo esc_html($request->processed_by_name); ?><br>
                                        <?php echo date('d/m/Y H:i', strtotime($request->processed_at)); ?>
                                    </small>
                                <?php endif; ?>
                            </td>
                            
                            <td class="actions" style="display: flex; gap: 0.25rem;">
                                <?php if ($request->status === 'pending'): ?>
                                    <button class="qr-kermesse-button icon secondary" style="padding: 0.375rem; color: var(--qr-success);" 
                                            onclick="confirmAction('approve', [<?php echo $request->id; ?>], 'Approuver cette demande ?')"
                                            title="Approuver">
                                        <span class="dashicons dashicons-yes"></span>
                                    </button>
                                    <button class="qr-kermesse-button icon secondary" style="padding: 0.375rem; color: var(--qr-error);" 
                                            onclick="confirmAction('reject', [<?php echo $request->id; ?>], 'Rejeter cette demande ?')"
                                            title="Rejeter">
                                        <span class="dashicons dashicons-no"></span>
                                    </button>
                                <?php endif; ?>
                                <button class="qr-kermesse-button icon secondary" style="padding: 0.375rem;" 
                                        onclick="loadRequestDetails(<?php echo $request->id; ?>)"
                                        title="Voir détails">
                                    <span class="dashicons dashicons-visibility"></span>
                                </button>
                                <button class="qr-kermesse-button icon danger" style="padding: 0.375rem;" 
                                        onclick="confirmAction('delete', [<?php echo $request->id; ?>], 'Supprimer cette demande ?')"
                                        title="Supprimer">
                                    <span class="dashicons dashicons-trash"></span>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal de confirmation -->
<div id="confirm-action-modal" class="qr-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999999; display: none; justify-content: center; align-items: center;">
    <div style="background: var(--qr-bg-white); border-radius: var(--qr-radius-lg); width: 100%; max-width: 450px; box-shadow: var(--qr-shadow-lg); overflow: hidden;">
        <div style="background: var(--qr-primary); color: #ffffff; padding: 1.25rem 1.5rem; display: flex; justify-content: space-between; align-items: center;">
            <h3 id="confirm-title" style="margin: 0; font-size: 1.125rem; font-weight: 500; color: #ffffff;">Confirmer l'action</h3>
            <button onclick="closeModal('confirm-action-modal')" style="background: rgba(255,255,255,0.2); border: none; color: #ffffff; font-size: 22px; font-weight: bold; width: 32px; height: 32px; border-radius: 50%; cursor: pointer;">&times;</button>
        </div>
        <div style="padding: 1.5rem;">
            <p id="confirm-message" style="margin: 0; color: var(--qr-text); font-size: 0.9375rem; line-height: 1.5;">Êtes-vous sûr de vouloir effectuer cette action ?</p>
        </div>
        <div style="background: var(--qr-bg-light); padding: 1rem 1.5rem; display: flex; gap: 0.75rem; justify-content: flex-end; border-top: 1px solid var(--qr-border);">
            <button type="button" onclick="closeModal('confirm-action-modal')" class="qr-kermesse-button secondary">Annuler</button>
            <button type="button" id="confirm-action-btn" class="qr-kermesse-button primary">Confirmer</button>
        </div>
    </div>
</div>

<!-- Modal de détails -->
<div id="request-details-modal" class="qr-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999999; display: none; justify-content: center; align-items: center;">
    <div style="background: var(--qr-bg-white); border-radius: var(--qr-radius-lg); width: 100%; max-width: 600px; box-shadow: var(--qr-shadow-lg); overflow: hidden;">
        <div style="background: var(--qr-primary); color: #ffffff; padding: 1.25rem 1.5rem; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 1.125rem; font-weight: 500; color: #ffffff;">Détails de la demande</h3>
            <button onclick="closeModal('request-details-modal')" style="background: rgba(255,255,255,0.2); border: none; color: #ffffff; font-size: 22px; font-weight: bold; width: 32px; height: 32px; border-radius: 50%; cursor: pointer;">&times;</button>
        </div>
        <div id="request-details-content" style="padding: 1.5rem; max-height: 400px; overflow-y: auto;">
            <p style="color: var(--qr-text);">Chargement...</p>
        </div>
        <div style="background: var(--qr-bg-light); padding: 1rem 1.5rem; display: flex; gap: 0.75rem; justify-content: flex-end; border-top: 1px solid var(--qr-border);">
            <button type="button" onclick="closeModal('request-details-modal')" class="qr-kermesse-button secondary">Fermer</button>
        </div>
    </div>
</div>

<script>
jQuery(document).ready(function($) {
    const ajaxUrl = ajaxurl || '<?php echo esc_url(admin_url('admin-ajax.php')); ?>';
    const nonce = '<?php echo wp_create_nonce('qr_kermesse_admin'); ?>';
    
    // Filtres
    $('#status-filter, #event-filter').on('change', applyFilters);
    $('#search-filter').on('input', applyFilters);
    $('#clear-filters').on('click', clearFilters);
    
    // Sélection multiple
    $('#select-all-requests').on('change', function() {
        $('.request-checkbox:not(:disabled)').prop('checked', $(this).is(':checked'));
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
        let actionText = '';
        if (action === 'approve') actionText = 'approuver';
        else if (action === 'reject') actionText = 'rejeter';
        else if (action === 'delete') actionText = 'supprimer';
        confirmAction(action, selectedIds, `${actionText.charAt(0).toUpperCase() + actionText.slice(1)} ${selectedIds.length} demande(s) ?`);
    });
    
    // Appliquer les filtres
    function applyFilters() {
        const statusFilter = $('#status-filter').val();
        const eventFilter = $('#event-filter').val();
        const searchFilter = $('#search-filter').val().toLowerCase();
        
        $('.request-row').each(function() {
            const $row = $(this);
            let show = true;
            
            if (statusFilter && $row.data('status') !== statusFilter) show = false;
            if (eventFilter && $row.data('event-id') != eventFilter) show = false;
            if (searchFilter && $row.data('participant').indexOf(searchFilter) === -1) show = false;
            
            $row.toggle(show);
        });
    }
    
    // Effacer filtres
    function clearFilters() {
        $('#status-filter, #event-filter').val('');
        $('#search-filter').val('');
        $('.request-row').show();
    }
    
    // Confirmer action
    function confirmAction(action, requestIds, message) {
        $('#confirm-title').text(action === 'approve' ? 'Approuver les demandes' : (action === 'reject' ? 'Rejeter les demandes' : 'Supprimer les demandes'));
        $('#confirm-message').text(message);
        
        $('#confirm-action-btn').off('click').on('click', function() {
            closeModal('confirm-action-modal');
            processRequests(action, requestIds);
        });
        
        $('#confirm-action-modal').css('display', 'flex');
    }
    
    // Traiter les demandes
    function processRequests(action, requestIds) {
        $('.request-checkbox, #apply-bulk').prop('disabled', true);
        let processed = 0;
        const total = requestIds.length;
        
        requestIds.forEach(function(requestId) {
            let data = {
                action: 'qr_kermesse_approve_request',
                request_id: requestId,
                nonce: nonce
            };
            
            if (action === 'approve' || action === 'reject') {
                data.request_action = action;
            } else if (action === 'delete') {
                data.request_action = 'delete';
            }
            
            $.post(ajaxUrl, data)
            .done(function(response) {
                processed++;
                if (response.success) {
                    if (action === 'delete') {
                        $(`.request-checkbox[value="${requestId}"]`).closest('tr').fadeOut(300, function() { $(this).remove(); });
                    } else {
                        updateRequestRow(requestId, action);
                    }
                }
                if (processed === total) {
                    $('.request-checkbox, #apply-bulk').prop('disabled', false);
                    updateStats();
                    let actionText = action === 'approve' ? 'approuvées' : (action === 'reject' ? 'rejetées' : 'supprimées');
                    alert(`${total} demande(s) ${actionText} avec succès.`);
                }
            })
            .fail(function() {
                processed++;
                if (processed === total) {
                    $('.request-checkbox, #apply-bulk').prop('disabled', false);
                    alert('Erreur lors du traitement.');
                }
            });
        });
    }
    
    // Mettre à jour ligne
    function updateRequestRow(requestId, action) {
        const $row = $(`.request-checkbox[value="${requestId}"]`).closest('tr');
        const statusText = action === 'approve' ? 'Approuvée' : 'Rejetée';
        const statusClass = action === 'approve' ? 'approved' : 'rejected';
        
        $row.find('.status-badge').removeClass('status-pending status-approved status-rejected')
            .addClass('status-' + statusClass).text(statusText);
        $row.find('.approve-request, .reject-request').remove();
        $row.find('.request-checkbox').prop('disabled', true);
        $row.attr('data-status', statusClass);
    }
    
    // Charger détails
    function loadRequestDetails(requestId) {
        $('#request-details-content').html('<p style="text-align: center; color: var(--qr-text);">Chargement...</p>');
        $('#request-details-modal').css('display', 'flex');
        
        $.post(ajaxUrl, {
            action: 'qr_kermesse_get_request_details',
            request_id: requestId,
            nonce: nonce
        })
        .done(function(response) {
            if (response.success) {
                $('#request-details-content').html(response.data.html);
            } else {
                $('#request-details-content').html('<p style="color: var(--qr-error);">Erreur lors du chargement.</p>');
            }
        });
    }
    
    // Mettre à jour stats
    function updateStats() {
        const stats = {
            pending: $('.request-row[data-status="pending"]').length,
            approved: $('.request-row[data-status="approved"]').length,
            rejected: $('.request-row[data-status="rejected"]').length
        };
        $('.stat-pending, .qr-kermesse-stat-number:eq(0)').text(stats.pending);
        $('.stat-approved, .qr-kermesse-stat-number:eq(1)').text(stats.approved);
        $('.stat-rejected, .qr-kermesse-stat-number:eq(2)').text(stats.rejected);
    }
    
    // Fermer modals
    window.closeModal = function(modalId) {
        $('#' + modalId).css('display', 'none');
    };
    
    // Fermer en cliquant dehors
    $(document).on('click', '.qr-modal', function(e) {
        if (e.target === this) {
            $(this).css('display', 'none');
        }
    });
});
</script>

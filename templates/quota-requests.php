<?php
/**
 * Template pour les demandes de quota d'invités
 * 
 * ⚠️ ATTENTION - CODE VALIDÉ ET FONCTIONNEL ⚠️
 * Ce fichier a été validé le 23/06/2025 et fonctionne correctement.
 * NE PAS MODIFIER sans accord préalable avec l'utilisateur.
 * 
 * Fonctionnalités implémentées :
 * - Interface complète de gestion des demandes de quota
 * - AJAX fonctionnel pour approbation/rejet
 * - Intégration avec le système de templates d'emails
 * - Filtres et actions en masse
 * - Modales de confirmation
 * 
 * @version 1.0 - Stable
 * @last_validated 2025-06-23
 * @ajax_handler ajax_approve_request - VALIDÉ ET FONCTIONNEL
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
    // Debug : vérifier d'abord s'il y a des demandes dans la table
    $count_requests = $this->database->get_var("SELECT COUNT(*) FROM {$this->database->get_table_name('participant_requests')}");
    error_log('QR Kermesse: Nombre total de demandes dans la table: ' . $count_requests);
    
    // Récupérer toutes les demandes avec les informations des participants et événements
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
        WHERE e.status = 'active'
        ORDER BY pr.created_at DESC
    ";
    
    error_log('QR Kermesse: Requête SQL des demandes: ' . $sql);
    
    $requests = $this->database->get_results($sql);
    
    error_log('QR Kermesse: Nombre de demandes récupérées: ' . count($requests));
    
    // Calculer les statistiques
    foreach ($requests as $request) {
        $stats[$request->status]++;
        $stats['total']++;
    }
}

if ((($_GET['page'] ?? '') === 'qr-kermesse-validations' || ($_GET['embed'] ?? '') === 'validations')) {
    qr_kermesse_admin_header('Demandes de quota d\'invités', 'dashicons-groups', [
        ['url' => admin_url('admin.php?page=qr-kermesse-events'), 'text' => '← Retour aux événements'],
        ['url' => admin_url('admin.php?page=qr-kermesse-emails'), 'text' => '📧 Configurer les templates d\'emails']
    ]);
}
?>

<!-- Information sur les templates d'emails -->
<div class="notice notice-info">
    <p><strong>💡 Information :</strong> Les emails d'approbation/rejet utilisent les templates configurés dans 
    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-emails'); ?>">la gestion des templates d'emails</a>. 
    Si aucun template personnalisé n'est défini, un message par défaut sera envoyé.</p>
</div>

<?php if ((($_GET['page'] ?? '') === 'qr-kermesse-validations' || ($_GET['embed'] ?? '') === 'validations')) : ?>
<!-- ⚠️ AVERTISSEMENT DÉVELOPPEUR ⚠️ -->
<div class="notice notice-warning" style="border-left: 4px solid #ffb900;">
    <p><strong>🔒 Code validé et intégré</strong> - Les fonctions AJAX et templates d'emails sont fonctionnels. 
    <strong>Ne pas modifier</strong> sans validation préalable.</p>
</div>
<?php endif; ?>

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
                <option value="delete">Supprimer</option> <!-- Ajout suppression -->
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
                            <button class="qr-btn-icon qr-btn-danger delete-request" 
                                    data-request-id="<?php echo $request->id; ?>"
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
/*
 * ⚠️ CODE JAVASCRIPT VALIDÉ - NE PAS MODIFIER ⚠️
 * Fonctions AJAX pour approbation/rejet des demandes de quota
 * Validé le 23/06/2025 - Fonctionne avec ajax_approve_request
 * Intégré avec le système de templates d'emails existant
 */
jQuery(document).ready(function($) {
    
    // Configuration AJAX
    const ajaxUrl = ajaxurl || '<?php echo esc_url(admin_url('admin-ajax.php')); ?>';
    const nonce = '<?php echo wp_create_nonce('qr_kermesse_admin'); ?>';
    
    console.log('QR Kermesse: Configuration AJAX:', { ajaxUrl, nonce });

    // Notification intégrée à la page (remplace alert(), bloqué par Chrome après plusieurs confirmations)
    function showNotice(message, isError) {
        const $n = jQuery('#qr-notifications');
        if ($n.length === 0) {
            const $target = jQuery('.wrap').first().length ? jQuery('.wrap').first() : jQuery(document.body);
            $target.prepend('<div id="qr-notifications" style="margin-bottom:15px;padding:0 20px;"></div>');
        }
        const cls = isError ? 'notice notice-error' : 'notice notice-success';
        $n.html('<div class="' + cls + ' is-dismissible"><p>' + message + '</p></div>');
        console.log('QR Kermesse: ' + (isError ? 'ERREUR' : 'OK') + ': ' + message);
    }
    
    // Gestion des filtres
    $('#status-filter, #event-filter').on('change', applyFilters);
    $('#search-filter').on('input', applyFilters);
    $('#clear-filters').on('click', clearFilters);
    
    // Sélection multiple
    $('#select-all-requests').on('change', function() {
        $('.request-checkbox:not(:disabled)').prop('checked', $(this).is(':checked'));
    });
    
    // Actions individuelles
    $('.approve-request').on('click', function(e) {
        e.preventDefault();
        const requestId = $(this).data('request-id');
        console.log('QR Kermesse: Clic approuver, ID:', requestId);
        confirmAction('approve', [requestId], 'Approuver cette demande ?');
    });
    $('.reject-request').on('click', function(e) {
        e.preventDefault();
        const requestId = $(this).data('request-id');
        console.log('QR Kermesse: Clic rejeter, ID:', requestId);
        confirmAction('reject', [requestId], 'Rejeter cette demande ?');
    });
    // Suppression individuelle
    $('.delete-request').on('click', function(e) {
        e.preventDefault();
        const requestId = $(this).data('request-id');
        console.log('QR Kermesse: Clic supprimer, ID:', requestId);
        confirmAction('delete', [requestId], 'Supprimer cette demande ? Cette action est irréversible.');
    });
    
    // Actions en masse
    $('#apply-bulk').on('click', function() {
        const action = $('#bulk-action').val();
        const selectedIds = [];
        $('.request-checkbox:checked').each(function() {
            selectedIds.push($(this).val());
        });
        if (!action || selectedIds.length === 0) {
            showNotice('Veuillez sélectionner une action et au moins une demande.', true);
            return;
        }
        let actionText = '';
        if (action === 'approve') actionText = 'approuver';
        else if (action === 'reject') actionText = 'rejeter';
        else if (action === 'delete') actionText = 'supprimer';
        confirmAction(action, selectedIds, `${actionText.charAt(0).toUpperCase() + actionText.slice(1)} ${selectedIds.length} demande(s) ?`);
    });
    
    // Voir les détails
    $('.view-details').on('click', function() {
        const requestId = $(this).data('request-id');
        loadRequestDetails(requestId);
    });
    
    // Fonctions modales si elles n'existent pas déjà
    if (typeof window.openModal !== 'function') {
        window.openModal = function(modalId) {
            console.log('QR Kermesse: openModal appelée pour:', modalId);
            $('#' + modalId).show();
        };
    }
    
    if (typeof window.closeModal !== 'function') {
        window.closeModal = function(modalId) {
            console.log('QR Kermesse: closeModal appelée pour:', modalId);
            const $modal = $('#' + modalId);
            $modal.hide();
            $modal.css('display', 'none');
            $modal.fadeOut();
        };
    }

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
        console.log('QR Kermesse: confirmAction appelée', { action, requestIds, message });
        
        $('#confirm-title').text(action === 'approve' ? 'Approuver les demandes' : 'Rejeter les demandes');
        $('#confirm-message').text(message);
        
        $('#confirm-action-btn').off('click').on('click', function() {
            console.log('QR Kermesse: Confirmation validée, appel processRequests...');
            closeModal('confirm-action-modal');
            processRequests(action, requestIds);
        });
        
        console.log('QR Kermesse: Affichage modal de confirmation...');
        // Essayer plusieurs méthodes pour afficher le modal
        const $modal = $('#confirm-action-modal');
        console.log('QR Kermesse: Modal trouvé:', $modal.length > 0);
        
        // Forcer l'affichage et l'opacité
        $modal.css({
            'display': 'flex',
            'opacity': '1',
            'visibility': 'visible',
            'z-index': '99999'
        });
        $modal.show();
        
        // S'assurer que le modal est visible
        setTimeout(() => {
            console.log('QR Kermesse: État du modal après 100ms:', {
                display: $modal.css('display'),
                visible: $modal.is(':visible'),
                opacity: $modal.css('opacity'),
                zIndex: $modal.css('z-index')
            });
        }, 100);
    }
    
    // Fonction pour traiter les demandes
    // ⚠️ FONCTION CRITIQUE - VALIDÉE ET FONCTIONNELLE ⚠️
    // Utilise ajax_approve_request avec les bons paramètres
    function processRequests(action, requestIds) {
        console.log('QR Kermesse: processRequests appelée', { action, requestIds });
        const ajaxUrl = (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.ajaxurl : window.location.protocol + '//' + window.location.host + '/wp-admin/admin-ajax.php';
        const nonce = (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.nonce : '';
        $('.approve-request, .reject-request, .delete-request, #apply-bulk').prop('disabled', true);
        let processed = 0;
        const total = requestIds.length;
        requestIds.forEach(function(requestId) {
            console.log('QR Kermesse: Envoi requête AJAX pour ID:', requestId);
            let ajaxAction = 'qr_kermesse_approve_request';
            let data = {
                action: ajaxAction,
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
                console.log('QR Kermesse: Réponse AJAX pour ID ' + requestId + ':', response);
                processed++;
                if (response.success) {
                    window.__lastEmailOutcome = {
                        sent: !!(response.data && response.data.email_sent),
                        error: (response.data && response.data.email_error) || ''
                    };
                    if (action === 'delete') {
                        removeRequestRow(requestId);
                    } else {
                        updateRequestRow(requestId, action);
                    }
                } else {
                    console.error('QR Kermesse: Erreur lors du traitement:', response.data);
                    showNotice('Erreur pour la demande #' + requestId + ' : ' + (typeof response.data === 'object' && response.data !== null ? (response.data.message || JSON.stringify(response.data)) : response.data), true);
                }
                if (processed === total) {
                    $('.approve-request, .reject-request, .delete-request, #apply-bulk').prop('disabled', false);
                    updateStats();
                    let actionText = '';
                    if (action === 'approve') actionText = 'approuvées';
                    else if (action === 'reject') actionText = 'rejetées';
                    else if (action === 'delete') actionText = 'supprimées';
                    let message = `${total} demande(s) ${actionText} avec succès.`;
                    if (action !== 'delete' && window.__lastEmailOutcome) {
                        if (window.__lastEmailOutcome.sent) {
                            message += ' Email de confirmation envoyé ✓';
                        } else {
                            message += ' ⚠️ Email de confirmation NON envoyé : ' + (window.__lastEmailOutcome.error || 'limite d\'envoi atteinte (1 email/minute) — réessayez dans 1 minute ou utilisez « Renvoyer » depuis la fiche participant');
                        }
                    }
                    showNotice(message, false);
                    // Recharger la page : statuts, boutons et quota affichés à jour
                    setTimeout(function(){ location.reload(); }, 1800);
                }
            })
            .fail(function(xhr, status, error) {
                console.error('QR Kermesse: Erreur AJAX pour ID ' + requestId + ':', { xhr, status, error });
                processed++;
                if (processed === total) {
                    $('.approve-request, .reject-request, .delete-request, #apply-bulk').prop('disabled', false);
                    showNotice('Erreur lors du traitement de certaines demandes — détail dans la console (F12).', true);
                }
            });
        });
    }
    // Fonction pour retirer une ligne supprimée
    function removeRequestRow(requestId) {
        const $row = $(`.request-checkbox[value="${requestId}"]`).closest('tr');
        $row.fadeOut(300, function() { $(this).remove(); updateStats(); });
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

<style>
/* ⚠️ CSS VALIDÉ - NE PAS MODIFIER ⚠️ */
/* CSS pour les modals si pas déjà défini */
.qr-modal {
    position: fixed !important;
    top: 0 !important;
    left: 0 !important;
    width: 100% !important;
    height: 100% !important;
    background: rgba(0, 0, 0, 0.5) !important;
    z-index: 99999 !important;
    display: none !important;
    align-items: center !important;
    justify-content: center !important;
    opacity: 1 !important;
    visibility: visible !important;
}

.qr-modal[style*="display: flex"] {
    display: flex !important;
    opacity: 1 !important;
    visibility: visible !important;
}

.qr-modal-content {
    background: white;
    border-radius: 8px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
    max-width: 500px;
    width: 90%;
    max-height: 90%;
    overflow: auto;
}

.qr-modal-header {
    padding: 20px 20px 10px;
    border-bottom: 1px solid #eee;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.qr-modal-header h3 {
    margin: 0;
    color: #333;
}

.qr-modal-close {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: #666;
    padding: 0;
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.qr-modal-body {
    padding: 20px;
}

.qr-modal-footer {
    padding: 10px 20px 20px;
    text-align: right;
}

.qr-modal-footer .qr-btn {
    margin-left: 10px;
}
</style>

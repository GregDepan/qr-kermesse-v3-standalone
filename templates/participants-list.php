<?php
/**
 * Template pour la liste des participants
 */

if (!defined('ABSPATH')) {
    exit;
}

// Charger les helpers
require_once QR_KERMESSE_PATH . 'templates/admin-helpers.php';

// Les données sont préparées par la classe Admin
// Variables disponibles : $event, $participants, $stats

if (!isset($event)) {
    echo '<div class="wrap"><h1>Erreur</h1><p>Événement non trouvé.</p></div>';
    return;
}

$required_fields = ['email'];
if (class_exists('QR_Kermesse_Participants')) {
    $required_fields = QR_Kermesse_Participants::get_instance()->get_required_fields($event->id);
}
?>

<!-- Titre principal de la page (style gestion des événements) -->
<h1 style="font-size: 2em; font-weight: 700; color: #2c3e50; margin-bottom: 18px; letter-spacing: -1px; display: flex; align-items: center; gap: 10px;">
    <span class="dashicons dashicons-groups" style="color: #2271b1; font-size: 1.2em;"></span>
    Participants – <?php echo esc_html($event->name); ?>
</h1>

<!-- Header compact et professionnel (sans titre principal) -->
<div style="background: linear-gradient(135deg, #2271b1 0%, #135e96 100%); color: white; padding: 20px; border-radius: 12px; margin-bottom: 20px; box-shadow: 0 4px 15px rgba(0,0,0,0.1);">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
        <!-- Statistiques -->
        <div style="flex: 1; min-width: 300px;">
            <div style="display: flex; gap: 25px; flex-wrap: wrap;">
                <div style="text-align: center;">
                    <div style="font-size: 2em; font-weight: bold; margin-bottom: 2px;">
                        <?php
                        // Total des invités attendus (somme des guest_quota)
                        $total_guests_expected = 0;
                        if (isset(
                            $participants) && is_array($participants)) {
                            foreach ($participants as $p) {
                                $total_guests_expected += isset($p->guest_quota) ? (int)$p->guest_quota : 0;
                            }
                        }
                        echo $total_guests_expected;
                        ?>
                    </div>
                    <div style="font-size: 0.9em; opacity: 0.9;">Invités attendus</div>
                </div>
                <div style="text-align: center;">
                    <div style="font-size: 2em; font-weight: bold; margin-bottom: 2px; color: #4CAF50;">
                        <?php
                        // Total invités scannés
                        $total_guests_scanned = 0;
                        if (isset($participants) && is_array($participants)) {
                            foreach ($participants as $p) {
                                $total_guests_scanned += isset($p->total_guests_scanned) ? (int)$p->total_guests_scanned : 0;
                            }
                        }
                        echo $total_guests_scanned;
                        ?>
                    </div>
                    <div style="font-size: 0.9em; opacity: 0.9;">Invités présents</div>
                </div>
                <div style="text-align: center;">
                    <div style="font-size: 2em; font-weight: bold; margin-bottom: 2px; color: #FF9800;">
                        <?php
                        // Total invités non scannés
                        $total_guests_not_scanned = 0;
                        if (isset($participants) && is_array($participants)) {
                            foreach ($participants as $p) {
                                $quota = isset($p->guest_quota) ? (int)$p->guest_quota : 0;
                                $scanned = isset($p->total_guests_scanned) ? (int)$p->total_guests_scanned : 0;
                                $total_guests_not_scanned += max(0, $quota - $scanned);
                            }
                        }
                        echo $total_guests_not_scanned;
                        ?>
                    </div>
                    <div style="font-size: 0.9em; opacity: 0.9;">Invités absents</div>
                </div>
                <?php if (isset($stats['total_scans'])): ?>
                <div style="text-align: center;">
                    <div style="font-size: 2em; font-weight: bold; margin-bottom: 2px; color: #2196F3;">
                        <?php echo $stats['total_scans']; ?>
                    </div>
                    <div style="font-size: 0.9em; opacity: 0.9;">Scans</div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <!-- Actions rapides -->
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button onclick="showAddParticipantModal()" 
                    style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 10px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: all 0.2s ease; display: flex; align-items: center; gap: 8px;" 
                    onmouseover="this.style.background='rgba(255,255,255,0.3)'" 
                    onmouseout="this.style.background='rgba(255,255,255,0.2)'">
                <span class="dashicons dashicons-plus"></span>
                Ajouter
            </button>
            <button onclick="showImportModal()" 
                    style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 10px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: all 0.2s ease; display: flex; align-items: center; gap: 8px;" 
                    onmouseover="this.style.background='rgba(255,255,255,0.3)'" 
                    onmouseout="this.style.background='rgba(255,255,255,0.2)'">
                <span class="dashicons dashicons-upload"></span>
                Import CSV
            </button>
            <button onclick="sendSelectedEmails()" 
                    style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 10px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: all 0.2s ease; display: flex; align-items: center; gap: 8px;" 
                    onmouseover="this.style.background='rgba(255,255,255,0.3)'" 
                    onmouseout="this.style.background='rgba(255,255,255,0.2)'">
                <span class="dashicons dashicons-email"></span>
                Emails
            </button>
        </div>
    </div>
</div>

<!-- Actions en masse -->
<div id="bulk-actions-bar" style="display: none; margin-bottom: 12px; background: #f8f9fa; border-radius: 8px; padding: 10px 18px; box-shadow: 0 1px 4px rgba(102,126,234,0.07); align-items: center; gap: 12px;">
    <span style="font-weight: 600; color: #135e96; margin-right: 10px;">Actions en masse :</span>
    <button id="bulk-delete-btn" style="background: #e74c3c; color: white; border: none; border-radius: 6px; padding: 7px 16px; font-weight: 600; cursor: pointer;">🗑️ Supprimer</button>
    <button id="bulk-welcome-btn" style="background: #2271b1; color: white; border: none; border-radius: 6px; padding: 7px 16px; font-weight: 600; cursor: pointer;">✉️ Mail d'accueil</button>
    <button id="bulk-reminder-btn" style="background: #ff9800; color: white; border: none; border-radius: 6px; padding: 7px 16px; font-weight: 600; cursor: pointer;">⏰ Mail de rappel</button>
    <button id="bulk-export-pdf-btn" style="background: #28a745; color: white; border: none; border-radius: 6px; padding: 7px 16px; font-weight: 600; cursor: pointer;">📄 Export PDF</button>
    <span id="bulk-actions-count" style="margin-left: 18px; color: #888; font-size: 13px;"></span>
</div>

<!-- Tableau des participants -->
<div style="background: white; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); overflow: hidden;">
    
    <!-- Message d'info responsive compact -->
    <div style="background: #f8f9fa; padding: 12px 20px; border-bottom: 1px solid #e9ecef; font-size: 13px; color: #6c757d; display: none;" id="mobile-info">
        💡 Faites défiler horizontalement pour voir toutes les colonnes
    </div>

    <script>
    // Afficher le message sur petits écrans
    if (window.innerWidth < 768) {
        document.getElementById('mobile-info').style.display = 'block';
    }
    </script>
    <div class="qr-kermesse-card-header">
        <h3>👥 Liste des participants</h3>
        <div class="qr-search-box">
            <input type="text" id="participant-search" placeholder="Rechercher un participant..." />
        </div>
    </div>
    
    <!-- Légende des statuts d'email compacte -->
    <div style="margin: 18px 0 10px 0; padding: 12px 16px; background: white; border-radius: 8px; border-left: 4px solid #2271b1; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
        <div style="display: flex; align-items: center; gap: 20px; flex-wrap: wrap; font-size: 13px;">
            <span style="font-weight: 600; color: #2c3e50;">📧 Statuts emails :</span>
            <span style="display: flex; align-items: center; gap: 5px; color: #6c757d;">
                <span class="dashicons dashicons-email-alt" style="font-size: 16px;"></span>
                Non envoyé
            </span>
            <span style="display: flex; align-items: center; gap: 5px; color: #28a745;">
                <span class="dashicons dashicons-email-alt" style="font-size: 16px;"></span>
                Envoyé
            </span>
            <span style="display: flex; align-items: center; gap: 5px; color: #dc3545;">
                <span class="dashicons dashicons-email-alt" style="font-size: 16px;"></span>
                Erreur
            </span>
        </div>
    </div>
    
    <?php if (empty($participants)): ?>
        <div class="qr-empty-state">
            <span class="dashicons dashicons-groups"></span>
            <h3>Aucun participant inscrit</h3>
            <p>Commencez par ajouter des participants à votre événement pour pouvoir les gérer et suivre leur présence.</p>
            <button class="qr-btn qr-btn-primary" onclick="showAddParticipantModal()">
                <span class="dashicons dashicons-plus"></span>
                Ajouter le premier participant
            </button>
        </div>
    <?php else: ?>
        <!-- Debug info (à retirer en production) -->
        <div class="qr-table-container">
            <!-- Version desktop (tableau) -->
            <table class="qr-table desktop-only participants-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="select-all"></th>
                        <th>Participant</th>
                        <th>Source</th>
                        <th>Contact</th>
                        <th>Statut</th>
                        <th>Quota</th>
                        <th>🎯 Scans</th>
                        <th>QR Code</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Historique des modifications de quota (demandes participant_requests de l'événement)
                    $qrk_quota_hist = [];
                    if (!empty($event) && class_exists('QR_Kermesse_Database')) {
                        $qrk_dbq = QR_Kermesse_Database::get_instance();
                        $qrk_qrows = $qrk_dbq->get_results(
                            "SELECT pr.* FROM {$qrk_dbq->get_table_name('participant_requests')} pr
                             INNER JOIN {$qrk_dbq->get_table_name('participants')} pp ON pp.id = pr.participant_id
                             WHERE pp.event_id = %d ORDER BY pr.created_at DESC",
                            [$event->id]
                        );
                        foreach ((array) $qrk_qrows as $qrk_q) {
                            $qrk_quota_hist[$qrk_q->participant_id][] = $qrk_q;
                        }
                    }
                    ?>
                    <?php foreach ($participants as $participant): ?>
                    <tr data-participant-id="<?php echo $participant->id; ?>" class="participant-row"
                        data-quota-count="<?php echo isset($qrk_quota_hist[$participant->id]) ? count($qrk_quota_hist[$participant->id]) : 0; ?>"
                        data-quota-history="<?php echo esc_attr(json_encode(array_map(function($q){ return [
                            'date' => date('d/m/Y H:i', strtotime($q->created_at)),
                            'from' => (int) $q->old_quota,
                            'to'   => (int) $q->new_quota,
                            'reason' => (string) $q->reason,
                            'status' => (string) $q->status,
                        ]; }, $qrk_quota_hist[$participant->id] ?? []), JSON_UNESCAPED_UNICODE)); ?>">
                        <td><input type="checkbox" class="participant-checkbox" value="<?php echo $participant->id; ?>"></td>
                        <td>
                            <div class="participant-info">
                                <strong><?php echo esc_html($participant->name); ?></strong>
                                <?php if ($participant->first_name): ?>
                                    <div class="participant-firstname"><?php echo esc_html($participant->first_name); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($participant->school) || !empty($participant->class_name)): ?>
                                    <div class="participant-school"><?php echo esc_html(trim($participant->school . ' - ' . $participant->class_name, ' -')); ?></div>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php
                            $source_labels = [
                                'self' => 'Self',
                                'self_family' => 'Famille (self)'
                            ];
                            $src = isset($participant->source) ? $participant->source : 'admin';
                            echo esc_html($source_labels[$src] ?? $src);
                            ?>
                        </td>
                        <td>
                            <div class="contact-info">
                                <div class="email text-truncate-mobile"><?php echo esc_html($participant->email); ?></div>
                                <?php if ($participant->phone): ?>
                                    <div class="phone"><?php echo esc_html($participant->phone); ?></div>
                                <?php endif; ?>
                                <?php if ($participant->city): ?>
                                    <div class="city"><?php echo esc_html($participant->city); ?></div>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <span class="status-badge status-<?php echo esc_attr($participant->status); ?>">
                                <?php 
                                switch($participant->status) {
                                    case 'registered': echo 'Inscrit'; break;
                                    case 'checked_in': echo 'Présent'; break;
                                    case 'cancelled': echo 'Annulé'; break;
                                    default: echo ucfirst($participant->status);
                                }
                                ?>
                            </span>
                        </td>
                        <td>
                            <div class="quota-display" style="display:flex;align-items:center;gap:6px;">
                                <div>
                                    <span class="quota-total"><?php echo $participant->guest_quota; ?></span>
                                    <?php if (isset($participant->remaining_quota) && $participant->remaining_quota != $participant->guest_quota): ?>
                                        <small class="quota-remaining">(reste: <?php echo max(0, $participant->remaining_quota); ?>)</small>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($qrk_quota_hist[$participant->id])): ?>
                                    <span class="qrk-badge qrk-badge-info" style="cursor:pointer;" onclick="openQuotaHistory(<?php echo $participant->id; ?>);" title="Voir l'historique des modifications de quota">📋 <?php echo count($qrk_quota_hist[$participant->id]); ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <span class="scan-count <?php echo isset($participant->total_scans) && $participant->total_scans > 0 ? 'has-scans' : 'no-scans'; ?>">
                                <?php echo isset($participant->total_scans) ? $participant->total_scans : 0; ?>
                                <?php 
                                $show_eye = (isset($participant->total_scans) && $participant->total_scans > 0) || (defined('WP_DEBUG') && WP_DEBUG);
                                if ($show_eye): ?>
                                    <button class="scan-details-btn" title="Voir détails des scans">👁️</button>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td>
                            <code class="qr-code-display"><?php echo esc_html($participant->qr_code); ?></code>
                        </td>
                        <td class="actions">
                            <button class="qr-btn-icon" onclick="editParticipant(<?php echo $participant->id; ?>)" title="Modifier">
                                <span class="dashicons dashicons-edit"></span>
                            </button>
                            <button class="qr-btn-icon" onclick="sendEmail(<?php echo $participant->id; ?>)" title="<?php echo (!empty($participant->email_sent)) ? 'Renvoyer le mail d\'accueil' : 'Envoyer le mail d\'accueil'; ?>">
                                <?php
                                $email_status_class = 'email-none';
                                $email_title = 'Aucun email envoyé';
                                
                                if (isset($participant->email_sent) && $participant->email_sent) {
                                    if (isset($participant->email_bounce_count) && $participant->email_bounce_count > 0) {
                                        $email_status_class = 'email-error'; // Rouge si bounce
                                        $email_title = 'Email en erreur (bounces: ' . $participant->email_bounce_count . ')';
                                    } else {
                                        $email_status_class = 'email-success'; // Vert si envoyé sans erreur
                                        $email_title = 'Email envoyé avec succès le ' . (isset($participant->email_sent_at) ? date('d/m/Y à H:i', strtotime($participant->email_sent_at)) : 'date inconnue');
                                    }
                                }
                                
                                // Style inline de secours selon le statut
                                $inline_style = '';
                                switch ($email_status_class) {
                                    case 'email-success':
                                        $inline_style = 'color: #00a32a !important;';
                                        break;
                                    case 'email-error':
                                        $inline_style = 'color: #d63638 !important;';
                                        break;
                                    default:
                                        $inline_style = 'color: #787c82 !important;';
                                        break;
                                }
                                ?>
                                <span class="dashicons dashicons-email-alt <?php echo $email_status_class; ?>" style="<?php echo $inline_style; ?>" title="<?php echo $email_title; ?>"></span>
                            </button>
                            <button class="qr-btn-icon qr-btn-danger" onclick="deleteParticipant(<?php echo $participant->id; ?>)" title="Supprimer">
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

<!-- Modal d'ajout de participant compact et élégant -->
<div id="add-participant-modal" class="qr-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 999999; display: none; justify-content: center; align-items: center; padding: 15px; box-sizing: border-box;">
    <div style="background: white; border-radius: 12px; width: 100%; max-width: 520px; max-height: 85vh; display: flex; flex-direction: column; box-shadow: 0 15px 35px rgba(0,0,0,0.2); overflow: hidden;">
        
        <!-- Header compact -->
        <div style="background: linear-gradient(135deg, #2271b1 0%, #135e96 100%); color: white; padding: 18px 22px; display: flex; justify-content: space-between; align-items: center; min-height: 60px;">
            <h3 style="margin: 0; font-size: 1.2em; font-weight: 600; color: white; text-shadow: 0 1px 2px rgba(0,0,0,0.2);">✨ Ajouter un participant</h3>
            <button onclick="closeModal('add-participant-modal')" style="background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); color: white; font-size: 22px; font-weight: bold; width: 36px; height: 36px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.2s ease;">&times;</button>
        </div>
        
        <!-- Contenu scrollable compact -->
        <div style="flex: 1; overflow-y: auto; padding: 20px; background: white; min-height: 0;">
            
            <!-- Information sur les champs obligatoires compact -->
            <?php if (!empty($required_fields) && count($required_fields) > 1): ?>
                <div style="background: linear-gradient(135deg, #e8f4fd 0%, #f0f4ff 100%); border-left: 3px solid #2271b1; padding: 12px 15px; margin-bottom: 20px; border-radius: 8px; font-size: 13px;">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 5px;">
                        <span style="font-size: 14px;">ℹ️</span>
                        <strong style="color: #2c3e50; font-size: 14px;">Champs obligatoires</strong>
                    </div>
                    <div style="color: #5a6c7d; font-size: 12px;">
                        <?php 
                        $labels = [
                            'name' => 'Nom',
                            'first_name' => 'Prénom', 
                            'email' => 'Email',
                            'phone' => 'Téléphone',
                            'address' => 'Adresse',
                            'postal_code' => 'Code postal',
                            'city' => 'Ville'
                        ];
                        $required_labels = array_map(function($field) use ($labels) {
                            return $labels[$field] ?? $field;
                        }, $required_fields);
                        echo implode(' • ', $required_labels);
                        ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <form id="add-participant-form" style="margin: 0;">
                
                <div style="margin-bottom: 18px;">
                    <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                        Nom<?php if(in_array('name', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                    </label>
                    <input type="text" id="participant-name" name="name" <?php if(in_array('name', $required_fields)) echo 'required'; ?> placeholder="Nom de famille" 
                           style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
                </div>
                
                <div style="margin-bottom: 18px;">
                    <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                        Prénom<?php if(in_array('first_name', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                    </label>
                    <input type="text" id="participant-first-name" name="first_name" placeholder="Prénom" <?php if(in_array('first_name', $required_fields)) echo 'required'; ?>
                           style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
                </div>
                
                <div style="margin-bottom: 18px;">
                    <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                        Email <span style="color: #e74c3c; font-weight: bold;">*</span>
                    </label>
                    <input type="email" id="participant-email" name="email" required placeholder="exemple@email.com"
                           style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
                </div>
                
                <div style="margin-bottom: 18px;">
                    <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                        Téléphone<?php if(in_array('phone', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                    </label>
                    <input type="tel" id="participant-phone" name="phone" placeholder="0123456789" <?php if(in_array('phone', $required_fields)) echo 'required'; ?>
                           style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
                </div>
                
                <div style="margin-bottom: 18px;">
                    <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                        Adresse<?php if(in_array('address', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                    </label>
                    <textarea id="participant-address" name="address" rows="2" placeholder="Adresse complète" <?php if(in_array('address', $required_fields)) echo 'required'; ?>
                              style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; resize: vertical; box-sizing: border-box; font-family: inherit;"></textarea>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 18px;">
                    <div>
                        <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                            Code postal<?php if(in_array('postal_code', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                        </label>
                        <input type="text" id="participant-postal-code" name="postal_code" placeholder="75000" <?php if(in_array('postal_code', $required_fields)) echo 'required'; ?>
                               style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                            Ville<?php if(in_array('city', $required_fields)) echo ' <span style="color: #e74c3c; font-weight: bold;">*</span>'; ?>
                        </label>
                        <input type="text" id="participant-city" name="city" placeholder="Paris" <?php if(in_array('city', $required_fields)) echo 'required'; ?>
                               style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
                    </div>
                </div>
                
                <div style="margin-bottom: 5px;">
                    <label style="display: block; margin-bottom: 6px; font-weight: 600; color: #2c3e50; font-size: 13px;">
                        Quota d'invités
                    </label>
                    <input type="number" id="participant-quota" name="guest_quota" min="0" max="10" value="0" placeholder="Nombre d'invités autorisés"
                           style="width: 100%; padding: 10px 14px; border: 1.5px solid #e1e8ed; border-radius: 8px; font-size: 14px; transition: all 0.2s ease; background: white; color: #2c3e50; box-sizing: border-box;">
                </div>
                
                <input type="hidden" name="event_id" value="<?php echo $event->id; ?>">
                
            </form>
        </div>
        
        <!-- Footer compact -->
        <div style="background: linear-gradient(to top, #f8f9fa 0%, #ffffff 100%); padding: 16px 20px; display: flex; gap: 12px; justify-content: flex-end; border-top: 1px solid #e9ecef;">
            <button type="button" onclick="closeModal('add-participant-modal')" 
                    style="padding: 10px 20px; border-radius: 8px; border: none; font-weight: 600; font-size: 14px; cursor: pointer; transition: all 0.2s ease; background: linear-gradient(135deg, #95a5a6 0%, #7f8c8d 100%); color: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                ❌ Annuler
            </button>
            <button type="submit" form="add-participant-form"
                    style="padding: 10px 20px; border-radius: 8px; border: none; font-weight: 600; font-size: 14px; cursor: pointer; transition: all 0.2s ease; background: linear-gradient(135deg, #2271b1 0%, #135e96 100%); color: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                ✅ Ajouter
            </button>
        </div>
        
    </div>
</div>

<!-- Modal de modification de participant compact -->
<div id="edit-participant-modal" class="qr-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 999999; display: none; justify-content: center; align-items: center; padding: 15px; box-sizing: border-box;">
    <div style="background: white; border-radius: 12px; width: 100%; max-width: 520px; max-height: 85vh; display: flex; flex-direction: column; box-shadow: 0 15px 35px rgba(0,0,0,0.2); overflow: hidden;">
        
        <!-- Header compact -->
        <div style="background: linear-gradient(135deg, #2271b1 0%, #135e96 100%); color: white; padding: 18px 22px; display: flex; justify-content: space-between; align-items: center; min-height: 60px;">
            <h3 style="margin: 0; font-size: 1.2em; font-weight: 600; color: white; text-shadow: 0 1px 2px rgba(0,0,0,0.2);">✏️ Modifier le participant</h3>
            <button onclick="closeModal('edit-participant-modal')" style="background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); color: white; font-size: 22px; font-weight: bold; width: 36px; height: 36px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.2s ease;">&times;</button>
        </div>
        
        <!-- Contenu scrollable compact -->
        <div id="edit-participant-form-container" style="flex: 1; overflow-y: auto; padding: 20px; background: white; min-height: 0;">
            <!-- Contenu chargé via AJAX -->
            <div class="loading" style="text-align: center; padding: 30px; color: #2271b1;">Chargement...</div>
        </div>
        
        <!-- Footer compact -->
        <div style="background: linear-gradient(to top, #f8f9fa 0%, #ffffff 100%); padding: 16px 20px; display: flex; gap: 12px; justify-content: flex-end; border-top: 1px solid #e9ecef;">
            <button type="button" onclick="closeModal('edit-participant-modal')" 
                    style="padding: 10px 20px; border-radius: 8px; border: none; font-weight: 600; font-size: 14px; cursor: pointer; transition: all 0.2s ease; background: linear-gradient(135deg, #95a5a6 0%, #7f8c8d 100%); color: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                ❌ Annuler
            </button>
            <button type="button" id="save-participant-btn" 
                    style="padding: 10px 20px; border-radius: 8px; border: none; font-weight: 600; font-size: 14px; cursor: pointer; transition: all 0.2s ease; background: linear-gradient(135deg, #2271b1 0%, #135e96 100%); color: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                💾 Sauvegarder
            </button>
        </div>
        
    </div>
</div>

<!-- Modal d'import CSV modernisé -->
<div id="import-csv-modal" class="qr-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 999999; display: none; justify-content: center; align-items: center; padding: 15px; box-sizing: border-box;">
    <div style="background: white; border-radius: 12px; width: 100%; max-width: 520px; max-height: 85vh; display: flex; flex-direction: column; box-shadow: 0 15px 35px rgba(0,0,0,0.2); overflow: hidden;">
        <!-- Header compact -->
        <div style="background: linear-gradient(135deg, #2271b1 0%, #135e96 100%); color: white; padding: 18px 22px; display: flex; justify-content: space-between; align-items: center; min-height: 60px;">
            <h3 style="margin: 0; font-size: 1.2em; font-weight: 600; color: white; text-shadow: 0 1px 2px rgba(0,0,0,0.2);">⬆️ Importer des participants (CSV)</h3>
            <button onclick="closeModal('import-csv-modal')" style="background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); color: white; font-size: 22px; font-weight: bold; width: 36px; height: 36px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.2s ease;">&times;</button>
        </div>
        <!-- Contenu scrollable compact -->
        <form id="import-csv-form" enctype="multipart/form-data" style="flex: 1; overflow-y: auto; padding: 20px; background: white; min-height: 0; display: flex; flex-direction: column; gap: 18px;">
            <div class="qr-form-group">
                <label for="csv-file"><b>Fichier CSV *</b></label>
                <input type="file" id="csv-file" name="csv_file" accept=".csv" required style="margin-top: 6px;">
                <small style="color: #555;">Seule la colonne <b>Email</b> est obligatoire.<br>Colonnes optionnelles : Nom, Prénom, Téléphone, Quota invités</small>
            </div>
            <div class="qr-form-group" style="margin-bottom: 0;">
                <a href="#" onclick="downloadTemplate(); return false;" class="qr-link">📥 Télécharger un exemple de CSV</a>
            </div>
            <input type="hidden" name="event_id" value="<?php echo $event->id; ?>">
            <!-- Footer compact -->
            <div style="background: linear-gradient(to top, #f8f9fa 0%, #ffffff 100%); padding: 16px 20px; display: flex; gap: 12px; justify-content: flex-end; border-top: 1px solid #e9ecef; margin: -20px -20px 0 -20px; border-radius: 0 0 12px 12px;">
                <button type="button" onclick="closeModal('import-csv-modal')" 
                        style="padding: 10px 20px; border-radius: 8px; border: none; font-weight: 600; font-size: 14px; cursor: pointer; transition: all 0.2s ease; background: linear-gradient(135deg, #95a5a6 0%, #7f8c8d 100%); color: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                    ❌ Annuler
                </button>
                <button type="submit" class="qr-btn qr-btn-primary" 
                        style="padding: 10px 20px; border-radius: 8px; border: none; font-weight: 600; font-size: 14px; cursor: pointer; transition: all 0.2s ease; background: linear-gradient(135deg, #2271b1 0%, #135e96 100%); color: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                    🚀 Importer
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal pour les détails des scans compact -->
<div id="quota-history-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 999999; display: none; justify-content: center; align-items: center; padding: 15px; box-sizing: border-box;">
    <div style="background: white; border-radius: 10px; width: 100%; max-width: 640px; max-height: 85vh; display: flex; flex-direction: column; overflow: hidden;">
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 14px 18px; background: #1d2327; color: white;">
            <h3 style="margin: 0; font-size: 1.1em; font-weight: 600;">📋 Historique des modifications de quota</h3>
            <button onclick="document.getElementById('quota-history-modal').style.display='none'" style="background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); color: white; font-size: 22px; font-weight: bold; width: 34px; height: 34px; border-radius: 50%; cursor: pointer;">&times;</button>
        </div>
        <div id="quota-history-body" style="flex: 1; overflow-y: auto; padding: 18px; background: white;"></div>
    </div>
</div>

<div id="scan-details-modal" class="qr-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 999999; display: none; justify-content: center; align-items: center; padding: 15px; box-sizing: border-box;">
    <div style="background: white; border-radius: 12px; width: 100%; max-width: 650px; max-height: 85vh; display: flex; flex-direction: column; box-shadow: 0 15px 35px rgba(0,0,0,0.2); overflow: hidden;">
        <!-- Header compact -->
        <div style="background: linear-gradient(135deg, #2271b1 0%, #135e96 100%); color: white; padding: 18px 22px; display: flex; justify-content: space-between; align-items: center; min-height: 60px;">
            <h3 style="margin: 0; font-size: 1.2em; font-weight: 600; color: white; text-shadow: 0 1px 2px rgba(0,0,0,0.2);">👁️ Détails des scans</h3>
            <button onclick="closeModal('scan-details-modal')" style="background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); color: white; font-size: 22px; font-weight: bold; width: 36px; height: 36px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.2s ease;">&times;</button>
        </div>
        <!-- Contenu scrollable compact -->
        <div id="scan-details-body" style="flex: 1; overflow-y: auto; padding: 20px; background: white; min-height: 0;">
            <!-- Contenu chargé via AJAX -->
            <div class="loading" style="text-align: center; padding: 30px; color: #2271b1;">Chargement...</div>
        </div>
    </div>
</div>

<script>
// Téléchargement d'un exemple de CSV
function downloadTemplate() {
    const csv = 'Email,Nom,Prénom,Téléphone,Quota invités\nexemple@email.com,Dupont,Jean,0600000000,2';
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'exemple-participants.csv';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

// Soumission AJAX de l'import CSV
jQuery(document).ready(function($) {
    $('#import-csv-form').on('submit', function(e) {
        e.preventDefault();
        var formData = new FormData(this);
        formData.append('action', 'qr_kermesse_import_csv');
        // Correction : utiliser qr_kermesse_admin (snake_case) comme dans wp_localize_script
        formData.append('nonce', (typeof qr_kermesse_admin !== 'undefined' ? qr_kermesse_admin.nonce : ''));
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    alert('Import terminé : ' + (response.data.imported || 0) + ' participants importés.');
                    closeModal('import-csv-modal');
                    location.reload();
                } else {
                    alert('Erreur : ' + (response.data || 'Import échoué.'));
                }
            },
            error: function() {
                alert('Erreur lors de l\'import.');
            }
        });
    });
});

// Fonction pour envoyer le mail d'accueil à un participant
function sendEmail(participantId) {
    if (!participantId) return;
    if (!confirm('Envoyer (ou renvoyer) le mail d\'accueil à ce participant ?')) return;
    jQuery.ajax({
        url: ajaxurl,
        type: 'POST',
        data: {
            action: 'qr_kermesse_send_participant_email',
            participant_id: participantId,
            force: 1,
            nonce: qr_kermesse_admin.nonce
        },
        success: function(response) {
            if (response.success) {
                alert('Mail d\'accueil envoyé avec succès !');
                location.reload();
            } else {
                alert('Erreur lors de l\'envoi : ' + (response.data || response.message || 'Erreur inconnue'));
            }
        },
        error: function(xhr, status, error) {
            alert('Erreur AJAX : ' + status + ' - ' + error);
        }
    });
}

// Fonction pour envoyer des emails aux participants sélectionnés
function sendSelectedEmails() {
    const checkboxes = document.querySelectorAll('.participant-checkbox:checked');
    const participantIds = Array.from(checkboxes).map(cb => cb.value);
    
    if (participantIds.length === 0) {
        alert('Veuillez sélectionner au moins un participant.');
        return;
    }
    
    if (!confirm('Envoyer le mail d\'accueil à ' + participantIds.length + ' participant(s) sélectionné(s) ?')) {
        return;
    }
    
    // Envoyer via AJAX en utilisant la même méthode que l'action en masse
    jQuery.ajax({
        url: ajaxurl,
        type: 'POST',
        data: {
            action: 'qr_kermesse_send_emails',
            participant_ids: participantIds,
            nonce: typeof qr_kermesse_admin !== 'undefined' ? qr_kermesse_admin.nonce : ''
        },
        success: function(response) {
            if (response.success) {
                alert('✅ ' + response.data.message);
                // Recharger la page pour voir les statuts d'emails mis à jour
                location.reload();
            } else {
                alert('❌ Erreur lors de l\'envoi : ' + (response.data || 'Erreur inconnue'));
            }
        },
        error: function(xhr, status, error) {
            alert('❌ Erreur de connexion : ' + status + ' - ' + error);
        }
    });
}

// Fonction pour afficher les détails des scans
function showScanDetails(participantId) {
    const modal = document.getElementById('scan-details-modal');
    const body = document.getElementById('scan-details-body');
    
    if (!modal || !body) {
        alert('Erreur: Modal non trouvée !');
        return;
    }

    body.innerHTML = '<div class="loading" style="text-align: center; padding: 40px; color: #2271b1; font-size: 1.1em;">📊 Chargement des détails des scans...</div>';
    
    // Ouvrir le modal avec animation moderne
    modal.style.display = 'flex';
    setTimeout(() => {
        modal.classList.add('show');
    }, 10);

    jQuery.ajax({
        url: ajaxurl,
        type: 'POST',
        data: {
            action: 'qr_kermesse_get_scan_details',
            participant_id: parseInt(participantId),
            nonce: qr_kermesse_admin.nonce
        },
        success: function(response) {
            if (response.success) {
                body.innerHTML = response.data.html;
            } else {
                body.innerHTML = '<div class="error" style="text-align: center; padding: 40px; color: #dc3545; background: #f8d7da; border-radius: 8px; margin: 20px;">❌ Erreur lors du chargement : ' + (response.data.message || 'Erreur inconnue') + '</div>';
            }
        },
        error: function(xhr, status, error) {
            body.innerHTML = '<div class="error" style="text-align: center; padding: 40px; color: #dc3545; background: #f8d7da; border-radius: 8px; margin: 20px;">❌ Erreur de connexion : ' + status + ' - ' + error + '</div>';
        }
    });
}

// Délégation d'événement pour les boutons œil
jQuery(document).ready(function($) {
    $(document).on('click', '.scan-details-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        const button = $(this);
        const participantRow = button.closest('[data-participant-id]');
        const participantId = participantRow.attr('data-participant-id');
        
        if (participantId) {
            showScanDetails(participantId);
        } else {
            alert('Erreur: ID participant non trouvé !');
        }
    });
});

// Fonction pour modifier un participant
function editParticipant(participantId) {
    const modal = document.getElementById('edit-participant-modal');
    const container = document.getElementById('edit-participant-form-container');
    
    if (!modal || !container) {
        alert('Erreur: Modal de modification non trouvée !');
        return;
    }

    container.innerHTML = '<div class="loading" style="text-align: center; padding: 30px; color: #2271b1;">Chargement des données...</div>';
    
    // Ouvrir le modal
    modal.style.display = 'flex';
    setTimeout(() => {
        modal.classList.add('show');
    }, 10);

    // Charger les données du participant via AJAX
    jQuery.ajax({
        url: ajaxurl,
        type: 'POST',
        data: {
            action: 'qr_kermesse_get_participant_edit_form',
            participant_id: parseInt(participantId),
            nonce: qr_kermesse_admin.nonce
        },
        success: function(response) {
            if (response.success) {
                container.innerHTML = response.data.form_html;
            } else {
                container.innerHTML = '<div class="error" style="text-align: center; padding: 30px; color: #dc3545; background: #f8d7da; border-radius: 8px;">❌ Erreur lors du chargement : ' + (response.data.message || 'Erreur inconnue') + '</div>';
            }
        },
        error: function(xhr, status, error) {
            container.innerHTML = '<div class="error" style="text-align: center; padding: 30px; color: #dc3545; background: #f8d7da; border-radius: 8px;">❌ Erreur de connexion : ' + status + ' - ' + error + '</div>';
        }
    });
}

// Définir toutes les fonctions globalement
if (typeof window.closeModal !== 'function') {
    window.closeModal = function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('show');
            setTimeout(() => {
                modal.style.display = 'none';
            }, 300);
        }
    };
}

if (typeof window.openModal !== 'function') {
    window.openModal = function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.style.display = 'flex';
            setTimeout(() => {
                modal.classList.add('show');
            }, 10);
        }
    };
}

// Fonctions globales déjà définies plus haut - suppression des doublons

// Rendre editParticipant disponible globalement
window.editParticipant = editParticipant;

// Gestionnaire pour le bouton de sauvegarde des modifications
document.addEventListener('click', function(e) {
    if (e.target.id === 'save-participant-btn') {
        const form = document.getElementById('edit-participant-form');
        if (form) {
            const formData = new FormData(form);
            formData.append('action', 'qr_kermesse_update_participant');
            formData.append('nonce', qr_kermesse_admin.nonce);
            
            // Désactiver le bouton pendant le traitement
            const saveBtn = e.target;
            const originalText = saveBtn.innerHTML;
            saveBtn.innerHTML = '⏳ Sauvegarde...';
            saveBtn.disabled = true;
            
            jQuery.ajax({
                url: ajaxurl,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    if (response.success) {
                        // Fermer le modal
                        closeModal('edit-participant-modal');
                        // Recharger la page pour voir les changements
                        location.reload();
                    } else {
                        alert('Erreur lors de la sauvegarde : ' + (response.data.message || response.data || 'Erreur inconnue'));
                        saveBtn.innerHTML = originalText;
                        saveBtn.disabled = false;
                    }
                },
                error: function(xhr, status, error) {
                    alert('Erreur de connexion : ' + status + ' - ' + error);
                    saveBtn.innerHTML = originalText;
                    saveBtn.disabled = false;
                }
            });
        }
    }
});

// Fermer les modals en cliquant dehors
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('qr-modal')) {
        const modalId = e.target.id;
        if (typeof window.closeModal === 'function') {
            closeModal(modalId);
        } else {
            e.target.style.display = 'none';
        }
    }
});

// Gérer la touche Escape pour fermer les modals
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modals = document.querySelectorAll('.qr-modal');
        modals.forEach(modal => {
            if (modal.style.display === 'flex' || modal.style.display === 'block') {
                if (typeof window.closeModal === 'function') {
                    closeModal(modal.id);
                } else {
                    modal.style.display = 'none';
                }
            }
        });
    }
});

// Fonctionnalité de recherche en temps réel
function openQuotaHistory(participantId) {
    const row = document.querySelector('tr[data-participant-id="' + participantId + '"]');
    if (!row) return;
    const history = JSON.parse(row.getAttribute('data-quota-history') || '[]');
    const name = (row.querySelector('.participant-info strong') || {}).textContent || '';
    const statusLabels = { pending: '⏳ En attente', approved: '✅ Approuvée', rejected: '❌ Refusée' };
    const body = document.getElementById('quota-history-body');
    if (!history.length) {
        body.innerHTML = '<p style="color:#646970;">Aucune modification de quota pour ' + name + '.</p>';
    } else {
        let html = '<table class="widefat"><thead><tr><th>Date</th><th>Modification</th><th>Motif</th><th>Statut</th></tr></thead><tbody>';
        history.forEach(h => {
            html += '<tr>'
                + '<td style="white-space:nowrap;">' + h.date + '</td>'
                + '<td style="white-space:nowrap;"><strong>' + h.from + '</strong> → <strong>' + h.to + '</strong> invités</td>'
                + '<td>' + (h.reason ? h.reason : '—') + '</td>'
                + '<td>' + (statusLabels[h.status] || h.status) + '</td>'
                + '</tr>';
        });
        html += '</tbody></table>';
        body.innerHTML = html;
    }
    document.getElementById('quota-history-modal').style.display = 'flex';
}

document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('participant-search');
    const tableRows = document.querySelectorAll('.participants-table tbody tr');
    
    if (searchInput && tableRows.length > 0) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase().trim();
            let visibleCount = 0;
            
            tableRows.forEach(function(row) {
                // Rechercher dans toutes les colonnes pertinentes
                const searchableText = [
                    row.querySelector('.participant-info strong')?.textContent || '',
                    row.querySelector('.participant-firstname')?.textContent || '',
                    row.querySelector('.email')?.textContent || '',
                    row.querySelector('.phone')?.textContent || '',
                    row.querySelector('.city')?.textContent || '',
                    row.querySelector('.qr-code-display')?.textContent || '',
                    row.querySelector('.status-badge')?.textContent || ''
                ].join(' ').toLowerCase();
                
                if (searchTerm === '' || searchableText.includes(searchTerm)) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });
            
            // Afficher un message si aucun résultat
            let noResultsMsg = document.getElementById('no-search-results');
            if (visibleCount === 0 && searchTerm !== '') {
                if (!noResultsMsg) {
                    noResultsMsg = document.createElement('tr');
                    noResultsMsg.id = 'no-search-results';
                    noResultsMsg.innerHTML = '<td colspan="8" style="text-align: center; padding: 40px; color: #6c757d; font-style: italic;">🔍 Aucun participant trouvé pour "' + searchTerm + '"</td>';
                    document.querySelector('.participants-table tbody').appendChild(noResultsMsg);
                } else {
                    noResultsMsg.querySelector('td').innerHTML = '🔍 Aucun participant trouvé pour "' + searchTerm + '"';
                    noResultsMsg.style.display = '';
                }
            } else if (noResultsMsg) {
                noResultsMsg.style.display = 'none';
            }
            
            // Mettre à jour l'état de la case "Tout sélectionner" après le filtrage
            if (typeof updateSelectAllState === 'function') {
                updateSelectAllState();
            }
            if (typeof updateBulkActionButtons === 'function') {
                updateBulkActionButtons();
            }
        });
        
        // Ajouter style pour améliorer l'UX
        searchInput.style.cssText = `
            width: 300px;
            padding: 8px 12px;
            border: 2px solid #e1e8ed;
            border-radius: 6px;
            font-size: 14px;
            transition: border-color 0.2s ease;
            background: white;
        `;
        
        searchInput.addEventListener('focus', function() {
            this.style.borderColor = '#2271b1';
            this.style.boxShadow = '0 0 0 3px rgba(102, 126, 234, 0.1)';
        });
        
        searchInput.addEventListener('blur', function() {
            this.style.borderColor = '#e1e8ed';
            this.style.boxShadow = 'none';
        });
    }
});

// Gestion de la case "Tout sélectionner"
document.addEventListener('DOMContentLoaded', function() {
    const selectAllCheckbox = document.getElementById('select-all');
    const participantCheckboxes = document.querySelectorAll('.participant-checkbox');
    
    if (selectAllCheckbox && participantCheckboxes.length > 0) {
        // Gérer le clic sur "Tout sélectionner"
        selectAllCheckbox.addEventListener('change', function() {
            const isChecked = this.checked;
            
            participantCheckboxes.forEach(function(checkbox) {
                // Ne sélectionner que les lignes visibles (non filtrées par la recherche)
                const row = checkbox.closest('tr');
                if (row && row.style.display !== 'none') {
                    checkbox.checked = isChecked;
                }
            });
            
            updateBulkActionButtons();
        });
        
        // Gérer les clics sur les cases individuelles pour mettre à jour la case "Tout sélectionner"
        participantCheckboxes.forEach(function(checkbox) {
            checkbox.addEventListener('change', function() {
                window.updateSelectAllState();
                if (typeof window.updateBulkActionButtons === 'function') {
                    window.updateBulkActionButtons();
                }
            });
        });
        
        // Fonction pour mettre à jour l'état de la case "Tout sélectionner"
        window.updateSelectAllState = function() {
            const visibleCheckboxes = Array.from(participantCheckboxes).filter(function(checkbox) {
                const row = checkbox.closest('tr');
                return row && row.style.display !== 'none';
            });
            
            if (visibleCheckboxes.length === 0) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
                return;
            }
            
            const checkedVisibleBoxes = visibleCheckboxes.filter(function(checkbox) {
                return checkbox.checked;
            });
            
            if (checkedVisibleBoxes.length === 0) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
            } else if (checkedVisibleBoxes.length === visibleCheckboxes.length) {
                selectAllCheckbox.checked = true;
                selectAllCheckbox.indeterminate = false;
            } else {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = true;
            }
        };
        
        // Mettre à jour l'état initial
        window.updateSelectAllState();
        if (typeof window.updateBulkActionButtons === 'function') {
            window.updateBulkActionButtons();
        }
    }
});

// Fonctions utilitaires globales
function getVisibleCheckboxes() {
    return Array.from(document.querySelectorAll('.participant-checkbox')).filter(cb => {
        const row = cb.closest('tr');
        return row && row.style.display !== 'none';
    });
}

// Mise à jour de l'état de la barre d'actions en masse
function updateBulkActionButtons() {
    const bar = document.getElementById('bulk-actions-bar');
    const visibleCheckboxes = getVisibleCheckboxes();
    const checked = visibleCheckboxes.filter(cb => cb.checked).length;
    const countSpan = document.getElementById('bulk-actions-count');
    if (bar) {
        bar.style.display = checked > 0 ? 'flex' : 'none';
        if (countSpan) {
            countSpan.textContent = checked > 0 ? checked + ' sélectionné(s)' : '';
        }
    }
}
window.updateBulkActionButtons = updateBulkActionButtons;

// Handlers pour les boutons d'actions en masse
function getSelectedParticipantIds() {
    return Array.from(document.querySelectorAll('.participant-checkbox:checked'))
        .filter(cb => {
            const row = cb.closest('tr');
            return row && row.style.display !== 'none';
        })
        .map(cb => cb.value);
}

document.addEventListener('DOMContentLoaded', function() {
    // Supprimer en masse
    const delBtn = document.getElementById('bulk-delete-btn');
    if (delBtn) {
        delBtn.addEventListener('click', function() {
            const ids = getSelectedParticipantIds();
            if (ids.length === 0) return;
            if (!confirm('Supprimer ' + ids.length + ' participant(s) ?')) return;
            // AJAX suppression en masse
            const formData = new FormData();
            formData.append('action', 'qr_kermesse_bulk_delete_participants');
            formData.append('nonce', typeof qr_kermesse_admin !== 'undefined' ? qr_kermesse_admin.nonce : '');
            ids.forEach(id => formData.append('participant_ids[]', id));
            fetch(ajaxurl, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.data.message || 'Suppression réussie');
                    location.reload();
                } else {
                    alert('Erreur : ' + (data.data || 'Suppression échouée.'));
                }
            })
            .catch(() => alert('Erreur lors de la suppression.'));
        });
    }
    // Mail d'accueil en masse
    const welcomeBtn = document.getElementById('bulk-welcome-btn');
    if (welcomeBtn) {
        welcomeBtn.addEventListener('click', function() {
            const ids = getSelectedParticipantIds();
            if (ids.length === 0) {
                alert('Veuillez sélectionner au moins un participant.');
                return;
            }
            
            if (!confirm('Envoyer le mail d\'accueil à ' + ids.length + ' participant(s) sélectionné(s) ?')) {
                return;
            }
            
            // Désactiver le bouton pendant l'envoi
            const originalText = welcomeBtn.innerHTML;
            welcomeBtn.innerHTML = '⏳ Envoi en cours...';
            welcomeBtn.disabled = true;
            
            // Envoyer via AJAX
            jQuery.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'qr_kermesse_send_emails',
                    participant_ids: ids,
                    nonce: typeof qr_kermesse_admin !== 'undefined' ? qr_kermesse_admin.nonce : ''
                },
                success: function(response) {
                    welcomeBtn.innerHTML = originalText;
                    welcomeBtn.disabled = false;
                    
                    if (response.success) {
                        alert('✅ ' + response.data.message);
                        // Recharger la page pour voir les statuts d'emails mis à jour
                        location.reload();
                    } else {
                        alert('❌ Erreur lors de l\'envoi : ' + (response.data || 'Erreur inconnue'));
                    }
                },
                error: function(xhr, status, error) {
                    welcomeBtn.innerHTML = originalText;
                    welcomeBtn.disabled = false;
                    alert('❌ Erreur de connexion : ' + status + ' - ' + error);
                }
            });
        });
    }
    // Mail de rappel en masse
    const reminderBtn = document.getElementById('bulk-reminder-btn');
    if (reminderBtn) {
        reminderBtn.addEventListener('click', function() {
            const ids = getSelectedParticipantIds();
            if (ids.length === 0) {
                alert('Veuillez sélectionner au moins un participant.');
                return;
            }
            
            if (!confirm('Envoyer le mail de rappel à ' + ids.length + ' participant(s) sélectionné(s) ?')) {
                return;
            }
            
            // Désactiver le bouton pendant l'envoi
            const originalText = reminderBtn.innerHTML;
            reminderBtn.innerHTML = '⏳ Envoi en cours...';
            reminderBtn.disabled = true;
            
            // Envoyer via AJAX
            jQuery.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'qr_kermesse_send_reminder_emails',
                    participant_ids: ids,
                    nonce: typeof qr_kermesse_admin !== 'undefined' ? qr_kermesse_admin.nonce : ''
                },
                success: function(response) {
                    reminderBtn.innerHTML = originalText;
                    reminderBtn.disabled = false;
                    
                    if (response.success) {
                        alert('✅ ' + response.data.message);
                        // Recharger la page pour voir les statuts d'emails mis à jour
                        location.reload();
                    } else {
                        alert('❌ Erreur lors de l\'envoi : ' + (response.data || 'Erreur inconnue'));
                    }
                },
                error: function(xhr, status, error) {
                    reminderBtn.innerHTML = originalText;
                    reminderBtn.disabled = false;
                    alert('❌ Erreur de connexion : ' + status + ' - ' + error);
                }
            });
        });
    }

    // Export PDF en masse
    const exportPdfBtn = document.getElementById('bulk-export-pdf-btn');
    if (exportPdfBtn) {
        exportPdfBtn.addEventListener('click', function() {
            const ids = getSelectedParticipantIds();
            if (ids.length === 0) {
                alert('Veuillez sélectionner au moins un participant.');
                return;
            }
            
            if (!confirm('Exporter ' + ids.length + ' participant(s) sélectionné(s) en PDF ?')) {
                return;
            }
            
            // Désactiver le bouton pendant l'export
            const originalText = exportPdfBtn.innerHTML;
            exportPdfBtn.innerHTML = '⏳ Génération en cours...';
            exportPdfBtn.disabled = true;
            
            // Créer un formulaire temporaire pour le téléchargement
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = ajaxurl;
            form.style.display = 'none';
            
            // Ajouter les données
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = 'qr_kermesse_export_pdf';
            form.appendChild(actionInput);
            
            const nonceInput = document.createElement('input');
            nonceInput.type = 'hidden';
            nonceInput.name = 'nonce';
            nonceInput.value = typeof qr_kermesse_admin !== 'undefined' ? qr_kermesse_admin.nonce : '';
            form.appendChild(nonceInput);
            
            const idsInput = document.createElement('input');
            idsInput.type = 'hidden';
            idsInput.name = 'participant_ids';
            idsInput.value = JSON.stringify(ids);
            form.appendChild(idsInput);
            
            // Ajouter le formulaire au DOM et le soumettre
            document.body.appendChild(form);
            form.submit();
            
            // Nettoyer et rétablir le bouton
            setTimeout(() => {
                document.body.removeChild(form);
                exportPdfBtn.innerHTML = originalText;
                exportPdfBtn.disabled = false;
            }, 1000);
        });
    }

    // getVisibleCheckboxes déjà définie globalement plus haut

    function updateSelectAllState() {
        const selectAllCheckbox = document.getElementById('select-all');
        const visibleCheckboxes = getVisibleCheckboxes();
        if (!selectAllCheckbox) return;
        if (visibleCheckboxes.length === 0) {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = false;
            return;
        }
        const checkedVisible = visibleCheckboxes.filter(cb => cb.checked).length;
        if (checkedVisible === 0) {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = false;
        } else if (checkedVisible === visibleCheckboxes.length) {
            selectAllCheckbox.checked = true;
            selectAllCheckbox.indeterminate = false;
        } else {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = true;
        }
    }
    window.updateSelectAllState = updateSelectAllState;

    // Gestion du clic sur la case du haut
    const selectAllCheckbox = document.getElementById('select-all');
    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            const visibleCheckboxes = getVisibleCheckboxes();
            visibleCheckboxes.forEach(cb => { cb.checked = selectAllCheckbox.checked; });
            updateBulkActionButtons();
            updateSelectAllState();
        });
    }
    // Gestion du clic sur chaque case individuelle
    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('participant-checkbox')) {
            updateBulkActionButtons();
            updateSelectAllState();
        }
    });
    // Mise à jour initiale
    updateBulkActionButtons();
    updateSelectAllState();

    // Appeler la mise à jour après chaque recherche
    document.addEventListener('input', function(e) {
        if (e.target && e.target.id === 'participant-search') {
            setTimeout(function() {
                updateBulkActionButtons();
                updateSelectAllState();
            }, 10);
        }
    });
});
</script>


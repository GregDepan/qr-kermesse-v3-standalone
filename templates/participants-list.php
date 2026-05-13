<?php
/**
 * Template pour la liste des participants - Style Sneat Moderne
 */

if (!defined('ABSPATH')) {
    exit;
}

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

<div class="wrap qr-kermesse-admin">
    <!-- Header moderne style Sneat -->
    <div class="qr-kermesse-dashboard-header">
        <div class="qr-kermesse-welcome">
            <h1>
                <span class="dashicons dashicons-groups"></span>
                Participants – <?php echo esc_html($event->name); ?>
            </h1>
            <p class="qr-kermesse-subtitle">Gérez les inscrits et suivez leur présence</p>
        </div>
        <div class="qr-kermesse-quick-actions">
            <button onclick="showAddParticipantModal()" class="qr-kermesse-button primary">
                <span class="dashicons dashicons-plus-alt"></span>
                Ajouter
            </button>
            <button onclick="showImportModal()" class="qr-kermesse-button secondary">
                <span class="dashicons dashicons-upload"></span>
                Import CSV
            </button>
            <button onclick="sendSelectedEmails()" class="qr-kermesse-button secondary">
                <span class="dashicons dashicons-email"></span>
                Emails
            </button>
        </div>
    </div>

    <!-- Statistiques en grille -->
    <div class="qr-kermesse-stats-cards qr-kermesse-grid cols-4">
        <?php
        // Total des invités attendus
        $total_guests_expected = 0;
        $total_guests_scanned = 0;
        $total_guests_not_scanned = 0;
        
        if (isset($participants) && is_array($participants)) {
            foreach ($participants as $p) {
                $quota = isset($p->guest_quota) ? (int)$p->guest_quota : 0;
                $scanned = isset($p->total_guests_scanned) ? (int)$p->total_guests_scanned : 0;
                $total_guests_expected += $quota;
                $total_guests_scanned += $scanned;
                $total_guests_not_scanned += max(0, $quota - $scanned);
            }
        }
        ?>
        
        <div class="qr-kermesse-stat-item">
            <div class="qr-kermesse-stat-number" style="color: var(--qr-primary);"><?php echo $total_guests_expected; ?></div>
            <div class="qr-kermesse-stat-label">Invités attendus</div>
        </div>
        
        <div class="qr-kermesse-stat-item">
            <div class="qr-kermesse-stat-number" style="color: var(--qr-success);"><?php echo $total_guests_scanned; ?></div>
            <div class="qr-kermesse-stat-label">Invités présents</div>
        </div>
        
        <div class="qr-kermesse-stat-item">
            <div class="qr-kermesse-stat-number" style="color: var(--qr-warning);"><?php echo $total_guests_not_scanned; ?></div>
            <div class="qr-kermesse-stat-label">Invités absents</div>
        </div>
        
        <div class="qr-kermesse-stat-item">
            <div class="qr-kermesse-stat-number" style="color: var(--qr-info);"><?php echo isset($stats['total_scans']) ? $stats['total_scans'] : 0; ?></div>
            <div class="qr-kermesse-stat-label">Scans</div>
        </div>
    </div>

    <!-- Actions en masse -->
    <div id="bulk-actions-bar" class="qr-kermesse-alert info" style="display: none; margin-bottom: 1rem; padding: 0.75rem 1rem;">
        <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
            <span style="font-weight: 500;">Actions en masse :</span>
            <button id="bulk-delete-btn" class="qr-kermesse-button danger" style="font-size: 0.75rem; padding: 0.375rem 0.625rem;">🗑️ Supprimer</button>
            <button id="bulk-welcome-btn" class="qr-kermesse-button primary" style="font-size: 0.75rem; padding: 0.375rem 0.625rem;">✉️ Mail d'accueil</button>
            <button id="bulk-reminder-btn" class="qr-kermesse-button secondary" style="font-size: 0.75rem; padding: 0.375rem 0.625rem;">⏰ Mail de rappel</button>
            <button id="bulk-export-pdf-btn" class="qr-kermesse-button secondary" style="font-size: 0.75rem; padding: 0.375rem 0.625rem;">📄 Export PDF</button>
            <span id="bulk-actions-count" style="margin-left: 0.5rem; color: var(--qr-text-light); font-size: 0.8125rem;"></span>
        </div>
    </div>

    <!-- Carte principale -->
    <div class="qr-kermesse-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 1px solid var(--qr-border);">
            <h3 style="margin: 0; font-size: 1rem; color: var(--qr-heading);">👥 Liste des participants</h3>
            <div class="qr-search-box">
                <input type="text" id="participant-search" placeholder="Rechercher un participant..." style="padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.875rem; width: 300px;" />
            </div>
        </div>
        
        <!-- Légende des statuts d'email -->
        <div style="margin-bottom: 1rem; padding: 0.75rem 1rem; background: var(--qr-bg-light); border-radius: var(--qr-radius); font-size: 0.8125rem;">
            <div style="display: flex; align-items: center; gap: 1.5rem; flex-wrap: wrap;">
                <span style="font-weight: 500; color: var(--qr-heading);">📧 Statuts emails :</span>
                <span style="display: flex; align-items: center; gap: 0.375rem; color: var(--qr-text-light);">
                    <span class="dashicons dashicons-email-alt"></span>
                    Non envoyé
                </span>
                <span style="display: flex; align-items: center; gap: 0.375rem; color: var(--qr-success);">
                    <span class="dashicons dashicons-email-alt"></span>
                    Envoyé
                </span>
                <span style="display: flex; align-items: center; gap: 0.375rem; color: var(--qr-error);">
                    <span class="dashicons dashicons-email-alt"></span>
                    Erreur
                </span>
            </div>
        </div>
        
        <?php if (empty($participants)): ?>
            <div class="qr-kermesse-empty-state" style="text-align: center; padding: 3rem 2rem;">
                <span class="dashicons dashicons-groups" style="font-size: 48px; color: var(--qr-text-light); margin-bottom: 1rem; display: block;"></span>
                <h3 style="margin-bottom: 0.5rem; color: var(--qr-heading);">Aucun participant inscrit</h3>
                <p style="color: var(--qr-text); margin-bottom: 1.5rem;">Commencez par ajouter des participants à votre événement pour pouvoir les gérer et suivre leur présence.</p>
                <button class="qr-kermesse-button primary" onclick="showAddParticipantModal()">
                    <span class="dashicons dashicons-plus"></span>
                    Ajouter le premier participant
                </button>
            </div>
        <?php else: ?>
            <div class="qr-table-container" style="overflow-x: auto;">
                <table class="qr-kermesse-table participants-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="select-all"></th>
                            <th>Participant</th>
                            <th>Contact</th>
                            <th>Statut</th>
                            <th>Quota</th>
                            <th>🎯 Scans</th>
                            <th>QR Code</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($participants as $participant): ?>
                        <tr data-participant-id="<?php echo $participant->id; ?>" class="participant-row">
                            <td><input type="checkbox" class="participant-checkbox" value="<?php echo $participant->id; ?>"></td>
                            <td>
                                <div class="participant-info">
                                    <strong><?php echo esc_html($participant->name); ?></strong>
                                    <?php if ($participant->first_name): ?>
                                        <div class="participant-firstname" style="font-size: 0.8125rem; color: var(--qr-text-light);"><?php echo esc_html($participant->first_name); ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="contact-info" style="font-size: 0.875rem;">
                                    <div class="email" style="color: var(--qr-text);"><?php echo esc_html($participant->email); ?></div>
                                    <?php if ($participant->phone): ?>
                                        <div class="phone" style="color: var(--qr-text-light); font-size: 0.8125rem;"><?php echo esc_html($participant->phone); ?></div>
                                    <?php endif; ?>
                                    <?php if ($participant->city): ?>
                                        <div class="city" style="color: var(--qr-text-light); font-size: 0.8125rem;"><?php echo esc_html($participant->city); ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="qr-kermesse-status-badge status-<?php echo esc_attr($participant->status); ?>">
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
                                <div class="quota-display" style="font-size: 0.875rem;">
                                    <span style="font-weight: 500;"><?php echo $participant->guest_quota; ?></span>
                                    <?php if (isset($participant->remaining_quota) && $participant->remaining_quota != $participant->guest_quota): ?>
                                        <small style="color: var(--qr-text-light);">(reste: <?php echo max(0, $participant->remaining_quota); ?>)</small>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="scan-count <?php echo isset($participant->total_scans) && $participant->total_scans > 0 ? 'has-scans' : 'no-scans'; ?>" style="display: flex; align-items: center; gap: 0.5rem;">
                                    <span style="font-weight: 500;"><?php echo isset($participant->total_scans) ? $participant->total_scans : 0; ?></span>
                                    <?php 
                                    $show_eye = (isset($participant->total_scans) && $participant->total_scans > 0) || (defined('WP_DEBUG') && WP_DEBUG);
                                    if ($show_eye): ?>
                                        <button class="qr-kermesse-button icon secondary" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" onclick="showScanDetails(<?php echo $participant->id; ?>)" title="Voir détails des scans">👁️</button>
                                    <?php endif; ?>
                                </span>
                            </td>
                            <td>
                                <code style="background: var(--qr-bg-light); padding: 0.25rem 0.5rem; border-radius: var(--qr-radius); font-size: 0.75rem; color: var(--qr-text);"><?php echo esc_html(substr($participant->qr_code, 0, 12)); ?>...</code>
                            </td>
                            <td class="actions" style="display: flex; gap: 0.25rem;">
                                <button class="qr-kermesse-button icon secondary" style="padding: 0.375rem;" onclick="editParticipant(<?php echo $participant->id; ?>)" title="Modifier">
                                    <span class="dashicons dashicons-edit"></span>
                                </button>
                                <button class="qr-kermesse-button icon secondary" style="padding: 0.375rem;" onclick="sendEmail(<?php echo $participant->id; ?>)" title="Envoyer email">
                                    <?php
                                    $email_status_class = 'email-none';
                                    $email_title = 'Aucun email envoyé';
                                    
                                    if (isset($participant->email_sent) && $participant->email_sent) {
                                        if (isset($participant->email_bounce_count) && $participant->email_bounce_count > 0) {
                                            $email_status_class = 'email-error';
                                            $email_title = 'Email en erreur (bounces: ' . $participant->email_bounce_count . ')';
                                        } else {
                                            $email_status_class = 'email-success';
                                            $email_title = 'Email envoyé avec succès';
                                        }
                                    }
                                    
                                    $inline_style = '';
                                    switch ($email_status_class) {
                                        case 'email-success':
                                            $inline_style = 'color: var(--qr-success) !important;';
                                            break;
                                        case 'email-error':
                                            $inline_style = 'color: var(--qr-error) !important;';
                                            break;
                                        default:
                                            $inline_style = 'color: var(--qr-text-light) !important;';
                                            break;
                                    }
                                    ?>
                                    <span class="dashicons dashicons-email-alt <?php echo $email_status_class; ?>" style="<?php echo $inline_style; ?>" title="<?php echo $email_title; ?>"></span>
                                </button>
                                <button class="qr-kermesse-button icon danger" style="padding: 0.375rem;" onclick="deleteParticipant(<?php echo $participant->id; ?>)" title="Supprimer">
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

<!-- Modal d'ajout de participant - Style Sneat -->
<div id="add-participant-modal" class="qr-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999999; display: none; justify-content: center; align-items: center; padding: 1.5rem; box-sizing: border-box;">
    <div style="background: var(--qr-bg-white); border-radius: var(--qr-radius-lg); width: 100%; max-width: 520px; max-height: 85vh; display: flex; flex-direction: column; box-shadow: var(--qr-shadow-lg); overflow: hidden;">
        
        <!-- Header -->
        <div style="background: var(--qr-primary); color: #ffffff; padding: 1.25rem 1.5rem; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 1.125rem; font-weight: 500; color: #ffffff;">✨ Ajouter un participant</h3>
            <button onclick="closeModal('add-participant-modal')" style="background: rgba(255,255,255,0.2); border: none; color: #ffffff; font-size: 22px; font-weight: bold; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: var(--qr-transition);">&times;</button>
        </div>
        
        <!-- Contenu scrollable -->
        <div style="flex: 1; overflow-y: auto; padding: 1.5rem; background: var(--qr-bg-white);">
            
            <!-- Info champs obligatoires -->
            <?php if (!empty($required_fields) && count($required_fields) > 1): ?>
                <div class="qr-kermesse-alert info" style="margin-bottom: 1.5rem;">
                    <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.5rem;">
                        <span style="font-size: 1rem;">ℹ️</span>
                        <strong style="color: var(--qr-info); font-size: 0.875rem;">Champs obligatoires</strong>
                    </div>
                    <div style="color: var(--qr-text); font-size: 0.8125rem;">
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
                
                <div class="qr-kermesse-form-group" style="margin-bottom: 1.25rem;">
                    <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                        Nom<?php if(in_array('name', $required_fields)) echo ' <span style="color: var(--qr-error);">*</span>'; ?>
                    </label>
                    <input type="text" id="participant-name" name="name" <?php if(in_array('name', $required_fields)) echo 'required'; ?> placeholder="Nom de famille" 
                           style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; transition: var(--qr-transition);">
                </div>
                
                <div class="qr-kermesse-form-group" style="margin-bottom: 1.25rem;">
                    <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                        Prénom<?php if(in_array('first_name', $required_fields)) echo ' <span style="color: var(--qr-error);">*</span>'; ?>
                    </label>
                    <input type="text" id="participant-first-name" name="first_name" placeholder="Prénom" <?php if(in_array('first_name', $required_fields)) echo 'required'; ?>
                           style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; transition: var(--qr-transition);">
                </div>
                
                <div class="qr-kermesse-form-group" style="margin-bottom: 1.25rem;">
                    <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                        Email <span style="color: var(--qr-error);">*</span>
                    </label>
                    <input type="email" id="participant-email" name="email" required placeholder="exemple@email.com"
                           style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; transition: var(--qr-transition);">
                </div>
                
                <div class="qr-kermesse-form-group" style="margin-bottom: 1.25rem;">
                    <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                        Téléphone<?php if(in_array('phone', $required_fields)) echo ' <span style="color: var(--qr-error);">*</span>'; ?>
                    </label>
                    <input type="tel" id="participant-phone" name="phone" placeholder="0123456789" <?php if(in_array('phone', $required_fields)) echo 'required'; ?>
                           style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; transition: var(--qr-transition);">
                </div>
                
                <div class="qr-kermesse-form-group" style="margin-bottom: 1.25rem;">
                    <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                        Adresse<?php if(in_array('address', $required_fields)) echo ' <span style="color: var(--qr-error);">*</span>'; ?>
                    </label>
                    <textarea id="participant-address" name="address" rows="2" placeholder="Adresse complète" <?php if(in_array('address', $required_fields)) echo 'required'; ?>
                              style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; transition: var(--qr-transition); resize: vertical;"></textarea>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.25rem;">
                    <div>
                        <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                            Code postal<?php if(in_array('postal_code', $required_fields)) echo ' <span style="color: var(--qr-error);">*</span>'; ?>
                        </label>
                        <input type="text" id="participant-postal-code" name="postal_code" placeholder="75000" <?php if(in_array('postal_code', $required_fields)) echo 'required'; ?>
                               style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; transition: var(--qr-transition);">
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                            Ville<?php if(in_array('city', $required_fields)) echo ' <span style="color: var(--qr-error);">*</span>'; ?>
                        </label>
                        <input type="text" id="participant-city" name="city" placeholder="Paris" <?php if(in_array('city', $required_fields)) echo 'required'; ?>
                               style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; transition: var(--qr-transition);">
                    </div>
                </div>
                
                <div class="qr-kermesse-form-group" style="margin-bottom: 0.5rem;">
                    <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                        Quota d'invités
                    </label>
                    <input type="number" id="participant-quota" name="guest_quota" min="0" max="10" value="0" placeholder="Nombre d'invités autorisés"
                           style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; transition: var(--qr-transition);">
                </div>
                
                <input type="hidden" name="event_id" value="<?php echo $event->id; ?>">
                
            </form>
        </div>
        
        <!-- Footer -->
        <div style="background: var(--qr-bg-light); padding: 1rem 1.5rem; display: flex; gap: 0.75rem; justify-content: flex-end; border-top: 1px solid var(--qr-border);">
            <button type="button" onclick="closeModal('add-participant-modal')" 
                    class="qr-kermesse-button secondary">
                ❌ Annuler
            </button>
            <button type="submit" form="add-participant-form"
                    class="qr-kermesse-button primary">
                ✅ Ajouter
            </button>
        </div>
        
    </div>
</div>

<!-- Modal de modification -->
<div id="edit-participant-modal" class="qr-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999999; display: none; justify-content: center; align-items: center; padding: 1.5rem; box-sizing: border-box;">
    <div style="background: var(--qr-bg-white); border-radius: var(--qr-radius-lg); width: 100%; max-width: 520px; max-height: 85vh; display: flex; flex-direction: column; box-shadow: var(--qr-shadow-lg); overflow: hidden;">
        
        <div style="background: var(--qr-primary); color: #ffffff; padding: 1.25rem 1.5rem; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 1.125rem; font-weight: 500; color: #ffffff;">✏️ Modifier le participant</h3>
            <button onclick="closeModal('edit-participant-modal')" style="background: rgba(255,255,255,0.2); border: none; color: #ffffff; font-size: 22px; font-weight: bold; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: var(--qr-transition);">&times;</button>
        </div>
        
        <div id="edit-participant-form-container" style="flex: 1; overflow-y: auto; padding: 1.5rem; background: var(--qr-bg-white);">
            <div class="loading" style="text-align: center; padding: 2rem; color: var(--qr-primary);">Chargement...</div>
        </div>
        
        <div style="background: var(--qr-bg-light); padding: 1rem 1.5rem; display: flex; gap: 0.75rem; justify-content: flex-end; border-top: 1px solid var(--qr-border);">
            <button type="button" onclick="closeModal('edit-participant-modal')" class="qr-kermesse-button secondary">❌ Annuler</button>
            <button type="button" id="save-participant-btn" class="qr-kermesse-button primary">💾 Sauvegarder</button>
        </div>
        
    </div>
</div>

<!-- Modal d'import CSV -->
<div id="import-csv-modal" class="qr-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999999; display: none; justify-content: center; align-items: center; padding: 1.5rem; box-sizing: border-box;">
    <div style="background: var(--qr-bg-white); border-radius: var(--qr-radius-lg); width: 100%; max-width: 520px; max-height: 85vh; display: flex; flex-direction: column; box-shadow: var(--qr-shadow-lg); overflow: hidden;">
        <div style="background: var(--qr-primary); color: #ffffff; padding: 1.25rem 1.5rem; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 1.125rem; font-weight: 500; color: #ffffff;">⬆️ Importer des participants (CSV)</h3>
            <button onclick="closeModal('import-csv-modal')" style="background: rgba(255,255,255,0.2); border: none; color: #ffffff; font-size: 22px; font-weight: bold; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: var(--qr-transition);">&times;</button>
        </div>
        <form id="import-csv-form" enctype="multipart/form-data" style="flex: 1; overflow-y: auto; padding: 1.5rem; background: var(--qr-bg-white); display: flex; flex-direction: column; gap: 1.25rem;">
            <div class="qr-kermesse-form-group">
                <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">Fichier CSV *</label>
                <input type="file" id="csv-file" name="csv_file" accept=".csv" required style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem;">
                <small style="display: block; margin-top: 0.375rem; color: var(--qr-text-light); font-size: 0.8125rem;">Seule la colonne <b>Email</b> est obligatoire.<br>Colonnes optionnelles : Nom, Prénom, Téléphone, Quota invités</small>
            </div>
            <div>
                <a href="#" onclick="downloadTemplate(); return false;" style="color: var(--qr-primary); text-decoration: none; font-size: 0.875rem; font-weight: 500;">📥 Télécharger un exemple de CSV</a>
            </div>
            <input type="hidden" name="event_id" value="<?php echo $event->id; ?>">
            <div style="background: var(--qr-bg-light); padding: 1rem 1.5rem; display: flex; gap: 0.75rem; justify-content: flex-end; border-top: 1px solid var(--qr-border); margin: -1.5rem -1.5rem 0 -1.5rem; border-radius: 0 0 var(--qr-radius-lg) var(--qr-radius-lg);">
                <button type="button" onclick="closeModal('import-csv-modal')" class="qr-kermesse-button secondary">❌ Annuler</button>
                <button type="submit" class="qr-kermesse-button primary">🚀 Importer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal détails des scans -->
<div id="scan-details-modal" class="qr-modal" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999999; display: none; justify-content: center; align-items: center; padding: 1.5rem; box-sizing: border-box;">
    <div style="background: var(--qr-bg-white); border-radius: var(--qr-radius-lg); width: 100%; max-width: 650px; max-height: 85vh; display: flex; flex-direction: column; box-shadow: var(--qr-shadow-lg); overflow: hidden;">
        <div style="background: var(--qr-primary); color: #ffffff; padding: 1.25rem 1.5rem; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 1.125rem; font-weight: 500; color: #ffffff;">👁️ Détails des scans</h3>
            <button onclick="closeModal('scan-details-modal')" style="background: rgba(255,255,255,0.2); border: none; color: #ffffff; font-size: 22px; font-weight: bold; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: var(--qr-transition);">&times;</button>
        </div>
        <div id="scan-details-body" style="flex: 1; overflow-y: auto; padding: 1.5rem; background: var(--qr-bg-white);">
            <div class="loading" style="text-align: center; padding: 2rem; color: var(--qr-primary);">Chargement...</div>
        </div>
    </div>
</div>

<!-- Scripts JavaScript (inchangés) -->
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
    if (!confirm('Envoyer le mail d\'accueil à ce participant ?')) return;
    jQuery.ajax({
        url: ajaxurl,
        type: 'POST',
        data: {
            action: 'qr_kermesse_send_participant_email',
            participant_id: participantId,
            nonce: qr_kermesse_admin.nonce
        },
        success: function(response) {
            if (response.success) {
                alert('Mail d\'accueil envoyé avec succès !');
                location.reload();
            } else {
                alert('Erreur lors de l\'envoi : ' + (response.data || 'Erreur inconnue'));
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

    body.innerHTML = '<div class="loading" style="text-align: center; padding: 2rem; color: var(--qr-primary); font-size: 0.9375rem;">📊 Chargement des détails des scans...</div>';
    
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
                body.innerHTML = '<div class="error" style="text-align: center; padding: 2rem; color: var(--qr-error); background: var(--qr-error-light); border-radius: var(--qr-radius); margin: 1rem;">❌ Erreur lors du chargement : ' + (response.data.message || 'Erreur inconnue') + '</div>';
            }
        },
        error: function(xhr, status, error) {
            body.innerHTML = '<div class="error" style="text-align: center; padding: 2rem; color: var(--qr-error); background: var(--qr-error-light); border-radius: var(--qr-radius); margin: 1rem;">❌ Erreur de connexion : ' + status + ' - ' + error + '</div>';
        }
    });
}

// Fonction pour modifier un participant
function editParticipant(participantId) {
    const modal = document.getElementById('edit-participant-modal');
    const container = document.getElementById('edit-participant-form-container');
    
    if (!modal || !container) {
        alert('Erreur: Modal de modification non trouvée !');
        return;
    }

    container.innerHTML = '<div class="loading" style="text-align: center; padding: 2rem; color: var(--qr-primary);">Chargement des données...</div>';
    
    modal.style.display = 'flex';
    setTimeout(() => {
        modal.classList.add('show');
    }, 10);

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
                container.innerHTML = '<div class="error" style="text-align: center; padding: 2rem; color: var(--qr-error); background: var(--qr-error-light); border-radius: var(--qr-radius);">❌ Erreur lors du chargement : ' + (response.data.message || 'Erreur inconnue') + '</div>';
            }
        },
        error: function(xhr, status, error) {
            container.innerHTML = '<div class="error" style="text-align: center; padding: 2rem; color: var(--qr-error); background: var(--qr-error-light); border-radius: var(--qr-radius);">❌ Erreur de connexion : ' + status + ' - ' + error + '</div>';
        }
    });
}

// Fermer les modals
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

// Rendre editParticipant disponible globalement
window.editParticipant = editParticipant;

// Gestionnaire pour le bouton de sauvegarde
document.addEventListener('click', function(e) {
    if (e.target.id === 'save-participant-btn') {
        const form = document.getElementById('edit-participant-form');
        if (form) {
            const formData = new FormData(form);
            formData.append('action', 'qr_kermesse_update_participant');
            formData.append('nonce', qr_kermesse_admin.nonce);
            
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
                        closeModal('edit-participant-modal');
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
        closeModal(e.target.id);
    }
});

// Gérer la touche Escape
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modals = document.querySelectorAll('.qr-modal.show');
        modals.forEach(modal => {
            closeModal(modal.id);
        });
    }
});

// Recherche en temps réel
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('participant-search');
    const tableRows = document.querySelectorAll('.participants-table tbody tr');
    
    if (searchInput && tableRows.length > 0) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase().trim();
            let visibleCount = 0;
            
            tableRows.forEach(function(row) {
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
            
            updateSelectAllState();
            updateBulkActionButtons();
        });
    }
});

// Gestion "Tout sélectionner"
document.addEventListener('DOMContentLoaded', function() {
    const selectAllCheckbox = document.getElementById('select-all');
    const participantCheckboxes = document.querySelectorAll('.participant-checkbox');
    
    if (selectAllCheckbox && participantCheckboxes.length > 0) {
        selectAllCheckbox.addEventListener('change', function() {
            const isChecked = this.checked;
            participantCheckboxes.forEach(function(checkbox) {
                const row = checkbox.closest('tr');
                if (row && row.style.display !== 'none') {
                    checkbox.checked = isChecked;
                }
            });
            updateBulkActionButtons();
        });
        
        participantCheckboxes.forEach(function(checkbox) {
            checkbox.addEventListener('change', function() {
                updateSelectAllState();
                updateBulkActionButtons();
            });
        });
        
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
        
        updateSelectAllState();
        updateBulkActionButtons();
    }
});

// Fonctions utilitaires
function getVisibleCheckboxes() {
    return Array.from(document.querySelectorAll('.participant-checkbox')).filter(cb => {
        const row = cb.closest('tr');
        return row && row.style.display !== 'none';
    });
}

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

function getSelectedParticipantIds() {
    return Array.from(document.querySelectorAll('.participant-checkbox:checked'))
        .filter(cb => {
            const row = cb.closest('tr');
            return row && row.style.display !== 'none';
        })
        .map(cb => cb.value);
}

// Actions en masse
document.addEventListener('DOMContentLoaded', function() {
    const delBtn = document.getElementById('bulk-delete-btn');
    if (delBtn) {
        delBtn.addEventListener('click', function() {
            const ids = getSelectedParticipantIds();
            if (ids.length === 0) return;
            if (!confirm('Supprimer ' + ids.length + ' participant(s) ?')) return;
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
    
    const welcomeBtn = document.getElementById('bulk-welcome-btn');
    if (welcomeBtn) {
        welcomeBtn.addEventListener('click', function() {
            const ids = getSelectedParticipantIds();
            if (ids.length === 0) {
                alert('Veuillez sélectionner au moins un participant.');
                return;
            }
            if (!confirm('Envoyer le mail d\'accueil à ' + ids.length + ' participant(s) sélectionné(s) ?')) return;
            const originalText = welcomeBtn.innerHTML;
            welcomeBtn.innerHTML = '⏳ Envoi en cours...';
            welcomeBtn.disabled = true;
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
    
    const reminderBtn = document.getElementById('bulk-reminder-btn');
    if (reminderBtn) {
        reminderBtn.addEventListener('click', function() {
            const ids = getSelectedParticipantIds();
            if (ids.length === 0) {
                alert('Veuillez sélectionner au moins un participant.');
                return;
            }
            if (!confirm('Envoyer le mail de rappel à ' + ids.length + ' participant(s) sélectionné(s) ?')) return;
            const originalText = reminderBtn.innerHTML;
            reminderBtn.innerHTML = '⏳ Envoi en cours...';
            reminderBtn.disabled = true;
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

    const exportPdfBtn = document.getElementById('bulk-export-pdf-btn');
    if (exportPdfBtn) {
        exportPdfBtn.addEventListener('click', function() {
            const ids = getSelectedParticipantIds();
            if (ids.length === 0) {
                alert('Veuillez sélectionner au moins un participant.');
                return;
            }
            if (!confirm('Exporter ' + ids.length + ' participant(s) sélectionné(s) en PDF ?')) return;
            const originalText = exportPdfBtn.innerHTML;
            exportPdfBtn.innerHTML = '⏳ Génération en cours...';
            exportPdfBtn.disabled = true;
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = ajaxurl;
            form.style.display = 'none';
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
            document.body.appendChild(form);
            form.submit();
            setTimeout(() => {
                document.body.removeChild(form);
                exportPdfBtn.innerHTML = originalText;
                exportPdfBtn.disabled = false;
            }, 1000);
        });
    }
});
</script>

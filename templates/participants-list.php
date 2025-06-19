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

qr_kermesse_admin_header(
    'Participants - ' . esc_html($event->name), 
    'dashicons-groups', 
    [
        ['url' => admin_url('admin.php?page=qr-kermesse-events'), 'text' => '← Retour aux événements'],
        ['url' => '#', 'text' => 'Ajouter un participant', 'class' => 'qr-add-participant']
    ]
);

$required_fields = ['email'];
if (class_exists('QR_Kermesse_Participants')) {
    $required_fields = QR_Kermesse_Participants::get_instance()->get_required_fields($event->id);
}
?>

<div class="qr-kermesse-stats-row">
    <div class="qr-kermesse-stat-card">
        <h3>Total</h3>
        <div class="stat-number"><?php echo isset($stats) ? $stats['total'] : count($participants ?? []); ?></div>
    </div>
    <div class="qr-kermesse-stat-card">
        <h3>Présents</h3>
        <div class="stat-number"><?php echo isset($stats) ? $stats['checked_in'] : 0; ?></div>
    </div>
    <div class="qr-kermesse-stat-card">
        <h3>En attente</h3>
        <div class="stat-number"><?php echo isset($stats) ? ($stats['total'] - $stats['checked_in']) : 0; ?></div>
    </div>
</div>

<div class="qr-kermesse-card">
    <div class="qr-kermesse-card-header">
        <h3>Actions rapides</h3>
    </div>
    <div class="qr-kermesse-actions-grid">
        <button class="qr-action-btn" onclick="showAddParticipantModal()">
            <span class="dashicons dashicons-plus"></span>
            Ajouter participant
        </button>
        <button class="qr-action-btn" onclick="showImportModal()">
            <span class="dashicons dashicons-upload"></span>
            Importer CSV
        </button>
        <button class="qr-action-btn" onclick="sendSelectedEmails()">
            <span class="dashicons dashicons-email"></span>
            Envoyer emails
        </button>
        <a href="<?php echo admin_url('admin.php?page=qr-kermesse-scanner&event_id=' . $event->id); ?>" class="qr-action-btn">
            <span class="dashicons dashicons-visibility"></span>
            Scanner QR
        </a>
    </div>
</div>

<div class="qr-kermesse-card">
    <div class="qr-kermesse-card-header">
        <h3>Liste des participants</h3>
        <div class="qr-search-box">
            <input type="text" id="participant-search" placeholder="Rechercher..." />
        </div>
    </div>
    
    <?php if (empty($participants)): ?>
        <div class="qr-empty-state">
            <span class="dashicons dashicons-groups"></span>
            <h3>Aucun participant</h3>
            <p>Commencez par ajouter des participants à cet événement.</p>
            <button class="qr-btn qr-btn-primary" onclick="showAddParticipantModal()">
                Ajouter le premier participant
            </button>
        </div>
    <?php else: ?>
        <div class="qr-table-container">
            <table class="qr-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="select-all"></th>
                        <th>Nom</th>
                        <th>Prénom</th>
                        <th>Email</th>
                        <th>Téléphone</th>
                        <th>Adresse</th>
                        <th>Ville</th>
                        <th>Statut</th>
                        <th>Invités</th>
                        <th>QR Code</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($participants as $participant): ?>
                    <tr data-participant-id="<?php echo $participant->id; ?>">
                        <td><input type="checkbox" class="participant-checkbox" value="<?php echo $participant->id; ?>"></td>
                        <td><strong><?php echo esc_html($participant->name); ?></strong></td>
                        <td><?php echo esc_html($participant->first_name ?: '-'); ?></td>
                        <td><?php echo esc_html($participant->email); ?></td>
                        <td><?php echo esc_html($participant->phone ?: '-'); ?></td>
                        <td><?php echo esc_html($participant->address ? (strlen($participant->address) > 30 ? substr($participant->address, 0, 30) . '...' : $participant->address) : '-'); ?></td>
                        <td><?php echo esc_html($participant->city ?: '-'); ?></td>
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
                        <td><?php echo $participant->guest_quota; ?></td>
                        <td>
                            <code class="qr-code-display"><?php echo esc_html($participant->qr_code); ?></code>
                        </td>
                        <td class="actions">
                            <button class="qr-btn-icon" onclick="editParticipant(<?php echo $participant->id; ?>)" title="Modifier">
                                <span class="dashicons dashicons-edit"></span>
                            </button>
                            <button class="qr-btn-icon" onclick="sendEmail(<?php echo $participant->id; ?>)" title="Envoyer email">
                                <span class="dashicons dashicons-email-alt"></span>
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

<!-- Modal d'ajout de participant -->
<div id="add-participant-modal" class="qr-modal" style="display: none;">
    <div class="qr-modal-content">
        <div class="qr-modal-header">
            <h3>Ajouter un participant</h3>
            <button class="qr-modal-close">&times;</button>
        </div>
        <form id="add-participant-form" class="qr-kermesse-ajax-form">
            <?php wp_nonce_field('qr_kermesse_admin', 'nonce'); ?>
            <input type="hidden" name="action" value="qr_kermesse_add_participant">
            <div class="qr-form-group">
                <label for="participant-name">Nom <?php if(in_array('name', $required_fields)) echo '*'; ?></label>
                <input type="text" id="participant-name" name="name" <?php if(in_array('name', $required_fields)) echo 'required'; ?>>
            </div>
            <div class="qr-form-group">
                <label for="participant-first-name">Prénom<?php if(in_array('first_name', $required_fields)) echo ' *'; ?></label>
                <input type="text" id="participant-first-name" name="first_name" <?php if(in_array('first_name', $required_fields)) echo 'required'; ?>>
            </div>
            <div class="qr-form-group">
                <label for="participant-email">Email *</label>
                <input type="email" id="participant-email" name="email" required>
            </div>
            <div class="qr-form-group">
                <label for="participant-phone">Téléphone<?php if(in_array('phone', $required_fields)) echo ' *'; ?></label>
                <input type="tel" id="participant-phone" name="phone" <?php if(in_array('phone', $required_fields)) echo 'required'; ?>>
            </div>
            <div class="qr-form-group">
                <label for="participant-address">Adresse<?php if(in_array('address', $required_fields)) echo ' *'; ?></label>
                <textarea id="participant-address" name="address" rows="2" <?php if(in_array('address', $required_fields)) echo 'required'; ?>></textarea>
            </div>
            <div class="qr-form-row">
                <div class="qr-form-group">
                    <label for="participant-postal-code">Code postal<?php if(in_array('postal_code', $required_fields)) echo ' *'; ?></label>
                    <input type="text" id="participant-postal-code" name="postal_code" <?php if(in_array('postal_code', $required_fields)) echo 'required'; ?>>
                </div>
                <div class="qr-form-group">
                    <label for="participant-city">Ville<?php if(in_array('city', $required_fields)) echo ' *'; ?></label>
                    <input type="text" id="participant-city" name="city" <?php if(in_array('city', $required_fields)) echo 'required'; ?>>
                </div>
            </div>
            <div class="qr-form-group">
                <label for="participant-quota">Quota d'invités</label>
                <input type="number" id="participant-quota" name="guest_quota" min="0" max="10" value="0">
            </div>
            <input type="hidden" name="event_id" value="<?php echo $event->id; ?>">
            <div class="qr-modal-footer">
                <button type="button" class="qr-btn qr-btn-secondary" onclick="closeModal('add-participant-modal')">Annuler</button>
                <button type="submit" class="qr-btn qr-btn-primary">Ajouter</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal d'import CSV -->
<div id="import-csv-modal" class="qr-modal" style="display: none;">
    <div class="qr-modal-content">
        <div class="qr-modal-header">
            <h3>Importer des participants (CSV)</h3>
            <button class="qr-modal-close">&times;</button>
        </div>
        <form id="import-csv-form" enctype="multipart/form-data">
            <div class="qr-form-group">
                <label for="csv-file">Fichier CSV *</label>
                <input type="file" id="csv-file" name="csv_file" accept=".csv" required>
                <small>Format attendu : Nom, Email, Téléphone, Quota invités</small>
            </div>
            <div class="qr-form-group">
                <a href="#" onclick="downloadTemplate()" class="qr-link">Télécharger un template CSV</a>
            </div>
            <input type="hidden" name="event_id" value="<?php echo $event->id; ?>">
            <div class="qr-modal-footer">
                <button type="button" class="qr-btn qr-btn-secondary" onclick="closeModal('import-csv-modal')">Annuler</button>
                <button type="submit" class="qr-btn qr-btn-primary">Importer</button>
            </div>
        </form>
    </div>
</div>

<script>
// Fonctions JavaScript pour les modals et actions
function showAddParticipantModal() {
    document.getElementById('add-participant-modal').style.display = 'flex';
}

function showImportModal() {
    document.getElementById('import-csv-modal').style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

// Fermer les modals en cliquant dehors
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('qr-modal')) {
        e.target.style.display = 'none';
    }
});

// Autres fonctions seront ajoutées via admin.js
</script>

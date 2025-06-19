<?php
/**
 * Template pour le formulaire d'événement
 */

if (!defined('ABSPATH')) {
    exit;
}

// Charger les helpers
require_once QR_KERMESSE_PATH . 'templates/admin-helpers.php';

// Variables disponibles : $action ('add' ou 'edit'), $event_id
$is_edit = ($action === 'edit' && !empty($event_id));
$event = null;
$required_fields = ['email']; // Par défaut, seul l'email est obligatoire

// Si mode édition, récupérer l'événement et ses paramètres
if ($is_edit && isset($this) && $this->database) {
    $event = $this->database->get_row(
        "SELECT * FROM {$this->database->get_table_name('events')} WHERE id = %d",
        [$event_id]
    );
    
    if (!$event) {
        echo '<div class="wrap"><h1>Erreur</h1><p>Événement non trouvé.</p></div>';
        return;
    }

    // Charger les champs requis pour l'événement
    $required_fields_setting = $this->database->get_var(
        "SELECT setting_value FROM {$this->database->get_table_name('event_settings')} WHERE event_id = %d AND setting_key = 'required_fields'",
        [$event_id]
    );
    if ($required_fields_setting) {
        $decoded_fields = json_decode($required_fields_setting, true);
        if (is_array($decoded_fields)) {
            $required_fields = $decoded_fields;
        }
    }
}

$page_title = $is_edit ? 'Modifier l\'événement' : 'Créer un événement';

qr_kermesse_admin_header($page_title, 'dashicons-calendar-alt', [
    ['url' => admin_url('admin.php?page=qr-kermesse-events'), 'text' => '← Retour aux événements']
]);
?>

<div class="qr-kermesse-card">
    <div class="qr-kermesse-card-header">
        <h2><?php echo $is_edit ? 'Modifier l\'événement' : 'Créer un nouvel événement'; ?></h2>
    </div>
    
    <form method="post" id="event-form" class="qr-kermesse-form">
        
        <div class="qr-form-row single">
            <div class="qr-form-group">
                <label for="event-name">Nom de l'événement *</label>
                <input type="text" id="event-name" name="name" value="<?php echo $event ? esc_attr($event->name) : ''; ?>" required maxlength="255" placeholder="Ex: Kermesse de l'école 2025">
            </div>
        </div>
        
        <div class="qr-form-row single">
            <div class="qr-form-group">
                <label for="event-description">Description</label>
                <textarea id="event-description" name="description" rows="4" maxlength="1000" placeholder="Décrivez votre événement..."><?php echo $event ? esc_textarea($event->description) : ''; ?></textarea>
                <small>Décrivez votre événement pour informer les participants (optionnel)</small>
            </div>
        </div>
        
        <div class="qr-form-row">
            <div class="qr-form-group">
                <label for="event-date-start">Date de début *</label>
                <input type="datetime-local" id="event-date-start" name="date_start" 
                       value="<?php echo $event ? date('Y-m-d\TH:i', strtotime($event->date_start)) : date('Y-m-d\T09:00'); ?>" 
                       required>
                <small>📅 Format : JJ/MM/AAAA HH:MM (24h)</small>
            </div>
            <div class="qr-form-group">
                <label for="event-date-end">Date de fin *</label>
                <input type="datetime-local" id="event-date-end" name="date_end" 
                       value="<?php echo $event ? date('Y-m-d\TH:i', strtotime($event->date_end)) : date('Y-m-d\T18:00'); ?>" 
                       required>
                <small>📅 Format : JJ/MM/AAAA HH:MM (24h)</small>
            </div>
        </div>
        
        <div class="qr-form-row">
            <div class="qr-form-group">
                <label for="event-location">Lieu de l'événement</label>
                <input type="text" id="event-location" name="location" value="<?php echo $event ? esc_attr($event->location) : ''; ?>" maxlength="255" placeholder="Ex: École primaire, Salle des fêtes...">
                <small>Indiquez où se déroule l'événement</small>
            </div>
            <div class="qr-form-group">
                <label for="event-status">Statut de l'événement</label>
                <select id="event-status" name="status">
                    <option value="draft" <?php echo ($event && $event->status === 'draft') ? 'selected' : ''; ?>>📝 Brouillon</option>
                    <option value="active" <?php echo ($event && $event->status === 'active') ? 'selected' : ''; ?>>✅ Actif</option>
                    <option value="ended" <?php echo ($event && $event->status === 'ended') ? 'selected' : ''; ?>>🏁 Terminé</option>
                    <option value="cancelled" <?php echo ($event && $event->status === 'cancelled') ? 'selected' : ''; ?>>❌ Annulé</option>
                </select>
                <small>Les participants ne peuvent s'inscrire qu'aux événements actifs</small>
            </div>
        </div>
        
        <div class="qr-form-section">
            <h3>🎫 Configuration des invités</h3>
            
            <div class="qr-form-row single">
                <div class="qr-form-group-checkbox">
                    <input type="checkbox" id="allow-guests" name="allow_guests" value="1" 
                           <?php echo ($event && $event->allow_guests) ? 'checked' : ''; ?>>
                    <label for="allow-guests">Autoriser les participants à amener des invités</label>
                </div>
                <small>Si activé, les participants pourront préciser combien d'invités ils amènent</small>
            </div>
            
            <div class="qr-form-row" id="guest-options" style="<?php echo (!$event || !$event->allow_guests) ? 'display: none;' : ''; ?>">
                <div class="qr-form-group">
                    <label for="default-guest-quota">Quota d'invités par défaut</label>
                    <input type="number" id="default-guest-quota" name="default_guest_quota" 
                           value="<?php echo $event ? $event->default_guest_quota : '2'; ?>" 
                           min="0" max="20">
                    <small>Nombre d'invités autorisés par participant (défaut: 2)</small>
                </div>
                <div class="qr-form-group">
                    <div class="qr-form-group-checkbox">
                        <input type="checkbox" id="require-approval" name="require_approval" value="1" 
                               <?php echo ($event && $event->require_approval) ? 'checked' : ''; ?>>
                        <label for="require-approval">Validation manuelle des demandes de quota</label>
                    </div>
                    <small>Si activé, vous devrez approuver les demandes de modification de quota</small>
                </div>
            </div>
        </div>
        
        <div class="qr-form-section">
            <h3>⚙️ Champs obligatoires pour les participants</h3>
            <div class="qr-form-row">
                <div class="qr-form-group">
                    <label><input type="checkbox" name="required_fields[]" value="email" checked disabled> Email (toujours obligatoire)</label>
                </div>
                <div class="qr-form-group">
                    <label><input type="checkbox" name="required_fields[]" value="name" <?php echo in_array('name', $required_fields) ? 'checked' : ''; ?>> Nom</label>
                </div>
                <div class="qr-form-group">
                    <label><input type="checkbox" name="required_fields[]" value="first_name" <?php echo in_array('first_name', $required_fields) ? 'checked' : ''; ?>> Prénom</label>
                </div>
                <div class="qr-form-group">
                    <label><input type="checkbox" name="required_fields[]" value="phone" <?php echo in_array('phone', $required_fields) ? 'checked' : ''; ?>> Téléphone</label>
                </div>
                <div class="qr-form-group">
                    <label><input type="checkbox" name="required_fields[]" value="address" <?php echo in_array('address', $required_fields) ? 'checked' : ''; ?>> Adresse</label>
                </div>
                <div class="qr-form-group">
                    <label><input type="checkbox" name="required_fields[]" value="postal_code" <?php echo in_array('postal_code', $required_fields) ? 'checked' : ''; ?>> Code postal</label>
                </div>
                <div class="qr-form-group">
                    <label><input type="checkbox" name="required_fields[]" value="city" <?php echo in_array('city', $required_fields) ? 'checked' : ''; ?>> Ville</label>
                </div>
            </div>
            <small>Choisissez les champs qui seront obligatoires lors de l'inscription des participants à cet événement.</small>
        </div>
        
        <?php if ($is_edit): ?>
            <input type="hidden" name="event_id" value="<?php echo $event->id; ?>">
        <?php endif; ?>
        
        <?php wp_nonce_field('save_event', 'qr_kermesse_nonce'); ?>
        
        <div class="qr-form-actions">
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events'); ?>" class="qr-btn qr-btn-secondary">
                Annuler
            </a>
            <button type="submit" class="qr-btn qr-btn-primary">
                <?php echo $is_edit ? 'Mettre à jour' : 'Créer l\'événement'; ?>
            </button>
        </div>
    </form>
</div>

<script>
jQuery(document).ready(function($) {
    // Fonction pour combiner date et heure
    function combineDatetime(dateValue, timeValue) {
        if (!dateValue || !timeValue) return '';
        return dateValue + ' ' + timeValue + ':00';
    }
    
    // Fonction pour afficher une date en français
    function formatDateFR(dateString, timeString) {
        if (!dateString || !timeString) return '';
        
        const combinedDateTime = dateString + 'T' + timeString;
        const date = new Date(combinedDateTime);
        
        return date.toLocaleDateString('fr-FR', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    }
    
    // Mettre à jour les champs cachés et l'aperçu
    function updateCombinedFields() {
        const startDate = $('#event-date-start').val();
        const startTime = $('#event-time-start').val();
        const endDate = $('#event-date-end').val();
        const endTime = $('#event-time-end').val();
        
        // Mettre à jour les champs cachés
        $('#combined-date-start').val(combineDatetime(startDate, startTime));
        $('#combined-date-end').val(combineDatetime(endDate, endTime));
        
        // Afficher l'aperçu en français
        if (startDate && startTime) {
            const preview = formatDateFR(startDate, startTime);
            $('#event-date-start').closest('.qr-form-group').find('.date-preview').remove();
            $('#event-time-start').after(`<div class="date-preview">📅 ${preview}</div>`);
        }
        
        if (endDate && endTime) {
            const preview = formatDateFR(endDate, endTime);
            $('#event-date-end').closest('.qr-form-group').find('.date-preview').remove();
            $('#event-time-end').after(`<div class="date-preview">📅 ${preview}</div>`);
        }
    }
    
    // Mettre à jour à chaque changement
    $('#event-date-start, #event-time-start, #event-date-end, #event-time-end').on('change', function() {
        updateCombinedFields();
        validateDates();
    });
    
    // Validation des dates
    function validateDates() {
        const startDate = $('#event-date-start').val();
        const startTime = $('#event-time-start').val();
        const endDate = $('#event-date-end').val();
        const endTime = $('#event-time-end').val();
        
        if (startDate && startTime && endDate && endTime) {
            const startDateTime = new Date(startDate + 'T' + startTime);
            const endDateTime = new Date(endDate + 'T' + endTime);
            
            // Supprimer les anciens messages d'erreur
            $('.date-error').remove();
            $('.qr-datetime-wrapper input').css('border-color', '#e0e0e0');
            
            if (endDateTime <= startDateTime) {
                // Ajouter l'erreur au champ de fin
                $('#event-time-end').after('<div class="date-error">⚠️ La date et heure de fin doivent être après le début</div>');
                $('.qr-datetime-wrapper input').css('border-color', '#d63638');
                return false;
            }
            
            // Vérifier si l'événement est dans le passé
            const now = new Date();
            if (startDateTime < now) {
                $('#event-time-start').after('<div class="date-error">⚠️ L\'événement ne peut pas commencer dans le passé</div>');
                $('.qr-datetime-wrapper input').css('border-color', '#d63638');
                return false;
            }
        }
        
        return true;
    }
    
    // Suggestions intelligentes
    $('#event-date-start, #event-time-start').on('change', function() {
        const startDate = $('#event-date-start').val();
        const startTime = $('#event-time-start').val();
        const currentEndDate = $('#event-date-end').val();
        const currentEndTime = $('#event-time-end').val();
        
        if (startDate && startTime) {
            const startDateTime = new Date(startDate + 'T' + startTime);
            const currentEndDateTime = currentEndDate && currentEndTime ? 
                new Date(currentEndDate + 'T' + currentEndTime) : null;
            
            // Si pas de date de fin ou si elle est incorrecte, suggérer
            if (!currentEndDateTime || currentEndDateTime <= startDateTime) {
                const suggestedEnd = new Date(startDateTime);
                
                // Si l'événement commence le matin (avant 14h), finir le soir même
                if (startDateTime.getHours() < 14) {
                    suggestedEnd.setHours(18, 0);
                } else {
                    // Sinon, finir le lendemain à 18h
                    suggestedEnd.setDate(suggestedEnd.getDate() + 1);
                    suggestedEnd.setHours(18, 0);
                }
                
                $('#event-date-end').val(suggestedEnd.toISOString().split('T')[0]);
                $('#event-time-end').val('18:00');
                
                updateCombinedFields();
            }
        }
    });
    
    // Gestion de l'affichage des options d'invités
    $('#allow-guests').on('change', function() {
        if ($(this).is(':checked')) {
            $('#guest-options').slideDown(300);
        } else {
            $('#guest-options').slideUp(300);
        }
    });
    
    // Soumission du formulaire avec validation et AJAX pour debug
    $('#event-form').on('submit', function(e) {
        e.preventDefault(); // Empêcher la soumission classique

        // Validations (comme avant)
        if (!validateDates() || !$('#event-name').val().trim()) {
            alert('Veuillez corriger les erreurs avant de soumettre.');
            return;
        }

        const $submitBtn = $(this).find('button[type="submit"]');
        const originalText = $submitBtn.html();
        $submitBtn.prop('disabled', true).html('💾 Enregistrement...');

        var formData = $(this).serialize();
        console.log('Données envoyées:', formData);

        // Ajout d'une action pour l'AJAX
        formData += '&action=save_event_ajax';

        $.ajax({
            type: 'POST',
            url: ajaxurl, // URL ajax de WordPress
            data: formData,
            success: function(response) {
                console.log('Réponse AJAX:', response);
                if (response.success) {
                    window.location.href = response.data.redirect_url;
                } else {
                    alert('Erreur: ' + response.data.message);
                    $submitBtn.prop('disabled', false).html(originalText);
                }
            },
            error: function(jqXHR, textStatus, errorThrown) {
                console.error('Erreur AJAX:', textStatus, errorThrown);
                console.log(jqXHR.responseText);
                alert('Une erreur technique est survenue. Vérifiez la console.');
                $submitBtn.prop('disabled', false).html(originalText);
            }
        });
    });
    
    // Animation sur focus des champs
    $('.qr-form-group input, .qr-form-group textarea, .qr-form-group select').on('focus', function() {
        $(this).closest('.qr-form-group').addClass('focused');
    }).on('blur', function() {
        $(this).closest('.qr-form-group').removeClass('focused');
    });
    
    // Initialisation
    updateCombinedFields();
});
</script>

<style>
/* Améliorations visuelles pour le formulaire */
.qr-form-group.focused label {
    color: #0073aa;
    transform: translateY(-2px);
    transition: all 0.3s ease;
}

.qr-datetime-wrapper {
    display: flex;
    gap: 10px;
}

.qr-datetime-wrapper input[type="date"],
.qr-datetime-wrapper input[type="time"] {
    flex: 1;
}

.qr-datetime-wrapper input[type="time"] {
    flex: 0 0 120px;
}

.date-preview {
    display: block;
    margin-top: 5px;
    font-style: italic;
    padding: 8px 12px;
    background: #e8f4f8;
    border-radius: 4px;
    border-left: 3px solid #0073aa;
}

.date-error {
    display: block;
    margin-top: 5px;
    animation: shake 0.5s ease-in-out;
    padding: 8px 12px;
    background: #ffeaea;
    border-radius: 4px;
    border-left: 3px solid #d63638;
}

@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-5px); }
    75% { transform: translateX(5px); }
}

/* Styles pour les placeholders */
.qr-form-group input::placeholder,
.qr-form-group textarea::placeholder {
    color: #999;
    font-style: italic;
}

/* Amélioration des checkboxes */
.qr-form-group-checkbox {
    padding: 15px;
    background: #f8f9fa;
    border-radius: 6px;
    border: 1px solid #e9ecef;
    transition: all 0.3s ease;
}

.qr-form-group-checkbox:hover {
    background: #e9ecef;
}

.qr-form-group-checkbox input[type="checkbox"] {
    transform: scale(1.2);
    margin-right: 10px;
}

/* Animation pour les sections qui apparaissent */
#guest-options {
    overflow: hidden;
}

/* Amélioration des champs date/time */
.qr-datetime-wrapper input[type="date"]::-webkit-calendar-picker-indicator,
.qr-datetime-wrapper input[type="time"]::-webkit-calendar-picker-indicator {
    background: #0073aa;
    border-radius: 3px;
    padding: 2px;
    cursor: pointer;
}
</style>

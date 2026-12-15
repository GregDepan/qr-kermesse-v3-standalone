<?php
/**
 * Template du formulaire d'événement (refonte 3.0.40)
 * Sections : Général · Dates · Invités & quotas · Inscription des parents ·
 *            Reprise des participants (création) · Champs obligatoires
 */

if (!defined('ABSPATH')) {
    exit;
}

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

// Événements source pour la reprise (création uniquement)
$copy_source_events = [];
if (!$is_edit && isset($this) && $this->database) {
    $copy_source_events = $this->database->get_results(
        "SELECT id, name, date_start FROM {$this->database->get_table_name('events')} ORDER BY id DESC LIMIT 100"
    );
}

$page_title = $is_edit ? 'Modifier l\'événement' : 'Créer un événement';
?>

<div class="wrap qr-kermesse-admin">
    <div class="qr-kermesse-page-header">
        <div class="qr-kermesse-page-title">
            <h1>
                <span class="dashicons dashicons-calendar-alt"></span>
                <?php echo $page_title; ?>
            </h1>
            <p class="qr-kermesse-page-subtitle">
                <?php echo $is_edit
                    ? 'Modifiez les informations de votre événement'
                    : 'Créez un nouvel événement pour vos participants'; ?>
            </p>
        </div>
        <div class="qr-kermesse-page-actions">
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events'); ?>" class="qr-kermesse-btn qr-kermesse-btn-secondary">
                <span class="dashicons dashicons-arrow-left-alt"></span>
                Retour aux événements
            </a>
        </div>
    </div>

    <form method="post" id="event-form" class="qr-kermesse-event-form">

        <!-- Section 1 : Informations générales -->
        <div class="qr-kermesse-form-section">
            <div class="qr-kermesse-section-header">
                <h2><span class="dashicons dashicons-info"></span> Informations générales</h2>
                <p>Les informations de base affichées sur les emails et les pages d'inscription</p>
            </div>
            <div class="qr-kermesse-form-grid">
                <div class="qr-kermesse-form-group qr-kermesse-col-full">
                    <label for="event-name" class="qr-kermesse-label">
                        <span class="qr-kermesse-label-text">Nom de l'événement</span>
                        <span class="qr-kermesse-required">*</span>
                    </label>
                    <input type="text"
                           id="event-name"
                           name="name"
                           class="qr-kermesse-input"
                           value="<?php echo $event ? esc_attr($event->name) : ''; ?>"
                           maxlength="255"
                           placeholder="Ex: Kermesse de l'école 2027">
                    <span class="qr-kermesse-help-text">Donnez un nom clair et descriptif à votre événement</span>
                </div>

                <div class="qr-kermesse-form-group qr-kermesse-col-full">
                    <label for="event-description" class="qr-kermesse-label">
                        <span class="qr-kermesse-label-text">Description</span>
                    </label>
                    <textarea id="event-description"
                              name="description"
                              class="qr-kermesse-textarea"
                              rows="4"
                              maxlength="1000"
                              placeholder="Décrivez votre événement pour informer les participants..."><?php echo $event ? esc_textarea($event->description) : ''; ?></textarea>
                    <span class="qr-kermesse-help-text">Apparaît sur les emails et pages d'inscription (optionnel)</span>
                </div>

                <div class="qr-kermesse-form-group qr-kermesse-col-full">
                    <label for="event-location" class="qr-kermesse-label">
                        <span class="qr-kermesse-label-text">Lieu de l'événement</span>
                    </label>
                    <input type="text"
                           id="event-location"
                           name="location"
                           class="qr-kermesse-input"
                           value="<?php echo $event ? esc_attr($event->location) : ''; ?>"
                           maxlength="255"
                           placeholder="Ex: École primaire, Salle des fêtes...">
                    <span class="qr-kermesse-help-text">Où se déroule l'événement</span>
                </div>

                <div class="qr-kermesse-form-group">
                    <label for="event-status" class="qr-kermesse-label">
                        <span class="qr-kermesse-label-text">Statut de l'événement</span>
                    </label>
                    <select id="event-status" name="status" class="qr-kermesse-select">
                        <option value="draft" <?php echo ($event && $event->status === 'draft') ? 'selected' : ''; ?>>📝 Brouillon</option>
                        <option value="active" <?php echo ($event && $event->status === 'active') ? 'selected' : ''; ?>>✅ Actif</option>
                        <option value="ended" <?php echo ($event && $event->status === 'ended') ? 'selected' : ''; ?>>🏁 Terminé</option>
                        <option value="cancelled" <?php echo ($event && $event->status === 'cancelled') ? 'selected' : ''; ?>>❌ Annulé</option>
                    </select>
                    <span class="qr-kermesse-help-text">Seuls les événements actifs acceptent les inscriptions</span>
                </div>
            </div>
        </div>

        <!-- Section 2 : Dates et horaires -->
        <div class="qr-kermesse-form-section">
            <div class="qr-kermesse-section-header">
                <h2><span class="dashicons dashicons-clock"></span> Dates et horaires</h2>
                <p>La période de l'événement</p>
            </div>
            <div class="qr-kermesse-form-grid">
                <div class="qr-kermesse-form-group">
                    <label for="event-date-start" class="qr-kermesse-label">
                        <span class="qr-kermesse-label-text">Date et heure de début</span>
                        <span class="qr-kermesse-required">*</span>
                    </label>
                    <input type="datetime-local"
                           id="event-date-start"
                           name="date_start"
                           class="qr-kermesse-input"
                           value="<?php echo $event ? date('Y-m-d\TH:i', strtotime($event->date_start)) : date('Y-m-d\T09:00'); ?>">
                    <div id="start-date-preview" class="qr-kermesse-date-preview" style="display: none;"></div>
                </div>

                <div class="qr-kermesse-form-group">
                    <label for="event-date-end" class="qr-kermesse-label">
                        <span class="qr-kermesse-label-text">Date et heure de fin</span>
                        <span class="qr-kermesse-required">*</span>
                    </label>
                    <input type="datetime-local"
                           id="event-date-end"
                           name="date_end"
                           class="qr-kermesse-input"
                           value="<?php echo $event ? date('Y-m-d\TH:i', strtotime($event->date_end)) : date('Y-m-d\T18:00'); ?>">
                    <div id="end-date-preview" class="qr-kermesse-date-preview" style="display: none;"></div>
                </div>

                <div class="qr-kermesse-form-group qr-kermesse-col-full">
                    <div id="duration-info" class="qr-kermesse-duration-info" style="display: none;">
                        <span class="dashicons dashicons-clock"></span>
                        <span id="duration-text"></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 3 : Invités et quotas -->
        <div class="qr-kermesse-form-section">
            <div class="qr-kermesse-section-header">
                <h2><span class="dashicons dashicons-tickets"></span> Invités et quotas</h2>
                <p>Les participants peuvent-ils amener des invités, et dans quelle limite ?</p>
            </div>
            <div class="qr-kermesse-form-grid">
                <div class="qr-kermesse-form-group qr-kermesse-col-full">
                    <div class="qr-kermesse-toggle-group">
                        <label class="qr-kermesse-toggle">
                            <input type="checkbox"
                                   id="allow-guests"
                                   name="allow_guests"
                                   value="1"
                                   <?php echo ($event && $event->allow_guests) ? 'checked' : ''; ?>>
                            <span class="qr-kermesse-toggle-slider"></span>
                        </label>
                        <div class="qr-kermesse-toggle-content">
                            <span class="qr-kermesse-toggle-title">Autoriser les participants à amener des invités</span>
                            <span class="qr-kermesse-toggle-description">Les participants précisent combien d'invités ils amènent</span>
                        </div>
                    </div>
                </div>

                <div class="qr-kermesse-guest-options" id="guest-options" style="<?php echo (!$event || !$event->allow_guests) ? 'display: none;' : ''; ?>">
                    <div class="qr-kermesse-form-group">
                        <label for="default-guest-quota" class="qr-kermesse-label">
                            <span class="qr-kermesse-label-text">Quota d'invités par défaut</span>
                        </label>
                        <input type="number"
                               id="default-guest-quota"
                               name="default_guest_quota"
                               class="qr-kermesse-input"
                               value="<?php echo $event ? (int) $event->default_guest_quota : 2; ?>"
                               min="0"
                               max="20">
                        <span class="qr-kermesse-help-text">Nombre d'invités autorisés par participant par défaut</span>
                    </div>

                    <div class="qr-kermesse-form-group">
                        <div class="qr-kermesse-toggle-group">
                            <label class="qr-kermesse-toggle">
                                <input type="checkbox"
                                       id="require-approval"
                                       name="require_approval"
                                       value="1"
                                       <?php echo ($event && $event->require_approval) ? 'checked' : ''; ?>>
                                <span class="qr-kermesse-toggle-slider"></span>
                            </label>
                            <div class="qr-kermesse-toggle-content">
                                <span class="qr-kermesse-toggle-title">Validation manuelle des demandes de quota</span>
                                <span class="qr-kermesse-toggle-description">Vous devez approuver les demandes de modification de quota</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 4 : Inscription des parents -->
        <div class="qr-kermesse-form-section">
            <div class="qr-kermesse-section-header">
                <h2><span class="dashicons dashicons-email-alt"></span> Inscription des parents</h2>
                <p>Les parents s'inscrivent eux-mêmes via un code d'invitation distribué par l'école</p>
            </div>
            <div class="qr-kermesse-form-grid">
                <div class="qr-kermesse-form-group qr-kermesse-col-full">
                    <div class="qr-kermesse-toggle-group">
                        <label class="qr-kermesse-toggle">
                            <input type="checkbox"
                                   id="auto-inscription"
                                   name="auto_inscription"
                                   value="1"
                                   <?php echo ($event && !empty($event->auto_inscription)) ? 'checked' : ''; ?>>
                            <span class="qr-kermesse-toggle-slider"></span>
                        </label>
                        <div class="qr-kermesse-toggle-content">
                            <span class="qr-kermesse-toggle-title">Activer l'auto-inscription par code d'invitation</span>
                            <span class="qr-kermesse-toggle-description">Les parents s'inscrivent via une adresse du type ?inscription_kermesse=CODE. Aucun code ne fonctionne tant que cette case n'est pas cochée.</span>
                        </div>
                    </div>
                </div>

                <div id="auto-inscription-options" style="<?php echo ($event && !empty($event->auto_inscription)) ? '' : 'display:none;'; ?>">
                    <div class="qr-kermesse-form-grid">
                        <div class="qr-kermesse-form-group qr-kermesse-col-full">
                            <label for="inscription-mode" class="qr-kermesse-label">
                                <span class="qr-kermesse-label-text">Type de formulaire d'inscription</span>
                            </label>
                            <select id="inscription-mode" name="inscription_mode" class="qr-kermesse-input">
                                <option value="family" <?php echo ($event && !empty($event->inscription_mode) && $event->inscription_mode === 'simple') ? '' : 'selected'; ?>>Dossier famille (adulte + conjoint + enfants, avec votre validation)</option>
                                <option value="simple" <?php echo ($event && !empty($event->inscription_mode) && $event->inscription_mode === 'simple') ? 'selected' : ''; ?>>Enfant simple (1 enfant par inscription, sans validation)</option>
                            </select>
                            <p class="description">Détermine le formulaire que voient les parents sur le lien d'inscription.</p>
                        </div>

                        <div class="qr-kermesse-form-group qr-kermesse-col-full">
                            <div class="qr-kermesse-toggle-group">
                                <label class="qr-kermesse-toggle">
                                    <input type="checkbox"
                                           id="family-guests-enabled"
                                           name="family_guests_enabled"
                                           value="1"
                                           <?php echo ($event && !empty($event->family_guests_enabled)) ? 'checked' : ''; ?>>
                                    <span class="qr-kermesse-toggle-slider"></span>
                                </label>
                                <div class="qr-kermesse-toggle-content">
                                    <span class="qr-kermesse-toggle-title">Autoriser les invités supplémentaires dans le dossier famille (grands-parents, proches…)</span>
                                    <span class="qr-kermesse-toggle-description">Les familles peuvent déclarer des invités nommés ; l'adulte 1 se porte garant.</span>
                                </div>
                            </div>
                        </div>

                        <div class="qr-kermesse-form-group qr-kermesse-col-full">
                            <label for="inscription-deadline" class="qr-kermesse-label">
                                <span class="qr-kermesse-label-text">Date limite d'inscription (optionnel)</span>
                            </label>
                            <input type="datetime-local"
                                   id="inscription-deadline"
                                   name="inscription_deadline"
                                   class="qr-kermesse-input"
                                   value="<?php echo esc_attr($event && !empty($event->inscription_deadline) ? date('Y-m-d\TH:i', strtotime($event->inscription_deadline)) : ''); ?>">
                            <span class="qr-kermesse-help-text">Après cette date, les inscriptions par code sont refusées</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 5 : Reprise des participants (création uniquement) -->
        <?php if (!$is_edit): ?>
        <div class="qr-kermesse-form-section">
            <div class="qr-kermesse-section-header">
                <h2><span class="dashicons dashicons-download"></span> Reprise des participants <span style="background:#f0f6fc;color:#2271b1;font-size:0.6em;padding:2px 8px;border-radius:4px;vertical-align:middle;">optionnel</span></h2>
                <p>Réutilisez la liste des inscrits d'un événement précédent (ex. même familles l'année suivante)</p>
            </div>
            <div class="qr-kermesse-form-grid">
                <div class="qr-kermesse-form-group qr-kermesse-col-full">
                    <label for="source_event_id" class="qr-kermesse-label">
                        <span class="qr-kermesse-label-text">Événement source</span>
                    </label>
                    <select name="source_event_id" id="source_event_id" class="qr-kermesse-select">
                        <option value="0">— Non : démarrer avec une liste vide —</option>
                        <?php foreach ($copy_source_events as $pe): ?>
                            <option value="<?php echo esc_attr($pe->id); ?>">
                                #<?php echo esc_html($pe->id); ?> — <?php echo esc_html($pe->name); ?><?php echo !empty($pe->date_start) ? ' (' . esc_html(mysql2date('d/m/Y', $pe->date_start)) . ')' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="qr-kermesse-help-text">Copie les inscrits de l'événement choisi dans le nouvel événement : mêmes personnes et quotas, dossiers famille (enfants, invités), <strong>nouveaux QR codes</strong>, emails de QR à renvoyer. L'inscription du nouvel événement reste ouverte.</span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Section 6 : Champs obligatoires -->
        <div class="qr-kermesse-form-section">
            <div class="qr-kermesse-section-header">
                <h2><span class="dashicons dashicons-admin-users"></span> Champs obligatoires pour les participants</h2>
                <p>Les informations que les participants devront obligatoirement renseigner lors de leur inscription</p>
            </div>

            <div class="qr-kermesse-required-fields">
                <!-- Email (toujours obligatoire) -->
                <div class="qr-kermesse-field-card qr-kermesse-field-required">
                    <div class="qr-kermesse-field-icon">
                        <span class="dashicons dashicons-email-alt"></span>
                    </div>
                    <div class="qr-kermesse-field-info">
                        <div class="qr-kermesse-field-title">Email</div>
                        <div class="qr-kermesse-field-description">Adresse email du participant</div>
                    </div>
                    <div class="qr-kermesse-field-status">
                        <span class="qr-kermesse-badge qr-kermesse-badge-required">Obligatoire</span>
                        <input type="hidden" name="required_fields[]" value="email">
                    </div>
                </div>

                <?php
                $optional_fields = [
                    'name'       => ['id-alt',        'Nom de famille', 'Nom de famille du participant'],
                    'first_name' => ['businessman',   'Prénom',         'Prénom du participant'],
                    'phone'      => ['phone',         'Téléphone',      'Numéro de téléphone de contact'],
                    'address'    => ['location-alt',  'Adresse',        'Adresse postale complète'],
                    'postal_code'=> ['admin-post',    'Code postal',    'Code postal de résidence'],
                    'city'       => ['building',      'Ville',          'Ville de résidence'],
                ];
                foreach ($optional_fields as $fkey => $fdef): ?>
                <div class="qr-kermesse-field-card <?php echo in_array($fkey, $required_fields) ? 'qr-kermesse-field-active' : ''; ?>">
                    <div class="qr-kermesse-field-icon">
                        <span class="dashicons dashicons-<?php echo esc_attr($fdef[0]); ?>"></span>
                    </div>
                    <div class="qr-kermesse-field-info">
                        <div class="qr-kermesse-field-title"><?php echo esc_html($fdef[1]); ?></div>
                        <div class="qr-kermesse-field-description"><?php echo esc_html($fdef[2]); ?></div>
                    </div>
                    <div class="qr-kermesse-field-toggle">
                        <label class="qr-kermesse-switch">
                            <input type="checkbox" name="required_fields[]" value="<?php echo esc_attr($fkey); ?>" <?php echo in_array($fkey, $required_fields) ? 'checked' : ''; ?>>
                            <span class="qr-kermesse-switch-slider"></span>
                        </label>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="qr-kermesse-fields-summary">
                <div class="qr-kermesse-summary-icon">
                    <span class="dashicons dashicons-info"></span>
                </div>
                <div class="qr-kermesse-summary-text">
                    <strong>Astuce :</strong> plus vous demandez d'informations, plus le processus d'inscription est long.
                    Ne demandez que l'essentiel pour votre événement.
                </div>
            </div>
        </div>

        <!-- Champs cachés -->
        <?php if ($is_edit): ?>
            <input type="hidden" name="event_id" value="<?php echo (int) $event->id; ?>">
        <?php endif; ?>
        <input type="hidden" name="submission_id" value="<?php echo uniqid('submit_', true); ?>">
        <?php wp_nonce_field('save_event', 'qr_kermesse_nonce'); ?>

        <!-- Actions -->
        <div class="qr-kermesse-form-actions">
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events'); ?>" class="qr-kermesse-btn qr-kermesse-btn-secondary qr-kermesse-btn-large">
                <span class="dashicons dashicons-arrow-left-alt"></span>
                Annuler
            </a>
            <button type="submit" class="qr-kermesse-btn qr-kermesse-btn-primary qr-kermesse-btn-large">
                <span class="dashicons dashicons-saved"></span>
                <?php echo $is_edit ? 'Mettre à jour l\'événement' : 'Créer l\'événement'; ?>
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const showError = (input, message) => {
        input.classList.add('qr-kermesse-input-error');
        document.querySelectorAll('.qr-kermesse-error-message').forEach(el => el.remove());
        const errorDiv = document.createElement('div');
        errorDiv.className = 'qr-kermesse-error-message';
        errorDiv.textContent = message;
        input.parentNode.appendChild(errorDiv);
    };

    // ----- Dates : prévisualisation, durée, validation -----
    const startDate = document.getElementById('event-date-start');
    const endDate = document.getElementById('event-date-end');
    const startPreview = document.getElementById('start-date-preview');
    const endPreview = document.getElementById('end-date-preview');
    const durationInfo = document.getElementById('duration-info');
    const durationText = document.getElementById('duration-text');

    function formatDatePreview(dateString) {
        if (!dateString) return '';
        return new Date(dateString).toLocaleDateString('fr-FR', {
            weekday: 'long', year: 'numeric', month: 'long',
            day: 'numeric', hour: '2-digit', minute: '2-digit'
        });
    }

    function calculateDuration(start, end) {
        if (!start || !end) return '';
        const diffMs = new Date(end) - new Date(start);
        if (diffMs <= 0) return '';
        const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));
        const diffHours = Math.floor((diffMs % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
        const diffMinutes = Math.floor((diffMs % (1000 * 60 * 60)) / (1000 * 60));
        let duration = '';
        if (diffDays > 0) duration += `${diffDays} jour${diffDays > 1 ? 's' : ''} `;
        if (diffHours > 0) duration += `${diffHours} heure${diffHours > 1 ? 's' : ''} `;
        if (diffMinutes > 0 && diffDays === 0) duration += `${diffMinutes} minute${diffMinutes > 1 ? 's' : ''}`;
        return duration.trim();
    }

    function updateDatePreviews() {
        if (startDate.value && startPreview) {
            startPreview.textContent = `📅 ${formatDatePreview(startDate.value)}`;
            startPreview.style.display = 'block';
        } else if (startPreview) {
            startPreview.style.display = 'none';
        }
        if (endDate.value && endPreview) {
            endPreview.textContent = `🏁 ${formatDatePreview(endDate.value)}`;
            endPreview.style.display = 'block';
        } else if (endPreview) {
            endPreview.style.display = 'none';
        }
        if (startDate.value && endDate.value && durationInfo && durationText) {
            const duration = calculateDuration(startDate.value, endDate.value);
            durationText.textContent = `Durée de l'événement : ${duration}`;
            durationInfo.style.display = duration ? 'flex' : 'none';
        } else if (durationInfo) {
            durationInfo.style.display = 'none';
        }
    }

    function validateDates() {
        if (!startDate.value || !endDate.value) return true;
        const start = new Date(startDate.value);
        const end = new Date(endDate.value);
        const now = new Date();

        document.querySelectorAll('.qr-kermesse-error-message').forEach(el => el.remove());
        let hasError = false;

        if (end <= start) {
            showError(endDate, 'La date de fin doit être après la date de début');
            hasError = true;
        }

        // ⚠️ Uniquement en création : en édition, l'événement peut avoir commencé
        // dans le passé (ex. passage en "Terminé"/"Actif" après la kermesse)
        const isEditMode = <?php echo $is_edit ? 'true' : 'false'; ?>;
        const oneHourAgo = new Date(now.getTime() - 60 * 60 * 1000);
        if (!isEditMode && start < oneHourAgo) {
            showError(startDate, 'L\'événement ne peut pas commencer dans le passé');
            hasError = true;
        }

        // 30 jours max : contrôle à la création uniquement (en édition, l'événement
        // peut déjà durer plus — ex. réglages corrigés après coup)
        if (!isEditMode && end - start > 30 * 24 * 60 * 60 * 1000) {
            showError(endDate, 'L\'événement ne peut pas durer plus de 30 jours');
            hasError = true;
        }

        if (!hasError) {
            startDate.classList.remove('qr-kermesse-input-error');
            endDate.classList.remove('qr-kermesse-input-error');
        }
        return !hasError;
    }

    if (startDate && endDate) {
        startDate.addEventListener('change', function() {
            if (this.value && (!endDate.value || new Date(endDate.value) <= new Date(this.value))) {
                const start = new Date(this.value);
                const suggestedEnd = new Date(start);
                // Commence le matin (avant 14h) → finir le soir même ; sinon le lendemain à 18h
                if (start.getHours() < 14) {
                    suggestedEnd.setHours(18, 0);
                } else {
                    suggestedEnd.setDate(suggestedEnd.getDate() + 1);
                    suggestedEnd.setHours(18, 0);
                }
                endDate.value = suggestedEnd.toISOString().slice(0, 16);
            }
            updateDatePreviews();
            validateDates();
        });
        startDate.addEventListener('input', updateDatePreviews);
        endDate.addEventListener('change', () => { updateDatePreviews(); validateDates(); });
        endDate.addEventListener('input', updateDatePreviews);
        updateDatePreviews();
    }

    // ----- Toggles conditionnels (invités, auto-inscription) -----
    const toggleVisibility = (checkboxId, targetId) => {
        const cb = document.getElementById(checkboxId);
        const target = document.getElementById(targetId);
        if (cb && target) {
            cb.addEventListener('change', function() {
                target.style.display = this.checked ? '' : 'none';
            });
        }
    };
    toggleVisibility('allow-guests', 'guest-options');
    toggleVisibility('auto-inscription', 'auto-inscription-options');

    // ----- Cartes de champs obligatoires (clic = toggle) -----
    document.querySelectorAll('.qr-kermesse-field-card').forEach(card => {
        const checkbox = card.querySelector('input[type="checkbox"]');
        const isRequired = card.classList.contains('qr-kermesse-field-required');
        if (!isRequired && checkbox) {
            card.addEventListener('click', function(e) {
                if (e.target.tagName !== 'INPUT') {
                    checkbox.checked = !checkbox.checked;
                    card.classList.toggle('qr-kermesse-field-active', checkbox.checked);
                }
            });
            checkbox.addEventListener('change', function() {
                card.classList.toggle('qr-kermesse-field-active', this.checked);
            });
        }
    });

    // ----- Compteurs de caractères -----
    const attachCounter = (input, defaultMax) => {
        if (!input) return;
        const counter = document.createElement('div');
        counter.className = 'qr-kermesse-char-counter';
        input.parentNode.appendChild(counter);
        const update = () => {
            const max = input.getAttribute('maxlength') || defaultMax;
            const current = input.value.length;
            counter.textContent = `${current}/${max} caractères`;
            counter.className = 'qr-kermesse-char-counter';
            if (current > max * 0.8) counter.classList.add('warning');
            if (current > max * 0.95) counter.classList.add('danger');
        };
        input.addEventListener('input', update);
        update();
    };
    attachCounter(document.getElementById('event-name'), 255);
    attachCounter(document.getElementById('event-description'), 1000);

    // ----- Soumission : validations puis état de chargement -----
    document.getElementById('event-form').addEventListener('submit', function(e) {
        const eventName = document.getElementById('event-name');

        if (!eventName.value.trim()) {
            e.preventDefault();
            showError(eventName, 'Le nom de l\'événement est obligatoire');
            eventName.focus();
            return false;
        }
        if (eventName.value.trim().length < 3) {
            e.preventDefault();
            showError(eventName, 'Le nom doit contenir au moins 3 caractères');
            eventName.focus();
            return false;
        }
        if (!validateDates()) {
            e.preventDefault();
            return false;
        }

        const submitBtn = this.querySelector('button[type="submit"]');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="dashicons dashicons-update spin"></span> Enregistrement...';
        return true;
    });
});
</script>

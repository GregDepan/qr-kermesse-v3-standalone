<?php
/**
 * Template moderne pour le formulaire d'événement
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

$page_title = $is_edit ? 'Modifier l\'événement' : 'Créer un événement';
?>

<div class="wrap qr-kermesse-admin">
    <!-- Header moderne -->
    <div class="qr-kermesse-page-header">
        <div class="qr-kermesse-page-title">
            <h1>
                <span class="dashicons dashicons-calendar-alt"></span>
                <?php echo $page_title; ?>
            </h1>
            <p class="qr-kermesse-page-subtitle">
                <?php echo $is_edit ? 'Modifiez les informations de votre événement' : 'Créez un nouvel événement pour vos participants'; ?>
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
        <?php if (!$is_edit): ?>
            <?php
            $copy_source_events = [];
            if (isset($this) && $this->database) {
                $copy_source_events = $this->database->get_results(
                    "SELECT id, name, date_start FROM {$this->database->get_table_name('events')} ORDER BY id DESC LIMIT 100"
                );
            }
            ?>
            <div class="qr-kermesse-form-group qr-kermesse-col-full" style="background:#f0f6fc;border:1px solid #c3d9f2;border-radius:6px;padding:10px 14px;">
                <label for="source_event_id"><strong>📋 Reprendre les participants d'un événement précédent</strong></label><br>
                <select name="source_event_id" id="source_event_id" class="qr-kermesse-select" style="margin-top:4px;">
                    <option value="0">— Non : démarrer avec une liste vide —</option>
                    <?php foreach ($copy_source_events as $pe): ?>
                        <option value="<?php echo esc_attr($pe->id); ?>">
                            #<?php echo esc_html($pe->id); ?> — <?php echo esc_html($pe->name); ?><?php echo !empty($pe->date_start) ? ' (' . esc_html(mysql2date('d/m/Y', $pe->date_start)) . ')' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description" style="margin-top:6px;">Copie les inscrits de l'événement choisi dans le nouvel événement : mêmes personnes et quotas, <strong>nouveaux QR codes</strong>, emails de QR à renvoyer. L'inscription du nouvel événement reste ouverte. Disponible uniquement à la création.</p>
            </div>
        <?php endif; ?>
        <!-- Section informations générales -->
        <div class="qr-kermesse-form-section">
            <div class="qr-kermesse-section-header">
                <h2><span class="dashicons dashicons-info"></span> Informations générales</h2>
                <p>Définissez les informations de base de votre événement</p>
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
                           required 
                           maxlength="255" 
                           placeholder="Ex: Kermesse de l'école 2025">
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
                    <span class="qr-kermesse-help-text">Description qui apparaîtra sur les emails et pages d'inscription (optionnel)</span>
                </div>
                
                <div class="qr-kermesse-form-group">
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
                    <span class="qr-kermesse-help-text">Les participants ne peuvent s'inscrire qu'aux événements actifs</span>
                </div>
                
                <div class="qr-kermesse-form-group">
                    <label for="event-max-participants" class="qr-kermesse-label">
                        <span class="qr-kermesse-label-text">Nombre maximum de participants</span>
                    </label>
                    <input type="number" 
                           id="event-max-participants" 
                           name="max_participants" 
                           class="qr-kermesse-input"
                           value="<?php echo $event ? esc_attr($event->max_participants ?? '') : ''; ?>" 
                           min="1" 
                           max="10000"
                           placeholder="Exemple: 500">
                    <span class="qr-kermesse-help-text">Laissez vide pour un nombre illimité de participants</span>
                </div>
            </div>
        </div>

        <!-- Section dates et horaires -->
        <div class="qr-kermesse-form-section">
            <div class="qr-kermesse-section-header">
                <h2><span class="dashicons dashicons-clock"></span> Dates et horaires</h2>
                <p>Définissez la période de votre événement</p>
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
                           value="<?php echo $event ? date('Y-m-d\TH:i', strtotime($event->date_start)) : date('Y-m-d\T09:00'); ?>" 
                           required>
                    <span class="qr-kermesse-help-text">Quand l'événement commence-t-il ?</span>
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
                           value="<?php echo $event ? date('Y-m-d\TH:i', strtotime($event->date_end)) : date('Y-m-d\T18:00'); ?>" 
                           required>
                    <span class="qr-kermesse-help-text">Quand l'événement se termine-t-il ?</span>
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
        <!-- Section configuration des invités -->
        <div class="qr-kermesse-form-section">
            <div class="qr-kermesse-section-header">
                <h2><span class="dashicons dashicons-tickets"></span> Configuration des invités</h2>
                <p>Définissez si les participants peuvent amener des invités</p>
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
                            <span class="qr-kermesse-toggle-description">Si activé, les participants pourront préciser combien d'invités ils amènent</span>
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
                               value="<?php echo $event ? $event->default_guest_quota : '2'; ?>" 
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
                                <span class="qr-kermesse-toggle-description">Si activé, vous devrez approuver les demandes de modification de quota</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        <div class="qr-kermesse-form-section">
            <h3>Auto-inscription des parents</h3>
            <p>Définissez si les parents peuvent s'inscrire eux-mêmes avec un code d'inscription distribué par l'école</p>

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
                            <span class="qr-kermesse-toggle-description">Si activé, les parents s'inscrivent via une adresse du type ?inscription_kermesse=CODE. Aucun code ne fonctionne tant que cette case n'est pas cochée.</span>
                        </div>
                    </div>
                </div>

                <div class="qr-kermesse-form-group qr-kermesse-col-full" id="inscription-mode-group" style="<?php echo ($event && !empty($event->auto_inscription)) ? '' : 'display:none;'; ?>">
                    <label for="inscription-mode" class="qr-kermesse-label">
                        <span class="qr-kermesse-label-text">Type de formulaire d'inscription</span>
                    </label>
                    <select id="inscription-mode" name="inscription_mode" class="qr-kermesse-input">
                        <option value="family" <?php echo ($event && !empty($event->inscription_mode) && $event->inscription_mode === 'simple') ? '' : 'selected'; ?>>Dossier famille (adulte + conjoint + enfants, avec votre validation)</option>
                        <option value="simple" <?php echo ($event && !empty($event->inscription_mode) && $event->inscription_mode === 'simple') ? 'selected' : ''; ?>>Enfant simple (1 enfant par inscription, sans validation)</option>
                    </select>
                    <p class="description">Détermine le formulaire que voient les parents sur le lien d'inscription.</p>
                </div>
                <script>
                (function(){
                    var cb = document.getElementById('auto-inscription');
                    var grp = document.getElementById('inscription-mode-group');
                    var grpGuests = document.getElementById('family-guests-group');
                    if (cb && grp) cb.addEventListener('change', function(){ grp.style.display = cb.checked ? '' : 'none'; });
                    if (cb && grpGuests) cb.addEventListener('change', function(){ grpGuests.style.display = cb.checked ? '' : 'none'; });
                })();
                </script>

                <div class="qr-kermesse-form-group qr-kermesse-col-full" id="family-guests-group" style="<?php echo ($event && !empty($event->auto_inscription)) ? '' : 'display:none;'; ?>">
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
                            <span class="qr-kermesse-toggle-description">Si activé, les familles peuvent déclarer des invités nommés ; l'adulte 1 se porte garant.</span>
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

        <!-- Section champs obligatoires -->
        <div class="qr-kermesse-form-section">
            <div class="qr-kermesse-section-header">
                <h2><span class="dashicons dashicons-admin-users"></span> Champs obligatoires pour les participants</h2>
                <p>Choisissez les informations que les participants devront obligatoirement renseigner lors de leur inscription</p>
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
                
                <!-- Nom -->
                <div class="qr-kermesse-field-card <?php echo in_array('name', $required_fields) ? 'qr-kermesse-field-active' : ''; ?>">
                    <div class="qr-kermesse-field-icon">
                        <span class="dashicons dashicons-id-alt"></span>
                    </div>
                    <div class="qr-kermesse-field-info">
                        <div class="qr-kermesse-field-title">Nom de famille</div>
                        <div class="qr-kermesse-field-description">Nom de famille du participant</div>
                    </div>
                    <div class="qr-kermesse-field-toggle">
                        <label class="qr-kermesse-switch">
                            <input type="checkbox" name="required_fields[]" value="name" <?php echo in_array('name', $required_fields) ? 'checked' : ''; ?>>
                            <span class="qr-kermesse-switch-slider"></span>
                        </label>
                    </div>
                </div>
                
                <!-- Prénom -->
                <div class="qr-kermesse-field-card <?php echo in_array('first_name', $required_fields) ? 'qr-kermesse-field-active' : ''; ?>">
                    <div class="qr-kermesse-field-icon">
                        <span class="dashicons dashicons-businessman"></span>
                    </div>
                    <div class="qr-kermesse-field-info">
                        <div class="qr-kermesse-field-title">Prénom</div>
                        <div class="qr-kermesse-field-description">Prénom du participant</div>
                    </div>
                    <div class="qr-kermesse-field-toggle">
                        <label class="qr-kermesse-switch">
                            <input type="checkbox" name="required_fields[]" value="first_name" <?php echo in_array('first_name', $required_fields) ? 'checked' : ''; ?>>
                            <span class="qr-kermesse-switch-slider"></span>
                        </label>
                    </div>
                </div>
                
                <!-- Téléphone -->
                <div class="qr-kermesse-field-card <?php echo in_array('phone', $required_fields) ? 'qr-kermesse-field-active' : ''; ?>">
                    <div class="qr-kermesse-field-icon">
                        <span class="dashicons dashicons-phone"></span>
                    </div>
                    <div class="qr-kermesse-field-info">
                        <div class="qr-kermesse-field-title">Téléphone</div>
                        <div class="qr-kermesse-field-description">Numéro de téléphone de contact</div>
                    </div>
                    <div class="qr-kermesse-field-toggle">
                        <label class="qr-kermesse-switch">
                            <input type="checkbox" name="required_fields[]" value="phone" <?php echo in_array('phone', $required_fields) ? 'checked' : ''; ?>>
                            <span class="qr-kermesse-switch-slider"></span>
                        </label>
                    </div>
                </div>
                
                <!-- Adresse -->
                <div class="qr-kermesse-field-card <?php echo in_array('address', $required_fields) ? 'qr-kermesse-field-active' : ''; ?>">
                    <div class="qr-kermesse-field-icon">
                        <span class="dashicons dashicons-location-alt"></span>
                    </div>
                    <div class="qr-kermesse-field-info">
                        <div class="qr-kermesse-field-title">Adresse</div>
                        <div class="qr-kermesse-field-description">Adresse postale complète</div>
                    </div>
                    <div class="qr-kermesse-field-toggle">
                        <label class="qr-kermesse-switch">
                            <input type="checkbox" name="required_fields[]" value="address" <?php echo in_array('address', $required_fields) ? 'checked' : ''; ?>>
                            <span class="qr-kermesse-switch-slider"></span>
                        </label>
                    </div>
                </div>
                
                <!-- Code postal -->
                <div class="qr-kermesse-field-card <?php echo in_array('postal_code', $required_fields) ? 'qr-kermesse-field-active' : ''; ?>">
                    <div class="qr-kermesse-field-icon">
                        <span class="dashicons dashicons-admin-post"></span>
                    </div>
                    <div class="qr-kermesse-field-info">
                        <div class="qr-kermesse-field-title">Code postal</div>
                        <div class="qr-kermesse-field-description">Code postal de résidence</div>
                    </div>
                    <div class="qr-kermesse-field-toggle">
                        <label class="qr-kermesse-switch">
                            <input type="checkbox" name="required_fields[]" value="postal_code" <?php echo in_array('postal_code', $required_fields) ? 'checked' : ''; ?>>
                            <span class="qr-kermesse-switch-slider"></span>
                        </label>
                    </div>
                </div>
                
                <!-- Ville -->
                <div class="qr-kermesse-field-card <?php echo in_array('city', $required_fields) ? 'qr-kermesse-field-active' : ''; ?>">
                    <div class="qr-kermesse-field-icon">
                        <span class="dashicons dashicons-building"></span>
                    </div>
                    <div class="qr-kermesse-field-info">
                        <div class="qr-kermesse-field-title">Ville</div>
                        <div class="qr-kermesse-field-description">Ville de résidence</div>
                    </div>
                    <div class="qr-kermesse-field-toggle">
                        <label class="qr-kermesse-switch">
                            <input type="checkbox" name="required_fields[]" value="city" <?php echo in_array('city', $required_fields) ? 'checked' : ''; ?>>
                            <span class="qr-kermesse-switch-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
            
            <div class="qr-kermesse-fields-summary">
                <div class="qr-kermesse-summary-icon">
                    <span class="dashicons dashicons-info"></span>
                </div>
                <div class="qr-kermesse-summary-text">
                    <strong>Astuce :</strong> Plus vous demandez d'informations, plus le processus d'inscription peut être long. 
                    Nous recommandons de ne demander que les informations essentielles pour votre événement.
                </div>
            </div>
        </div>

        <!-- Champs cachés et actions -->
        <?php if ($is_edit): ?>
            <input type="hidden" name="event_id" value="<?php echo $event->id; ?>">
        <?php endif; ?>
        
        <input type="hidden" name="submission_id" value="<?php echo uniqid('submit_', true); ?>">
        <?php wp_nonce_field('save_event', 'qr_kermesse_nonce'); ?>
        
        <!-- Actions du formulaire -->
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
    // Gestion de l'affichage des options d'invités
    const allowGuestsToggle = document.getElementById('allow-guests');
    const guestOptions = document.getElementById('guest-options');
    
    if (allowGuestsToggle && guestOptions) {
        allowGuestsToggle.addEventListener('change', function() {
            if (this.checked) {
                guestOptions.style.display = 'block';
                guestOptions.style.animation = 'slideIn 0.3s ease-out';
            } else {
                guestOptions.style.animation = 'slideOut 0.3s ease-out';
                setTimeout(() => {
                    guestOptions.style.display = 'none';
                }, 300);
            }
        });
    }
    
    // Validation des dates avec prévisualisation
    const startDate = document.getElementById('event-date-start');
    const endDate = document.getElementById('event-date-end');
    const startPreview = document.getElementById('start-date-preview');
    const endPreview = document.getElementById('end-date-preview');
    const durationInfo = document.getElementById('duration-info');
    const durationText = document.getElementById('duration-text');
    
    function formatDatePreview(dateString) {
        if (!dateString) return '';
        const date = new Date(dateString);
        return date.toLocaleDateString('fr-FR', { 
            weekday: 'long', 
            year: 'numeric', 
            month: 'long', 
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    }
    
    function calculateDuration(start, end) {
        if (!start || !end) return '';
        
        const startDate = new Date(start);
        const endDate = new Date(end);
        const diffMs = endDate - startDate;
        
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
        // Prévisualisation date de début
        if (startDate.value) {
            startPreview.textContent = `📅 ${formatDatePreview(startDate.value)}`;
            startPreview.style.display = 'block';
        } else {
            startPreview.style.display = 'none';
        }
        
        // Prévisualisation date de fin
        if (endDate.value) {
            endPreview.textContent = `🏁 ${formatDatePreview(endDate.value)}`;
            endPreview.style.display = 'block';
        } else {
            endPreview.style.display = 'none';
        }
        
        // Calcul de la durée
        if (startDate.value && endDate.value) {
            const duration = calculateDuration(startDate.value, endDate.value);
            if (duration) {
                durationText.textContent = `Durée de l'événement : ${duration}`;
                durationInfo.style.display = 'flex';
            } else {
                durationInfo.style.display = 'none';
            }
        } else {
            durationInfo.style.display = 'none';
        }
    }
    
    function validateDates() {
        if (startDate.value && endDate.value) {
            const start = new Date(startDate.value);
            const end = new Date(endDate.value);
            const now = new Date();
            
            // Supprimer les messages d'erreur précédents
            document.querySelectorAll('.qr-kermesse-error-message').forEach(el => el.remove());
            
            let hasError = false;
            
            // Vérifier que la fin est après le début
            if (end <= start) {
                showError(endDate, 'La date de fin doit être après la date de début');
                hasError = true;
            }
            
            // Vérifier que l'événement n'est pas dans le passé (avec tolérance de 1 heure)
            // ⚠️ Uniquement en création : en édition, l'événement peut avoir commencé
            // dans le passé (ex. passage en "Terminé"/"Actif" après la kermesse)
            const isEditMode = <?php echo $is_edit ? 'true' : 'false'; ?>;
            const oneHourAgo = new Date(now.getTime() - 60 * 60 * 1000);
            if (!isEditMode && start < oneHourAgo) {
                showError(startDate, 'L\'événement ne peut pas commencer dans le passé');
                hasError = true;
            }
            
            // Vérifier que l'événement ne dure pas plus de 30 jours
            const maxDuration = 30 * 24 * 60 * 60 * 1000; // 30 jours en ms
            if (end - start > maxDuration) {
                showError(endDate, 'L\'événement ne peut pas durer plus de 30 jours');
                hasError = true;
            }
            
            if (!hasError) {
                // Supprimer les styles d'erreur
                startDate.classList.remove('qr-kermesse-input-error');
                endDate.classList.remove('qr-kermesse-input-error');
            }
            
            return !hasError;
        }
        return true;
    }
    
    function showError(input, message) {
        input.classList.add('qr-kermesse-input-error');
        const errorDiv = document.createElement('div');
        errorDiv.className = 'qr-kermesse-error-message';
        errorDiv.textContent = message;
        input.parentNode.appendChild(errorDiv);
    }
    
    // Suggestion automatique de date de fin et mise à jour des prévisualisations
    startDate.addEventListener('change', function() {
        if (this.value && (!endDate.value || new Date(endDate.value) <= new Date(this.value))) {
            const start = new Date(this.value);
            const suggestedEnd = new Date(start);
            
            // Si l'événement commence le matin (avant 14h), finir le soir même
            if (start.getHours() < 14) {
                suggestedEnd.setHours(18, 0);
            } else {
                // Sinon, finir le lendemain à 18h
                suggestedEnd.setDate(suggestedEnd.getDate() + 1);
                suggestedEnd.setHours(18, 0);
            }
            
            endDate.value = suggestedEnd.toISOString().slice(0, 16);
        }
        updateDatePreviews();
        validateDates();
    });
    
    startDate.addEventListener('input', updateDatePreviews);
    endDate.addEventListener('change', function() {
        updateDatePreviews();
        validateDates();
    });
    endDate.addEventListener('input', updateDatePreviews);
    
    // Initialiser les prévisualisations
    updateDatePreviews();
    
    // Gestion des interactions avec les cartes de champs obligatoires
    document.querySelectorAll('.qr-kermesse-field-card').forEach(card => {
        const checkbox = card.querySelector('input[type="checkbox"]');
        const isRequired = card.classList.contains('qr-kermesse-field-required');
        
        if (!isRequired && checkbox) {
            // Clic sur la carte pour toggle la checkbox
            card.addEventListener('click', function(e) {
                if (e.target.tagName !== 'INPUT') {
                    checkbox.checked = !checkbox.checked;
                    updateFieldCardState(card, checkbox.checked);
                }
            });
            
            // Changement de la checkbox
            checkbox.addEventListener('change', function() {
                updateFieldCardState(card, this.checked);
            });
            
            // Initialiser l'état
            updateFieldCardState(card, checkbox.checked);
        }
    });
    
    function updateFieldCardState(card, isChecked) {
        if (isChecked) {
            card.classList.add('qr-kermesse-field-active');
        } else {
            card.classList.remove('qr-kermesse-field-active');
        }
    }
    
    // Validation du formulaire avec compteur de caractères
    const eventNameInput = document.getElementById('event-name');
    const eventDescInput = document.getElementById('event-description');
    
    // Ajouter un compteur de caractères pour le nom
    if (eventNameInput) {
        const nameGroup = eventNameInput.parentNode;
        const nameCounter = document.createElement('div');
        nameCounter.className = 'qr-kermesse-char-counter';
        nameGroup.appendChild(nameCounter);
        
        function updateNameCounter() {
            const current = eventNameInput.value.length;
            const max = eventNameInput.getAttribute('maxlength') || 255;
            nameCounter.textContent = `${current}/${max} caractères`;
            nameCounter.className = 'qr-kermesse-char-counter';
            if (current > max * 0.8) nameCounter.classList.add('warning');
            if (current > max * 0.95) nameCounter.classList.add('danger');
        }
        
        eventNameInput.addEventListener('input', updateNameCounter);
        updateNameCounter();
    }
    
    // Ajouter un compteur de caractères pour la description
    if (eventDescInput) {
        const descGroup = eventDescInput.parentNode;
        const descCounter = document.createElement('div');
        descCounter.className = 'qr-kermesse-char-counter';
        descGroup.appendChild(descCounter);
        
        function updateDescCounter() {
            const current = eventDescInput.value.length;
            const max = eventDescInput.getAttribute('maxlength') || 1000;
            descCounter.textContent = `${current}/${max} caractères`;
            descCounter.className = 'qr-kermesse-char-counter';
            if (current > max * 0.8) descCounter.classList.add('warning');
            if (current > max * 0.95) descCounter.classList.add('danger');
        }
        
        eventDescInput.addEventListener('input', updateDescCounter);
        updateDescCounter();
    }
    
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
        
        // Afficher l'état de chargement
        const submitBtn = this.querySelector('button[type="submit"]');
        const originalText = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="dashicons dashicons-update spin"></span> Enregistrement...';
        
        // Permettre la soumission normale
        return true;
    });
    
    // Animation des champs au focus
    document.querySelectorAll('.qr-kermesse-input, .qr-kermesse-textarea, .qr-kermesse-select').forEach(input => {
        input.addEventListener('focus', function() {
            this.parentNode.classList.add('qr-kermesse-form-group-focused');
        });
        
        input.addEventListener('blur', function() {
            this.parentNode.classList.remove('qr-kermesse-form-group-focused');
        });
    });
});
</script>



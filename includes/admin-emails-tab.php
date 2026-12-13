<?php
// Sécurité WordPress
if (!defined('ABSPATH')) exit;

/**
 * Affichage de l'onglet Emails dans la gestion d'événement (éditeur WYSIWYG par type)
 * @param int $event_id
 */
/**
 * v3.0.18 : Liste blanche de tags/attributs pour les templates email.
 * wp_kses_post supprime <style> et plusieurs attributs de mise en page — c'est ce qui
 * cassait les templates dès qu'on les sauvegardait. Ici : tout conserver, sinon filtrer.
 */
function qr_kermesse_email_kses_allowed() {
    $allowed = wp_kses_allowed_html('post');
    // Attributs de mise en page autorisés sur tous les tags
    $extra_attrs = ['style' => true, 'class' => true, 'id' => true, 'width' => true, 'height' => true,
        'align' => true, 'valign' => true, 'bgcolor' => true, 'cellpadding' => true, 'cellspacing' => true,
        'border' => true, 'role' => true, 'target' => true, 'dir' => true, 'colspan' => true, 'rowspan' => true];
    foreach ($allowed as $tag => $attrs) {
        if (is_array($attrs)) {
            $allowed[$tag] = array_merge($attrs, $extra_attrs);
        }
    }
    // Balises complètes utiles dans un mail HTML
    $allowed['style'] = ['type' => true];
    $allowed['html'] = ['lang' => true];
    $allowed['head'] = true;
    $allowed['body'] = ['bgcolor' => true];
    $allowed['meta'] = ['charset' => true];
    $allowed['title'] = true;
    return $allowed;
}

function qr_kermesse_admin_event_emails_tab($event_id) {
    require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email-template.php';
    echo '<div class="wrap"><h2>📧 Gestion des emails pour l\'événement #' . intval($event_id) . '</h2>';
    echo '<p>Éditez les templates d\'emails pour cet événement :</p>';

    // v3.0.18 : Réinitialisation d'un template (récupérer le modèle par défaut)
    if (!empty($_POST['qrkermesse_reset_nonce']) && wp_verify_nonce($_POST['qrkermesse_reset_nonce'], 'reset_qrkermesse_email')
        && !empty($_POST['qrkermesse_reset_type'])) {
        $reset_type = sanitize_key($_POST['qrkermesse_reset_type']);
        if (in_array($reset_type, ['welcome','reminder','quota_approved','quota_refused'], true)) {
            $t = new QR_Kermesse_Email_Template();
            $existing = $t->get_by_event_type($event_id, $reset_type);
            if ($existing) {
                $t->delete($existing->id);
                echo '<div class="notice notice-success is-dismissible"><p>Template « ' . esc_html($reset_type) . ' » réinitialisé — le modèle par défaut est de nouveau utilisé.</p></div>';
            } else {
                echo '<div class="notice notice-info is-dismissible"><p>Ce template utilisait déjà le modèle par défaut.</p></div>';
            }
        }
    }

    // Gestion de la soumission du formulaire
    // ⚠️ si une réinitialisation est demandée, on ne sauvegarde pas les templates (le reset prime)
    if (!empty($_POST['qrkermesse_emails_nonce']) && wp_verify_nonce($_POST['qrkermesse_emails_nonce'], 'save_qrkermesse_emails')
        && empty($_POST['qrkermesse_reset_type'])) {
        require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email-template.php';
        $email_template = new QR_Kermesse_Email_Template();
        $types = [
            'welcome' => 'Mail d\'accueil',
            'reminder' => 'Mail de rappel',
            'quota_approved' => 'Quota approuvé',
            'quota_refused' => 'Quota refusé'
        ];
        $success = true;
        $errors = [];
        foreach ($types as $type => $label) {
            $editor_id = 'qrkermesse_email_' . $type;
            $subject_id = 'qrkermesse_subject_' . $type;
            if (!isset($_POST[$editor_id])) {
                $errors[] = "Le champ $label est manquant.";
                $success = false;
                continue;
            }
            // v3.0.18 : allowlist email — ne PAS supprimer <style> ni les attributs de mise en page
            $allowed = qr_kermesse_email_kses_allowed();
            $content = wp_kses(wp_unslash($_POST[$editor_id]), $allowed);
            $subject = isset($_POST[$subject_id]) ? sanitize_text_field($_POST[$subject_id]) : $label;
            $existing = $email_template->get_by_event_type($event_id, $type);
            $data = [
                'event_id' => $event_id,
                'type' => $type,
                'subject' => $subject,
                'body' => $content,
                'last_update' => current_time('mysql')
            ];
            if ($existing) {
                $res = $email_template->update($existing->id, $data);
                if ($res === false) {
                    $errors[] = "Erreur lors de la mise à jour du template $label.";
                    $success = false;
                }
            } else {
                $res = $email_template->insert($data);
                if ($res === false) {
                    $errors[] = "Erreur lors de l'insertion du template $label.";
                    $success = false;
                }
            }
        }
        if ($success) {
            echo '<div class="notice notice-success is-dismissible"><p>Templates d\'emails sauvegardés avec succès.</p></div>';
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>Erreur lors de la sauvegarde :<br>' . implode('<br>', array_map('esc_html', $errors)) . '</p></div>';
        }
    }

    // Gestion de l'envoi de mail de test
    if (!empty($_POST['qrkermesse_test_email_type']) && isset($_POST['qrkermesse_test_email_send'])) {
        global $wpdb;
        $test_type = sanitize_text_field($_POST['qrkermesse_test_email_type']);
        $editor_id = 'qrkermesse_email_' . $test_type;
        $subject_id = 'qrkermesse_subject_' . $test_type;
        $test_content = wp_kses_post($_POST[$editor_id] ?? '');
        $test_subject = isset($_POST[$subject_id]) ? sanitize_text_field($_POST[$subject_id]) : ($types[$test_type] ?? 'Email');
        $to = get_option('admin_email');
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        // Récupérer le premier participant
        $participant = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}qr_kermesse_participants ORDER BY id ASC LIMIT 1");
        // Récupérer l'événement pour compléter les variables
        $event = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}qr_kermesse_events WHERE id = %d LIMIT 1", $event_id));
        if ($participant) {
            // Générer l'URL complète du QR code si besoin
            $qr_image = '';
            $qr_code_val = $participant->qr_code ?? '';
            if ($qr_code_val) {
                if (preg_match('/^(https?:\/\/|\/)/', $qr_code_val)) {
                    $qr_image = $qr_code_val;
                } else {
                    $upload_dir = wp_upload_dir();
                    $qr_image = $upload_dir['baseurl'] . '/qr-codes/' . $qr_code_val . '.png';
                }
            }
            $vars = [
                'prenom' => $participant->first_name ?? '',
                'nom' => $participant->name ?? '',
                'email' => $participant->email ?? '',
                'quota' => isset($participant->guest_quota) ? $participant->guest_quota : '0',
                'qr_image' => $qr_image,
                'qr_code' => $participant->qr_code ?? '',
                'date' => $event ? date('d/m/Y H:i', strtotime($event->date_start)) : '01/01/2025 09:00',
                'heure' => $event ? date('H:i', strtotime($event->date_start)) : '09:00',
                'lieu' => $event ? $event->location : 'Ecole Alphonse Dupeux',
                'evenement' => $event ? $event->name : 'Kermesse',
                'lien_modification' => ($participant->modification_token ?? false) ? "<a href='" . site_url('/qr-modify?token=' . $participant->modification_token) . "' target='_blank' style='display:inline-block;padding:12px 24px;background:#0073aa;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;font-size:16px;margin:10px 0;'>🔧 Voir/Modifier mon accès</a>" : '',
                'lien_modification_url' => ($participant->modification_token ?? false) ? site_url('/qr-modify?token=' . $participant->modification_token) : '',
                'nom_complet' => trim(($participant->first_name ?? '') . ' ' . ($participant->name ?? '')),
                'date_courte' => $event ? date('d/m/Y', strtotime($event->date_start)) : '01/01/2025',
                'annee' => $event ? date('Y', strtotime($event->date_start)) : '2025',
                'site_web' => site_url(),
                'telephone_contact' => '01 23 45 67 89',
                'email_contact' => get_option('admin_email', 'contact@ecole.fr'),
            ];
            foreach ($vars as $key => $val) {
                $test_content = str_replace('{{'.$key.'}}', $val, $test_content);
                $test_subject = str_replace('{{'.$key.'}}', $val, $test_subject);
            }
        } else {
            $test_content = '<b>Pas de participant trouvé en base.</b><br>' . $test_content;
        }
        $sent = wp_mail($to, $test_subject, $test_content, $headers);
        if ($sent) {
            echo '<div class="notice notice-success is-dismissible"><p>Mail de test envoyé à l adresse admin du site.</p></div>';
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>Erreur lors de l\'envoi du mail de test.</p></div>';
        }
    }    // Liste des variables dynamiques disponibles
    $variables = [
        'prenom' => 'Prénom',
        'nom' => 'Nom',
        'email' => 'Email',
        'date' => 'Date de l\'événement',
        'heure' => 'Heure de l\'événement',
        'lieu' => 'Lieu',
        'evenement' => 'Nom de l\'événement',
        'quota' => 'Quota',
        'qr_image' => 'Image du QR code',
        'qr_code' => 'Code QR en clair',
        'lien_modification' => 'Bouton « Modifier mon accès » (à poser seul, pas dans un href)',
        'lien_modification_url' => 'URL brute du lien de modification (à mettre dans un href)',
        'nom_complet' => 'Nom complet (Prénom + Nom)',
        'date_courte' => 'Date courte (jj/mm/aaaa)',
        'annee' => 'Année de l\'événement',
        'site_web' => 'Site web de l\'école',
        'telephone_contact' => 'Téléphone de contact',
        'email_contact' => 'Email de contact',
    ];
    echo '<div style="margin-bottom:10px;">';
    echo '<strong>Variables dynamiques&nbsp;:</strong> ';
    foreach ($variables as $var => $label) {
        echo '<button type="button" class="button button-small qr-insert-var" data-var="{{' . $var . '}}" style="margin-right:5px;">{{' . $var . '}} <span style="color:#888;">(' . $label . ')</span></button> ';
    }
    echo '</div>';

    $types = [
        'welcome' => 'Mail d\'accueil',
        'reminder' => 'Mail de rappel',
        'quota_approved' => 'Quota approuvé',
        'quota_refused' => 'Quota refusé'
    ];
    // Sujets par défaut
    $default_subjects = QR_Kermesse_Email_Template::$default_subjects;
    $default_templates = QR_Kermesse_Email_Template::$default_templates;
    require_once ABSPATH . 'wp-admin/includes/post.php';
    echo '<form method="post">';
    wp_nonce_field('save_qrkermesse_emails', 'qrkermesse_emails_nonce');
    echo '<input type="hidden" name="event_id" value="' . intval($event_id) . '">';
    require_once QR_KERMESSE_PATH . 'includes/class-qr-kermesse-email-template.php';
    $email_template = new QR_Kermesse_Email_Template();
    // Onglets
    echo '<ul id="qrkermesse-email-tabs" class="nav-tab-wrapper" style="margin-bottom:15px;">';
    $first = true;
    foreach ($types as $type => $label) {
        $active = $first ? ' active' : '';
        echo '<li class="nav-tab' . $active . '" data-tab="' . esc_attr($type) . '" style="display:inline-block;cursor:pointer;">' . esc_html($label) . '</li>';
        $first = false;
    }
    echo '</ul>';
    // Contenus des onglets
    $first = true;
    foreach ($types as $type => $label) {
        $editor_id = 'qrkermesse_email_' . $type;
        $subject_id = 'qrkermesse_subject_' . $type;
        $existing = $email_template->get_by_event_type($event_id, $type);
        $content = $existing ? $existing->body : $default_templates[$type];
        $content = stripslashes($content);
        $subject = $existing ? $existing->subject : $default_subjects[$type];
        $style = $first ? '' : 'display:none;';
        echo '<div id="tab_content_' . esc_attr($type) . '" class="qrkermesse-email-tab-content" style="' . $style . '">';
        echo '<h3>' . esc_html($label) . '</h3>';
        // Champ sujet
        echo '<div style="margin-bottom:8px;"><label for="' . esc_attr($subject_id) . '"><b>Sujet du mail :</b></label> ';
        echo '<input type="text" name="' . esc_attr($subject_id) . '" id="' . esc_attr($subject_id) . '" value="' . esc_attr($subject) . '" style="width:60%;max-width:400px;" /></div>';
        wp_editor($content, $editor_id, [
            'textarea_name' => $editor_id,
            'media_buttons' => false,
            'textarea_rows' => 8,
            'teeny' => true,
            // v3.0.18 : TinyMCE ne doit pas réécrire le HTML des templates
            'tinymce' => ['wpautop' => false],
            'wpautop' => false,
        ]);
        // Aperçu en temps réel
        echo '<div style="margin:10px 0 30px 0;">';
        echo '<strong>Aperçu en temps réel :</strong>';
        echo '<div id="preview_' . $editor_id . '" class="qrkermesse-email-preview" style="border:1px solid #ddd; background:#fafbfc; padding:15px; min-height:60px;"></div>';
        // v3.0.19 : réinitialisation individuelle par template
        echo '<p><a href="#" class="qrkermesse-reset-link" data-type="' . esc_attr($type) . '" data-nonce="' . esc_attr(wp_create_nonce('reset_qrkermesse_email')) . '" style="color:#d63638;font-size:12px;text-decoration:none;">↺ Réinitialiser « ' . esc_html($label) . ' » (remplace par le modèle par défaut)</a></p>';
        echo '</div>';
        echo '</div>';
        $first = false;
    }
    echo '<p><button class="button button-primary">💾 Sauvegarder les templates</button> ';
    echo '<p><button class="button button-primary">💾 Sauvegarder les templates</button></p>';
    // Bouton de test temporaire
    echo '<div style="margin-top:10px;">';
    echo '<label for="qrkermesse_test_email_type"><b>Envoyer un mail de test à l adresse admin du site :</b></label> ';
    echo '<select name="qrkermesse_test_email_type" id="qrkermesse_test_email_type">';
    foreach ($types as $type => $label) {
        echo '<option value="' . esc_attr($type) . '">' . esc_html($label) . '</option>';
    }
    echo '</select> ';
    echo '<button type="submit" name="qrkermesse_test_email_send" class="button">✉️ Envoyer le mail de test</button>';
    echo '</div>';
    echo '</form>';
    echo '</div>';
    // Récupérer le premier participant pour l'aperçu
    global $wpdb;
    $participant = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}qr_kermesse_participants ORDER BY id ASC LIMIT 1");
    // Récupérer l'événement pour l'aperçu
    $event = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}qr_kermesse_events WHERE id = %d LIMIT 1", $event_id));
    $qr_image = '';
    if ($participant) {
        $qr_code_val = $participant->qr_code;
        if ($qr_code_val) {
            // Si déjà une URL (commence par http ou /), on garde
            if (preg_match('/^(https?:\/\/|\/)/', $qr_code_val)) {
                $qr_image = $qr_code_val;
            } else {
                // Sinon, on suppose que c'est un nom de fichier stocké dans uploads/qr-codes/
                $upload_dir = wp_upload_dir();
                $qr_image = $upload_dir['baseurl'] . '/qr-codes/' . $qr_code_val . '.png';
            }
        }
    }    $js_participant = [
        'prenom' => $participant ? $participant->first_name : '',
        'nom' => $participant ? $participant->name : '',
        'email' => $participant ? $participant->email : '',
        'quota' => $participant ? (isset($participant->guest_quota) ? $participant->guest_quota : '0') : '0',
        'qr_image' => $qr_image,
        'qr_code' => $participant ? $participant->qr_code : '',
        'date' => $event ? date('d/m/Y H:i', strtotime($event->date_start)) : '01/01/2025 09:00',
        'heure' => $event ? date('H:i', strtotime($event->date_start)) : '09:00',
        'lieu' => $event ? $event->location : 'Ecole Alphonse Dupeux',
        'evenement' => $event ? $event->name : 'Kermesse',
        'lien_modification' => ($participant && $participant->modification_token) ? "<a href='" . site_url('/qr-modify?token=' . $participant->modification_token) . "' target='_blank' style='display:inline-block;padding:12px 24px;background:#0073aa;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;font-size:16px;margin:10px 0;'>🔧 Voir/Modifier mon accès</a>" : '',
        'lien_modification_url' => ($participant && $participant->modification_token) ? site_url('/qr-modify?token=' . $participant->modification_token) : '',
        'nom_complet' => trim(($participant ? $participant->first_name : '') . ' ' . ($participant ? $participant->name : '')),
        'date_courte' => $event ? date('d/m/Y', strtotime($event->date_start)) : '01/01/2025',
        'annee' => $event ? date('Y', strtotime($event->date_start)) : '2025',
        'site_web' => site_url(),
        'telephone_contact' => '01 23 45 67 89',
        'email_contact' => get_option('admin_email', 'contact@ecole.fr'),
    ];
    echo '<script>window.qrkermessePreviewVars = ' . json_encode($js_participant) . ';</script>';
    // Script JS centralisé pour la gestion des onglets, insertion variable et aperçu dynamique
    echo "<script>\njQuery(function($){\n\n    // Gestion des onglets\n    $('#qrkermesse-email-tabs li').on('click', function(){\n        var tab = $(this).data('tab');\n        $('#qrkermesse-email-tabs li').removeClass('active');\n        $(this).addClass('active');\n        $('.qrkermesse-email-tab-content').hide();\n        $('#tab_content_'+tab).show();\n        setTimeout(function(){ updatePreviewFor(tab); }, 100);\n    });\n\n    // Insertion variable dans l'éditeur actif\n    $('.qr-insert-var').on('click', function(){\n        var variable = $(this).data('var');\n        var activeTab = $('#qrkermesse-email-tabs li.active').data('tab');\n        if (!activeTab) { alert('Sélectionnez d\\'abord un onglet.'); return; }\n        var editorId = 'qrkermesse_email_' + activeTab;\n        // TinyMCE\n        if (typeof tinymce !== 'undefined' && tinymce.get(editorId) && !tinymce.get(editorId).isHidden()) {\n            tinymce.get(editorId).execCommand('mceInsertContent', false, variable);\n            tinymce.get(editorId).focus();\n            updatePreviewFor(activeTab);\n            return;\n        }\n        // Textarea fallback\n        var textarea = document.getElementById(editorId);\n        if (textarea) {\n            textarea.focus();\n            var start = textarea.selectionStart || 0;\n            var end = textarea.selectionEnd || 0;\n            var value = textarea.value;\n            textarea.value = value.substring(0, start) + variable + value.substring(end);\n            textarea.selectionStart = textarea.selectionEnd = start + variable.length;\n            updatePreviewFor(activeTab);\n        }\n    });\n\n    // Aperçu dynamique pour TinyMCE et textarea\n    function renderWithVars(str) {\n        var vars = window.qrkermessePreviewVars || {};\n        return str.replace(/\\{\\{(.*?)\\}\\}/g, function(m, key){\n            key = key.trim();\n            if(key==='qr_image' && vars[key]){\n                var val = vars[key];\n                // Si c'est une URL d'image probable\n                if (/^(https?:\\/\\/|\\/|data:image\\/:|.*\\\\.png$|.*\\\\.jpg$|.*\\\\.jpeg$|.*\\\\.gif$)/i.test(val)) {\n                    return '<img src=\"'+val+'\" alt=\"QR code\" style=\"max-width:120px;\">';\n                } else {\n                    // Affiche le code sous forme de texte\n                    return '<code style=\"background:#eee;padding:2px 6px;border-radius:3px;\">'+val+'</code>';\n                }\n            }\n            if(key==='lien_modification' && vars[key]){\n                // Affichage bouton pour l'aperçu\n                return '<a href=\"'+vars[key]+'\" target=\"_blank\" style=\"display:inline-block;padding:12px 24px;background:#0073aa;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;font-size:16px;margin:10px 0;\">🔧 Voir/modifier mon accès</a>';\n            }\n            return vars[key] !== undefined ? vars[key] : m;\n        });\n    }\n    function updatePreviewFor(tab) {\n        var editorId = 'qrkermesse_email_' + tab;\n        var preview = $('#preview_' + editorId);\n        var content = '';\n        if (typeof tinymce !== 'undefined' && tinymce.get(editorId) && !tinymce.get(editorId).isHidden()) {\n            content = tinymce.get(editorId).getContent();\n        } else {\n            var textarea = document.getElementById(editorId);\n            if (textarea) content = textarea.value;\n        }\n        preview.html(renderWithVars(content));\n    }\n    // Sur chaque éditeur, lier l'événement\n    var allTabs = ['welcome','reminder','quota_approved','quota_refused'];\n    allTabs.forEach(function(tab){\n        var editorId = 'qrkermesse_email_' + tab;\n        // Pour TinyMCE\n        if (typeof tinymce !== 'undefined') {\n            $(document).on('tinymce-editor-init', function(e, editor) {\n                if (editor.id === editorId) {\n                    editor.on('keyup change', function(){ updatePreviewFor(tab); });\n                }\n            });\n            // Si déjà initialisé\n            if (tinymce.get(editorId)) {\n                tinymce.get(editorId).on('keyup change', function(){ updatePreviewFor(tab); });\n            }\n        }\n        // Pour textarea\n        $('#' + editorId).on('input', function(){ updatePreviewFor(tab); });\n        // Initialiser\n        updatePreviewFor(tab);\n    });\n});\n</script>";
    // v3.0.19 : réinitialisation individuelle d'un template (bouton ↺ sous chaque éditeur)
    echo '<script>
    jQuery(function($){
        $(".qrkermesse-reset-link").on("click", function(e){
            e.preventDefault();
            if (!confirm("Réinitialiser ce template ? Le contenu actuel sera perdu et remplacé par le modèle par défaut.")) return;
            var f = jQuery("<form method=\"post\"/>").attr("action", location.href);
            f.append(jQuery("<input type=\"hidden\" name=\"qrkermesse_reset_type\">").val(jQuery(this).data("type")));
            f.append(jQuery("<input type=\"hidden\" name=\"qrkermesse_reset_nonce\">").val(jQuery(this).data("nonce")));
            jQuery("body").append(f);
            f.submit();
        });
    });
    </script>';
}

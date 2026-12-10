<?php
// Sécurité WordPress
if (!defined('ABSPATH')) exit;

/**
 * Affichage de l'onglet Emails dans la gestion d'événement (éditeur WYSIWYG par type)
 * @param int $event_id
 */
function qr_kermesse_admin_event_emails_tab($event_id) {
    echo '<div class="wrap"><h2>📧 Gestion des emails pour l\'événement #' . intval($event_id) . '</h2>';
    echo '<p>Éditez les templates d\'emails pour cet événement :</p>';

    // Gestion de la soumission du formulaire
    if (!empty($_POST['qrkermesse_emails_nonce']) && wp_verify_nonce($_POST['qrkermesse_emails_nonce'], 'save_qrkermesse_emails')) {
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
            $content = wp_kses_post($_POST[$editor_id]);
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
    $default_subjects = [
        'welcome' => 'Bienvenue à {{evenement}}',
        'reminder' => 'Rappel : {{evenement}}',
        'quota_approved' => 'Votre quota a été approuvé',
        'quota_refused' => 'Votre demande de quota n\'a pas été acceptée'
    ];
    $default_templates = [
        'welcome' => "
        <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0,0,0,0.1);'>
            <div style='background: rgba(255,255,255,0.95); margin: 2px; border-radius: 10px; overflow: hidden;'>
                <div style='background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 30px 20px; text-align: center; color: white;'>
                    <h1 style='margin: 0; font-size: 28px; font-weight: bold;'>🎉 Bienvenue à {{evenement}} !</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>{{date}} • {{lieu}}</p>
                </div>
                <div style='padding: 30px 20px;'>
                    <p style='font-size: 18px; color: #333; margin: 0 0 20px 0;'>Bonjour <strong>{{prenom}}</strong>,</p>
                    <p style='font-size: 16px; color: #555; line-height: 1.6; margin: 0 0 25px 0;'>
                        Nous sommes ravis de vous accueillir à notre événement ! Votre inscription a été confirmée avec succès.
                    </p>
                    <div style='background: #f8f9fa; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center; border-left: 4px solid #667eea;'>
                        <h3 style='margin: 0 0 15px 0; color: #333; font-size: 18px;'>📱 Votre QR Code d'accès</h3>
                        {{qr_image}}
                        <p style='margin: 15px 0 5px 0; font-size: 14px; color: #666;'>Présentez ce code à l'entrée</p>
                        <p style='margin: 0; font-size: 12px; color: #999;'>Code : {{qr_code}}</p>
                    </div>
                    {{lien_modification}}
                    <div style='background: #e3f2fd; border-radius: 8px; padding: 15px; margin: 20px 0;'>
                        <p style='margin: 0; font-size: 14px; color: #1565c0;'><strong>💡 Conseil :</strong> Sauvegardez ce QR code sur votre téléphone ou imprimez cet email !</p>
                    </div>
                </div>
                <div style='background: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #eee;'>
                    <p style='margin: 0; font-size: 14px; color: #666;'>À très bientôt ! 🌟</p>
                    <p style='margin: 5px 0 0 0; font-size: 12px; color: #999;'>{{site_web}} • {{email_contact}}</p>
                </div>
            </div>
        </div>",
        
        'reminder' => "
        <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background: linear-gradient(135deg, #ff9a56 0%, #ff6b6b 100%); padding: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0,0,0,0.1);'>
            <div style='background: rgba(255,255,255,0.95); margin: 2px; border-radius: 10px; overflow: hidden;'>
                <div style='background: linear-gradient(135deg, #ff9a56 0%, #ff6b6b 100%); padding: 30px 20px; text-align: center; color: white;'>
                    <h1 style='margin: 0; font-size: 28px; font-weight: bold;'>⏰ Rappel : {{evenement}}</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>C'est bientôt !</p>
                </div>
                <div style='padding: 30px 20px;'>
                    <p style='font-size: 18px; color: #333; margin: 0 0 20px 0;'>Bonjour <strong>{{prenom}}</strong>,</p>
                    <p style='font-size: 16px; color: #555; line-height: 1.6; margin: 0 0 25px 0;'>
                        Nous avons hâte de vous retrouver <strong>{{date_courte}}</strong> à <strong>{{lieu}}</strong> !
                    </p>
                    <div style='background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center;'>
                        <h3 style='margin: 0 0 10px 0; color: #856404; font-size: 18px;'>📅 Détails de l'événement</h3>
                        <p style='margin: 5px 0; font-size: 16px; color: #856404;'><strong>Date :</strong> {{date}}</p>
                        <p style='margin: 5px 0; font-size: 16px; color: #856404;'><strong>Lieu :</strong> {{lieu}}</p>
                    </div>
                    <div style='background: #f8f9fa; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center; border-left: 4px solid #ff6b6b;'>
                        <h3 style='margin: 0 0 15px 0; color: #333; font-size: 18px;'>📱 Votre QR Code d'accès</h3>
                        {{qr_image}}
                        <p style='margin: 15px 0 0 0; font-size: 14px; color: #666;'>N'oubliez pas de l'apporter !</p>
                    </div>
                    {{lien_modification}}
                </div>
                <div style='background: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #eee;'>
                    <p style='margin: 0; font-size: 14px; color: #666;'>Nous avons hâte de vous voir ! 🎊</p>
                    <p style='margin: 5px 0 0 0; font-size: 12px; color: #999;'>{{site_web}} • {{telephone_contact}}</p>
                </div>
            </div>
        </div>",
        
        'quota_approved' => "
        <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background: linear-gradient(135deg, #56ab2f 0%, #a8e6cf 100%); padding: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0,0,0,0.1);'>
            <div style='background: rgba(255,255,255,0.95); margin: 2px; border-radius: 10px; overflow: hidden;'>
                <div style='background: linear-gradient(135deg, #56ab2f 0%, #a8e6cf 100%); padding: 30px 20px; text-align: center; color: white;'>
                    <h1 style='margin: 0; font-size: 28px; font-weight: bold;'>✅ Quota Approuvé !</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>Excellente nouvelle</p>
                </div>
                <div style='padding: 30px 20px;'>
                    <p style='font-size: 18px; color: #333; margin: 0 0 20px 0;'>Bonjour <strong>{{prenom}}</strong>,</p>
                    <div style='background: #d4edda; border: 1px solid #c3e6cb; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center;'>
                        <h3 style='margin: 0 0 15px 0; color: #155724; font-size: 20px;'>🎉 Demande acceptée !</h3>
                        <p style='margin: 0; font-size: 16px; color: #155724; line-height: 1.6;'>
                            Votre demande de quota pour <strong>{{evenement}}</strong> a été <strong>approuvée</strong> !<br>
                            <strong>Quota accordé :</strong> {{quota}} personnes
                        </p>
                    </div>
                    <div style='background: #f8f9fa; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center; border-left: 4px solid #56ab2f;'>
                        <h3 style='margin: 0 0 15px 0; color: #333; font-size: 18px;'>📱 Votre QR Code d'accès</h3>
                        {{qr_image}}
                        <p style='margin: 15px 0 5px 0; font-size: 14px; color: #666;'>Présentez ce code le {{date_courte}}</p>
                        <p style='margin: 0; font-size: 12px; color: #999;'>à {{lieu}}</p>
                    </div>
                    {{lien_modification}}
                    <div style='background: #e8f5e8; border-radius: 8px; padding: 15px; margin: 20px 0;'>
                        <p style='margin: 0; font-size: 14px; color: #2d5016;'><strong>📝 Rappel :</strong> Votre quota est valable pour {{quota}} personnes (vous inclus).</p>
                    </div>
                </div>
                <div style='background: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #eee;'>
                    <p style='margin: 0; font-size: 14px; color: #666;'>Merci de votre participation ! 🌈</p>
                    <p style='margin: 5px 0 0 0; font-size: 12px; color: #999;'>{{email_contact}} • {{telephone_contact}}</p>
                </div>
            </div>
        </div>",
        
        'quota_refused' => "
        <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background: linear-gradient(135deg, #ff7675 0%, #fd79a8 100%); padding: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0,0,0,0.1);'>
            <div style='background: rgba(255,255,255,0.95); margin: 2px; border-radius: 10px; overflow: hidden;'>
                <div style='background: linear-gradient(135deg, #ff7675 0%, #fd79a8 100%); padding: 30px 20px; text-align: center; color: white;'>
                    <h1 style='margin: 0; font-size: 28px; font-weight: bold;'>📋 Quota non approuvé</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>Information importante</p>
                </div>
                <div style='padding: 30px 20px;'>
                    <p style='font-size: 18px; color: #333; margin: 0 0 20px 0;'>Bonjour <strong>{{prenom}}</strong>,</p>
                    <div style='background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center;'>
                        <h3 style='margin: 0 0 15px 0; color: #721c24; font-size: 20px;'>❌ Demande non acceptée</h3>
                        <p style='margin: 0; font-size: 16px; color: #721c24; line-height: 1.6;'>
                            Nous regrettons de vous informer que votre demande de quota pour <strong>{{evenement}}</strong> n'a pas pu être approuvée.
                        </p>
                    </div>
                    <div style='background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 8px; padding: 20px; margin: 25px 0;'>
                        <h3 style='margin: 0 0 15px 0; color: #856404; font-size: 18px;'>💡 Que faire maintenant ?</h3>
                        <ul style='margin: 0; padding-left: 20px; color: #856404; font-size: 14px; line-height: 1.6;'>
                            <li>Contactez-nous pour plus d'informations</li>
                            <li>Restez en liste d'attente (places limitées)</li>
                            <li>Surveillez vos emails pour d'éventuelles places libérées</li>
                        </ul>
                    </div>
                    <div style='background: #e3f2fd; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center;'>
                        <h3 style='margin: 0 0 15px 0; color: #1565c0; font-size: 18px;'>📞 Nous contacter</h3>
                        <p style='margin: 5px 0; font-size: 16px; color: #1565c0;'><strong>Email :</strong> {{email_contact}}</p>
                        <p style='margin: 5px 0; font-size: 16px; color: #1565c0;'><strong>Téléphone :</strong> {{telephone_contact}}</p>
                    </div>
                </div>
                <div style='background: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #eee;'>
                    <p style='margin: 0; font-size: 14px; color: #666;'>Merci de votre compréhension 🙏</p>
                    <p style='margin: 5px 0 0 0; font-size: 12px; color: #999;'>{{site_web}} • Année {{annee}}</p>
                </div>
            </div>
        </div>"
    ];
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
            'teeny' => true
        ]);
        // Aperçu en temps réel
        echo '<div style="margin:10px 0 30px 0;">';
        echo '<strong>Aperçu en temps réel :</strong>';
        echo '<div id="preview_' . $editor_id . '" class="qrkermesse-email-preview" style="border:1px solid #ddd; background:#fafbfc; padding:15px; min-height:60px;"></div>';
        echo '</div>';
        echo '</div>';
        $first = false;
    }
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
}

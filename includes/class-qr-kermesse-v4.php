<?php
/**
 * QR Kermesse V4 — Surcouche d'administration simplifiée
 *
 * Objectif : une administration claire et linéaire, construite SUR le moteur validé
 * (événements, dossiers famille, quotas, emails, scanner) sans le réécrire.
 *
 * - Menu « Kermesse » unique : Accueil · Événements · Dossiers · Participants · Emails · Entrée
 * - Assistant de création d'événement : une page, 3 questions (infos, inscription, emails)
 * - Hub « Emails » : expéditeur + aperçu de tous les déclencheurs de mails
 *
 * Activation : option WordPress `qrk_v4_enabled` = 1 (désactivable à tout moment).
 * Les pages existantes restent toutes routables par URL (deep-links préservés).
 */

if (!defined('ABSPATH')) {
    exit;
}

class QR_Kermesse_V4 {

    public static function enabled() {
        return get_option('qrk_v4_enabled') === '1';
    }

    public static function init() {
        if (!is_admin()) {
            return;
        }
        $self = new self();
        add_action('admin_menu', [$self, 'menu'], 20);
        add_action('admin_init', [$self, 'maybe_handle_wizard']);
        add_action('admin_head', [$self, 'mask_legacy_menu']);
        add_action('admin_init', [$self, 'handle_interface_toggle']);
        add_action('admin_notices', [$self, 'interface_toggle_notice']);
    }

    /* ------------------------------------------------------------------ */
    /* Bascule d'interface (un bouton, pas de manipulation de base)        */
    /* ------------------------------------------------------------------ */

    /**
     * Traite le lien « Activer / Revenir » : ?qrk_v4_toggle=on|off&_wpnonce=…
     * Un seul point d'entrée, cap manage_options + nonce.
     */
    public function handle_interface_toggle() {
        if (!isset($_GET['qrk_v4_toggle'])) {
            return;
        }
        if (!current_user_can('manage_options')) {
            wp_die('Permissions insuffisantes.');
        }
        check_admin_referer('qrk_v4_toggle');

        $on = ($_GET['qrk_v4_toggle'] === 'on');
        update_option('qrk_v4_enabled', $on ? '1' : '0');

        $target = $on ? 'qr-kermesse-v4-home' : 'qr-kermesse-dashboard';
        wp_safe_redirect(admin_url('admin.php?page=' . $target));
        exit;
    }

    /**
     * Notice : quand la V4 est désactivée, proposer le bouton d'activation sur
     * les pages QR Kermesse ; quand elle est active, proposer discrètement le
     * retour à l'ancienne interface (lien discret sous le titre du tableau de bord).
     */
    public function interface_toggle_notice() {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'qr-kermesse') === false && $screen->id !== 'dashboard') {
            return;
        }

        if (self::enabled()) {
            // Lien discret sur le tableau de bord V4 uniquement
            if ($screen->id !== 'toplevel_page_qr-kermesse-v4-home') {
                return;
            }
            $url = wp_nonce_url(admin_url('admin.php?qrk_v4_toggle=off'), 'qrk_v4_toggle');
            echo '<div style="margin:8px 0 0;font-size:12px;color:#646970;">'
                . '<a href="' . esc_url($url) . '">Revenir à l\'ancienne interface</a></div>';
            return;
        }

        $url = wp_nonce_url(admin_url('admin.php?qrk_v4_toggle=on'), 'qrk_v4_toggle');
        echo '<div class="notice notice-info"><p>'
            . 'Nouvelle interface <strong>Kermesse</strong> disponible : menu simplifié, assistant de création, dossiers unifiés. '
            . '<a class="button button-primary" href="' . esc_url($url) . '" style="margin-left:8px;">Activer l\'interface Kermesse</a>'
            . '</p></div>';
    }

    /* ------------------------------------------------------------------ */
    /* Menu                                                                */
    /* ------------------------------------------------------------------ */

    public function menu() {
        if (!self::enabled()) {
            return;
        }

        add_menu_page(
            'Kermesse',
            'Kermesse',
            'manage_options',
            'qr-kermesse-v4-home',
            function() {
                // Accueil V4 = le tableau de bord existant (moteur validé)
                QR_Kermesse_Admin::get_instance()->admin_dashboard_page();
            },
            'dashicons-tickets-alt',
            3
        );

        $admin = QR_Kermesse_Admin::get_instance();

        // PAS de sous-page « Accueil » dupliquée : le top-level suffit (sinon rendu 2×).
        add_submenu_page('qr-kermesse-v4-home', 'Nouvel événement (assistant)', '+ Nouvel événement', 'manage_options', 'qr-kermesse-wizard', [$this, 'wizard_page']);

        add_submenu_page('qr-kermesse-v4-home', 'Événements', 'Événements', 'manage_options', 'qr-kermesse-v4-events', function() use ($admin) {
            $admin->events_page();
        });

        add_submenu_page('qr-kermesse-v4-home', 'Dossiers (validations)', 'Dossiers', 'manage_options', 'qr-kermesse-v4-dossiers', function() use ($admin) {
            $admin->validations_page();
        });

        add_submenu_page('qr-kermesse-v4-home', 'Emails', 'Emails', 'manage_options', 'qr-kermesse-v4-emails', [$this, 'emails_page']);

        // Statistiques avancées (page existante, moteur V3)
        if (class_exists('QR_Kermesse_Stats')) {
            $stats = QR_Kermesse_Stats::get_instance();
            if (is_callable([$stats, 'show_stats_page'])) {
                add_submenu_page('qr-kermesse-v4-home', 'Statistiques', 'Statistiques', 'manage_options', 'qr-kermesse-v4-stats', function() use ($stats) {
                    $stats->show_stats_page();
                });
            }
        }

        // Entrée (scanner) : lien DIRECT vers la page publique /scanner (pas de page intermédiaire)
        add_submenu_page('qr-kermesse-v4-home', 'Entrée (scanner)', 'Entrée (scanner)', 'manage_options', home_url('/scanner'), '');

    }

    /**
     * Masquer l'ancien menu QR Kermesse quand la V4 est active.
     * Pages conservées : routables par URL (pas de remove_submenu_page).
     */
    public function mask_legacy_menu() {
        if (!self::enabled()) {
            return;
        }
        echo '<style>
        #adminmenu li#toplevel_page_qr-kermesse-dashboard { display: none !important; }
        #adminmenu li#toplevel_page_qr-kermesse-v4-home li a[href$="page=qr-kermesse-codes"],
        #adminmenu li#toplevel_page_qr-kermesse-v4-home li a[href$="page=qr-kermesse-scanner-users"],
        #adminmenu li#toplevel_page_qr-kermesse-v4-home li a[href$="page=qr-kermesse-advanced-stats"],
        #adminmenu li#toplevel_page_qr-kermesse-v4-home li a[href$="page=qr-kermesse-email-config"] { display: none; }
        </style>';
    }

    /* ------------------------------------------------------------------ */
    /* Assistant de création d'événement                                   */
    /* ------------------------------------------------------------------ */

    public function maybe_handle_wizard() {
        if (($_POST['qrk_wizard_action'] ?? '') !== 'create_event') {
            return;
        }
        if (!current_user_can('manage_options')) {
            wp_die('Permissions insuffisantes.');
        }
        check_admin_referer('qrk_wizard', 'qrk_wizard_nonce');

        $db = QR_Kermesse_Database::get_instance();

        $name = sanitize_text_field($_POST['name'] ?? '');
        $date_start = sanitize_text_field($_POST['date_start'] ?? '');
        $date_end = sanitize_text_field($_POST['date_end'] ?? '');
        $location = sanitize_text_field($_POST['location'] ?? '');
        $description = sanitize_textarea_field($_POST['description'] ?? '');

        $errors = [];
        if ($name === '') { $errors[] = 'Le nom de l\'événement est obligatoire.'; }
        if ($date_start === '') { $errors[] = 'La date de début est obligatoire.'; }
        if ($date_end === '') { $errors[] = 'La date de fin est obligatoire.'; }
        if ($date_start && $date_end && strtotime($date_end) <= strtotime($date_start)) {
            $errors[] = 'La date de fin doit être postérieure à la date de début.';
        }
        if ($date_start && strtotime($date_start) < strtotime(date('Y-m-d'))) {
            $errors[] = 'La date de début ne peut pas être dans le passé.';
        }
        if (strtotime($date_start) > strtotime('+30 days')) {
            $errors[] = 'La date de début doit être dans les 30 jours.';
        }
        if ($errors) {
            set_transient('qrk_wizard_errors_' . get_current_user_id(), $errors, 120);
            wp_safe_redirect(admin_url('admin.php?page=qr-kermesse-wizard'));
            exit;
        }

        $signup = in_array($_POST['signup_mode'] ?? '', ['code', 'import', 'none'], true) ? ($_POST['signup_mode'] ?? 'code') : 'code';

        $event_id = $db->insert('events', [
            'name'                  => $name,
            'description'           => $description,
            'date_start'            => $date_start,
            'date_end'              => $date_end,
            'location'              => $location,
            'status'                => 'active',
            'allow_guests'          => isset($_POST['allow_guests']) ? 1 : 0,
            'default_guest_quota'   => intval($_POST['default_guest_quota'] ?? 0),
            'require_approval'      => 1,
            'auto_inscription'      => ($signup === 'code') ? 1 : 0,
            'inscription_deadline'  => !empty($_POST['inscription_deadline']) ? sanitize_text_field($_POST['inscription_deadline']) : null,
            'inscription_mode'      => ($_POST['inscription_type'] ?? 'family') === 'simple' ? 'simple' : 'family',
            'family_guests_enabled' => isset($_POST['family_guests_enabled']) ? 1 : 0,
            'created_at'            => current_time('mysql'),
            'updated_at'            => current_time('mysql'),
        ]);

        if (!$event_id) {
            set_transient('qrk_wizard_errors_' . get_current_user_id(), ['Impossible de créer l\'événement (erreur base de données).'], 120);
            wp_safe_redirect(admin_url('admin.php?page=qr-kermesse-wizard'));
            exit;
        }

        // Reprise des dossiers famille d'un événement précédent (moteur V3.0.39)
        $copy_report = null;
        $copy_source = intval($_POST['copy_from_event'] ?? 0);
        if ($copy_source > 0 && $copy_source !== $event_id) {
            $admin_instance = QR_Kermesse_Admin::get_instance();
            if (is_callable([$admin_instance, 'copy_participants'])) {
                $copy_result = $admin_instance->copy_participants($copy_source, $event_id);
                if (is_wp_error($copy_result)) {
                    $copy_report = ['error' => $copy_result->get_error_message()];
                } else {
                    $copy_report = [
                        'copied'  => intval($copy_result['copied'] ?? 0),
                        'families'=> intval($copy_result['families'] ?? 0),
                        'failed'  => intval($copy_result['failed'] ?? 0),
                    ];
                }
            }
        }

        // Mode code d'invitation : générer automatiquement les codes
        $code_generated = null;
        if ($signup === 'code') {
            $count = max(1, min(50, intval($_POST['code_count'] ?? 1)));
            $max_uses = max(1, min(999, intval($_POST['code_max_uses'] ?? 50)));
            $label = sanitize_text_field($_POST['code_label'] ?? '') ?: 'Invitation';
            for ($i = 0; $i < $count; $i++) {
                $code = $db->generate_secure_token(12);
                $attempts = 0;
                while ($attempts < 5 && $db->get_var(
                    "SELECT id FROM {$db->get_table_name('registration_codes')} WHERE code = %s", [$code]
                )) {
                    $code = $db->generate_secure_token(12);
                    $attempts++;
                }
                $ok = $db->insert('registration_codes', [
                    'event_id'   => $event_id,
                    'code'       => $code,
                    'label'      => $label,
                    'max_uses'   => $max_uses,
                    'used_count' => 0,
                    'active'     => 1,
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ]);
                if ($ok && $code_generated === null) {
                    $code_generated = $code;
                }
            }
        }

        wp_safe_redirect(admin_url('admin.php?page=qr-kermesse-wizard&saved=1&event_id=' . $event_id . '&signup=' . $signup . ($code_generated ? '&code=' . $code_generated : '') . ($copy_report ? '&copy=' . rawurlencode(json_encode($copy_report)) : '')));
        exit;
    }

    public function wizard_page() {
        $errors = get_transient('qrk_wizard_errors_' . get_current_user_id());
        if ($errors) {
            delete_transient('qrk_wizard_errors_' . get_current_user_id());
        }
        include QR_KERMESSE_PATH . 'templates/v4-wizard.php';
    }

    /* ------------------------------------------------------------------ */
    /* Hub Emails                                                          */
    /* ------------------------------------------------------------------ */

    public function emails_page() {
        include QR_KERMESSE_PATH . 'templates/v4-emails.php';
    }

    /* ------------------------------------------------------------------ */
    /* Entrée (scanner)                                                    */
    /* ------------------------------------------------------------------ */

    public function entry_page() {
        $url = home_url('/scanner');
        wp_safe_redirect($url);
        exit;
    }
}

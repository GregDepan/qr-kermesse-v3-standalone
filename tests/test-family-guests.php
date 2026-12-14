<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
/**
 * Test CLI des invités nommés du dossier famille + email adulte 2 + auto-sélection événement.
 *
 * Usage : php test-family-guests.php <scenario>
 * Scénarios : happy_no_guests | happy_with_guests | guests_disabled_html | guests_disabled_post |
 *             adult2_no_email | adult2_invalid_email | autoselect | qr_modify_guest | all
 *
 * Charge wp-load, simule des requêtes internes et vérifie les effets.
 */

if ($argc < 2) {
    fwrite(STDERR, "Usage: php test-family-guests.php <scenario>\n");
    exit(1);
}
$scenario = $argv[1];

require '/var/www/wordpress/wp-load.php';
// Fonctions d'admin nécessaires au rendu des pages admin en CLI (submit_button…)
require_once ABSPATH . 'wp-admin/includes/admin.php';

if (!class_exists('QR_Kermesse_Database')) {
    $base = '/root/.openclaw/workspace/qr-kermesse-github/includes/';
    require $base . 'class-qr-kermesse-database.php';
    require $base . 'class-qr-kermesse-cache.php';
    require $base . 'class-qr-kermesse-logger.php';
    require $base . 'class-qr-kermesse-security.php';
    require $base . 'class-qr-kermesse-email-log.php';
    require $base . 'class-qr-kermesse-email-template.php';
    require $base . 'class-qr-kermesse-email.php';
    require $base . 'class-qr-kermesse-public.php';
}
if (!class_exists('QR_Kermesse_Admin')) {
    require '/root/.openclaw/workspace/qr-kermesse-github/includes/class-qr-kermesse-admin.php';
}

// Convertir les wp_die en exceptions interceptables
add_filter('wp_die_handler', function () {
    return function ($message) {
        $msg = is_string($message) ? $message : (is_wp_error($message) ? $message->get_error_message() : 'wp_die');
        throw new Exception('WP_DIE: ' . $msg);
    };
});

// Mocker l'envoi d'emails (pas de serveur SMTP en CLI)
$GLOBALS['qrk_emails_sent'] = [];
add_filter('pre_wp_mail', function ($null, $attrs = []) {
    $GLOBALS['qrk_emails_sent'][] = $attrs['to'] ?? ($attrs['subject'] ?? '?');
    return true;
}, 10, 2);

// Utilisateur administrateur pour les actions admin (current_user_can)
$admin_user_id = get_current_user_id();
if (!current_user_can('manage_options')) {
    $existing = get_users(['role' => 'administrator', 'number' => 1]);
    if (!empty($existing)) {
        $admin_user_id = $existing[0]->ID;
    } else {
        $admin_user_id = wp_insert_user([
            'user_login' => 'qrk_guest_test_admin',
            'user_pass' => wp_generate_password(20),
            'user_email' => 'qrk-guest-test-admin@example.com',
            'role' => 'administrator'
        ]);
    }
    wp_set_current_user($admin_user_id);
}

$database = QR_Kermesse_Database::get_instance();
$database->update_database_structure();

// Événement de test (réutilise l'événement 1 s'il existe, sinon le crée)
$event = $database->get_row("SELECT * FROM {$database->get_table_name('events')} WHERE id = 1");
if (!$event) {
    $database->insert('events', [
        'name' => 'Kermesse Test Invites',
        'date_start' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'date_end' => date('Y-m-d H:i:s', strtotime('+7 days')),
        'status' => 'active',
        'auto_inscription' => 1,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql')
    ]);
}
$event_id = 1;

function set_event($database, $event_id, $fields) {
    $fields['updated_at'] = current_time('mysql');
    $database->update('events', $fields, ['id' => $event_id]);
}

function create_code($database, $event_id, $label, $max_uses = 10, $active = 1, $used_count = 0) {
    $code = $database->generate_secure_token(12);
    $id = $database->insert('registration_codes', [
        'event_id' => $event_id,
        'code' => $code,
        'label' => $label,
        'max_uses' => $max_uses,
        'used_count' => $used_count,
        'active' => $active,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql')
    ]);
    return ['id' => $id, 'code' => $code];
}

function clear_rate_limit() {
    if (class_exists('QR_Kermesse_Cache')) {
        $cache = QR_Kermesse_Cache::get_instance();
        if (method_exists($cache, 'delete')) {
            $cache->delete('rate_limit_self_register_127.0.0.1');
        }
    }
}

/** Appeler une méthode privée/protégée via réflexion */
function call_private($object, $method, ...$args) {
    $ref = new ReflectionMethod($object, $method);
    $ref->setAccessible(true);
    return $ref->invoke($object, ...$args);
}

/**
 * Simuler une soumission du formulaire famille (nouveau modèle : invités nommés).
 */
function simulate_family($code, $overrides = []) {
    $_GET = ['inscription_kermesse' => $code];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

    $form_token = 'TESTTOKEN' . uniqid();
    set_transient('qrk_reg_token_' . $form_token, 1, 15 * MINUTE_IN_SECONDS);
    clear_rate_limit();

    $email = $overrides['email'] ?? ('famille' . uniqid() . '@test-kermesse.fr');
    $children = $overrides['children'] ?? [['first_name' => 'Léa', 'last_name' => 'Dupont', 'class_name' => 'CE2 A']];
    $guests = $overrides['guests'] ?? [];
    $post = array_merge([
        'family_submit' => '1',
        'form_token' => $form_token,
        'website_url' => '',
        'adult1_first_name' => 'Marie',
        'adult1_last_name' => 'Dupont',
        'adult2_first_name' => 'Paul',
        'adult2_last_name' => 'Dupont',
        'adult2_email' => 'paul' . uniqid() . '@test-kermesse.fr',
        'email' => $email,
        'email_confirm' => $email,
        'rgpd_consent' => '1'
    ], $overrides);
    unset($post['children'], $post['guests']);

    foreach ($children as $child) {
        $post['child_first_name'][] = $child['first_name'] ?? '';
        $post['child_last_name'][] = $child['last_name'] ?? '';
        $post['child_class_name'][] = $child['class_name'] ?? '';
    }
    foreach ($guests as $guest) {
        $post['guest_first_name'][] = $guest['first_name'] ?? '';
        $post['guest_last_name'][] = $guest['last_name'] ?? '';
    }
    $_POST = $post;

    $exception = null;
    ob_start();
    try {
        call_private(QR_Kermesse_Public::get_instance(), 'process_family_registration', $code);
    } catch (Exception $e) {
        $exception = $e;
    }
    $output = ob_get_clean();
    return ['output' => $output, 'exception' => $exception, 'email' => $email];
}

function get_family_by_email($database, $event_id, $email) {
    return $database->get_row(
        "SELECT * FROM {$database->get_table_name('families')} WHERE event_id = %d AND email = %s",
        [$event_id, $email]
    );
}

function get_family_guests($database, $family_id) {
    return $database->get_results(
        "SELECT * FROM {$database->get_table_name('family_guests')} WHERE family_id = %d ORDER BY id ASC",
        [$family_id]
    );
}

$failures = 0;
function result($scenario, $pass, $detail = '') {
    global $failures;
    echo ($pass ? "PASS" : "FAIL") . " [$scenario] $detail\n";
    if (!$pass) { $failures++; }
    return $pass;
}

// Réinitialiser l'événement de test en état ouvert
set_event($database, $event_id, [
    'auto_inscription' => 1,
    'inscription_mode' => 'family',
    'inscription_deadline' => null,
    'date_end' => date('Y-m-d H:i:s', strtotime('+7 days')),
    'family_guests_enabled' => 0
]);

switch ($scenario) {

case 'happy_no_guests': {
    $c = create_code($database, $event_id, 'Sans invités');
    $r = simulate_family($c['code'], [
        'children' => [['first_name' => 'Léa', 'last_name' => 'Dupont', 'class_name' => 'CE2 A']]
    ]);
    $ok = !$r['exception'] && strpos($r['output'], 'Votre demande est enregistrée') !== false;
    $family = get_family_by_email($database, $event_id, $r['email']);
    if (!$family) { result($scenario, false, 'dossier famille non créé'); break; }
    $guests = get_family_guests($database, $family->id);

    $admin = QR_Kermesse_Admin::get_instance();
    $res = $admin->approve_family($family->id);
    $p = !is_wp_error($res) ? $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$res['participant_id']]) : null;
    // 2 adultes + 1 enfant, 0 invité → total 3
    $ok = $ok && count($guests) === 0 && $p && (int) $p->guest_quota === 3;
    result($scenario, $ok, sprintf('total attendu 3, obtenu %s, invités=%d, exception=%s',
        $p ? $p->guest_quota : '?', count($guests), $r['exception'] ? $r['exception']->getMessage() : 'non'));
    break;
}

case 'happy_with_guests': {
    set_event($database, $event_id, ['family_guests_enabled' => 1]);
    $c = create_code($database, $event_id, 'Avec invités');
    $r = simulate_family($c['code'], [
        'children' => [
            ['first_name' => 'Léa', 'last_name' => 'Dupont', 'class_name' => 'CE2 A'],
            ['first_name' => 'Tom', 'last_name' => 'Dupont', 'class_name' => 'CP B']
        ],
        'guests' => [
            ['first_name' => 'Hélène', 'last_name' => 'Dupont'],
            ['first_name' => 'Gérard', 'last_name' => 'Dupont']
        ]
    ]);
    $ok = !$r['exception'] && strpos($r['output'], 'Votre demande est enregistrée') !== false;
    $family = get_family_by_email($database, $event_id, $r['email']);
    if (!$family) { result($scenario, false, 'dossier famille non créé'); break; }
    $guests = get_family_guests($database, $family->id);
    $names = array_map(function ($g) { return $g->first_name . ' ' . $g->last_name; }, $guests);

    $admin = QR_Kermesse_Admin::get_instance();
    $res = $admin->approve_family($family->id);
    $p = !is_wp_error($res) ? $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$res['participant_id']]) : null;
    // 2 adultes + 2 enfants + 2 invités nommés → total 6
    $ok = $ok && count($guests) === 2
        && in_array('Hélène Dupont', $names) && in_array('Gérard Dupont', $names)
        && (int) $family->adult1_guests === 0 && (int) $family->adult2_guests === 0
        && $p && (int) $p->guest_quota === 6;
    result($scenario, $ok, sprintf('total attendu 6, obtenu %s, invités=%d (%s)',
        $p ? $p->guest_quota : '?', count($guests), implode(', ', $names)));
    set_event($database, $event_id, ['family_guests_enabled' => 0]);
    break;
}

case 'guests_disabled_html': {
    set_event($database, $event_id, ['family_guests_enabled' => 0]);
    $c = create_code($database, $event_id, 'HTML sans invités');
    $_GET = ['inscription_kermesse' => $c['code']];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $code_row = call_private(QR_Kermesse_Public::get_instance(), 'get_registration_code', $c['code']);
    $event = call_private(QR_Kermesse_Public::get_instance(), 'get_event_for_registration', $code_row);
    ob_start();
    call_private(QR_Kermesse_Public::get_instance(), 'display_family_registration_form', $code_row, $event);
    $html = ob_get_clean();
    $ok = strpos($html, 'guest_first_name') === false
        && strpos($html, 'adult1_guests') === false
        && strpos($html, 'adult2_guests') === false
        && strpos($html, 'Invités supplémentaires') === false
        && strpos($html, 'adult2_email') !== false;
    result($scenario, $ok, 'option désactivée : champs invités absents du HTML, adult2_email présent = ' .
        ($ok ? 'oui' : 'non'));
    break;
}

case 'guests_disabled_post': {
    set_event($database, $event_id, ['family_guests_enabled' => 0]);
    $c = create_code($database, $event_id, 'Invités refusés');
    $r = simulate_family($c['code'], [
        'guests' => [['first_name' => 'Fautif', 'last_name' => 'Refuse']]
    ]);
    $ok = $r['exception'] && strpos($r['exception']->getMessage(), 'invités supplémentaires ne sont pas autorisés') !== false;
    $family = get_family_by_email($database, $event_id, $r['email']);
    $ok = $ok && !$family; // rien créé
    result($scenario, $ok, 'invités refusés côté serveur : ' . ($r['exception'] ? $r['exception']->getMessage() : 'accepté !'));
    break;
}

case 'adult2_no_email': {
    $c = create_code($database, $event_id, 'Adulte2 sans email');
    $r = simulate_family($c['code'], ['adult2_email' => '']);
    $ok = $r['exception'] && strpos($r['exception']->getMessage(), 'email de l\'adulte 2') !== false;
    result($scenario, $ok, 'adulte 2 sans email refusé : ' . ($r['exception'] ? $r['exception']->getMessage() : 'accepté !'));
    break;
}

case 'adult2_invalid_email': {
    $c = create_code($database, $event_id, 'Adulte2 email invalide');
    $r = simulate_family($c['code'], ['adult2_email' => 'pas-un-email']);
    $ok = $r['exception'] && strpos($r['exception']->getMessage(), 'pas valide') !== false;
    result($scenario, $ok, 'adulte 2 email invalide refusé : ' . ($r['exception'] ? $r['exception']->getMessage() : 'accepté !'));
    break;
}

case 'autoselect': {
    // Rendu des pages admin avec la base actuelle (>1 événements → sélecteur présent)
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = [];
    ob_start();
    call_private(QR_Kermesse_Admin::get_instance(), 'codes_page');
    $html_multi = ob_get_clean();
    $multi_has_select = strpos($html_multi, 'id="event-select"') !== false;

    // Base à 1 seul événement : masquer les autres dans une transaction, puis ROLLBACK
    global $wpdb;
    $wpdb->query('START TRANSACTION');
    $others = $wpdb->get_col($wpdb->prepare(
        "SELECT id FROM {$database->get_table_name('events')} WHERE id != %d", $event_id));
    if (!empty($others)) {
        $wpdb->query("DELETE FROM {$database->get_table_name('events')} WHERE id != " . intval($event_id));
    }
    $single_event_name = $database->get_var("SELECT name FROM {$database->get_table_name('events')} WHERE id = %d", [$event_id]);

    $_GET = [];
    ob_start();
    call_private(QR_Kermesse_Admin::get_instance(), 'codes_page');
    $html_one = ob_get_clean();
    $codes_no_select = strpos($html_one, 'id="event-select"') === false;
    $codes_title = strpos($html_one, 'Codes d\'inscription — ' . $single_event_name) !== false;

    $_GET = [];
    ob_start();
    call_private(QR_Kermesse_Admin::get_instance(), 'families_page');
    $html_fam = ob_get_clean();
    $fam_no_select = strpos($html_fam, 'id="families-event-select"') === false;
    $fam_title = strpos($html_fam, 'Inscriptions à valider — ' . $single_event_name) !== false;

    $wpdb->query('ROLLBACK');

    $ok = $multi_has_select && $codes_no_select && $codes_title && $fam_no_select && $fam_title;
    result($scenario, $ok, sprintf('multi-événements: sélecteur=%s | 1 événement: codes sans sélecteur=%s, titre codes=%s, familles sans sélecteur=%s, titre familles=%s',
        $multi_has_select ? 'oui' : 'non', $codes_no_select ? 'oui' : 'non',
        $codes_title ? 'oui' : 'non', $fam_no_select ? 'oui' : 'non', $fam_title ? 'oui' : 'non'));
    break;
}

case 'qr_modify_guest': {
    set_event($database, $event_id, ['family_guests_enabled' => 1]);
    $c = create_code($database, $event_id, 'Modify invités');
    $r = simulate_family($c['code'], [
        'children' => [['first_name' => 'Zoé', 'last_name' => 'Petit', 'class_name' => 'GS']],
        'guests' => [['first_name' => 'Hélène', 'last_name' => 'Dupont']]
    ]);
    $family = get_family_by_email($database, $event_id, $r['email']);
    $admin = QR_Kermesse_Admin::get_instance();
    $res = $admin->approve_family($family->id);
    if (is_wp_error($res)) { result($scenario, false, 'approbation: ' . $res->get_error_message()); break; }
    $p = $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$res['participant_id']]);
    // 2 adultes + 1 enfant + 1 invité = 4
    $ok0 = (int) $p->guest_quota === 4;

    // Modification via /qr-modify : maintenant enregistrée comme PROPOSITION (données inchangées)
    $GLOBALS['qrk_modify_guest_ctx'] = [
        'family_id' => $family->id,
        'participant_id' => $res['participant_id'],
        'quota_before' => (int) $p->guest_quota
    ];
    register_shutdown_function(function () {
        global $database, $failures;
        $ctx = $GLOBALS['qrk_modify_guest_ctx'];
        $family = $database->get_row("SELECT * FROM {$database->get_table_name('families')} WHERE id = %d", [$ctx['family_id']]);
        $guests = get_family_guests($database, $ctx['family_id']);
        $p2 = $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$ctx['participant_id']]);
        // 1) Proposition stockée, données approuvées inchangées
        $proposal = json_decode((string) $family->pending_changes, true);
        $names = array_map(function ($g) { return $g->first_name; }, $guests);
        $ok = is_array($proposal) && count($proposal['guests']) === 2
            && count($guests) === 1 && in_array('Hélène', $names)
            && (int) $p2->guest_quota === $ctx['quota_before'];
        echo ($ok ? 'PASS' : 'FAIL') . " [qr_modify_guest] proposition stockée, quota inchangé {$ctx['quota_before']}→{$p2->guest_quota}, invités approuvés=" .
            count($guests) . "\n";
        if (!$ok) { $failures++; }

        // 2) Application par l'admin → 2 adultes + 1 enfant + 2 invités = 5
        $admin = QR_Kermesse_Admin::get_instance();
        $res = $admin->apply_family_changes($ctx['family_id']);
        $guests2 = get_family_guests($database, $ctx['family_id']);
        $p3 = $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$ctx['participant_id']]);
        $names2 = array_map(function ($g) { return $g->first_name; }, $guests2);
        $ok2 = !is_wp_error($res) && count($guests2) === 2 && in_array('Hélène', $names2) && in_array('Gérard', $names2)
            && (int) $p3->guest_quota === 5
            && empty($database->get_var("SELECT pending_changes FROM {$database->get_table_name('families')} WHERE id = %d", [$ctx['family_id']]));
        echo ($ok2 ? 'PASS' : 'FAIL') . " [qr_modify_guest] application admin: quota {$ctx['quota_before']}→{$p3->guest_quota} (attendu 5), invités=" .
            count($guests2) . " (" . implode(',', $names2) . ")\n";
        if (!$ok2) { $failures++; }
    });

    $nonce = wp_create_nonce('qr_modify_family');
    clear_rate_limit();
    $_POST = [
        'family_modify_submit' => '1',
        'nonce' => $nonce,
        'guest_first_name' => ['Hélène', 'Gérard'],
        'guest_last_name' => ['Dupont', 'Dupont'],
        'adult2_email' => 'marc.petit@test-kermesse.fr',
        'child_first_name' => ['Zoé'],
        'child_last_name' => ['Petit'],
        'child_class_name' => ['GS']
    ];
    $participant_full = $database->get_row(
        "SELECT p.*, e.name as event_name, e.allow_guests, e.require_approval, e.family_guests_enabled
         FROM {$database->get_table_name('participants')} p
         JOIN {$database->get_table_name('events')} e ON p.event_id = e.id WHERE p.id = %d", [$res['participant_id']]);
    ob_start();
    if (!$ok0) { echo "FAIL [qr_modify_guest] quota initial attendu 4, obtenu {$p->guest_quota}\n"; }
    call_private(QR_Kermesse_Public::get_instance(), 'process_family_modification', $participant_full, $p->modification_token);
    // exit à l'intérieur → le shutdown ci-dessus exécute les vérifications
    break;
}

case 'all': {
    $scenarios = ['happy_no_guests', 'happy_with_guests', 'guests_disabled_html', 'guests_disabled_post',
                  'adult2_no_email', 'adult2_invalid_email', 'autoselect', 'qr_modify_guest'];
    $fail = 0;
    foreach ($scenarios as $s) {
        $cmd = 'php ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($s) . ' 2>&1';
        echo "=== $s ===\n";
        system($cmd, $code);
        if ($code !== 0) { $fail++; }
    }
    exit($fail > 0 ? 1 : 0);
}

default:
    fwrite(STDERR, "Scénario inconnu : $scenario\n");
    exit(1);
}

exit($failures > 0 ? 1 : 0);

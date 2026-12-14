<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
/**
 * Test CLI de la validation des modifications de dossier famille (proposition pending_changes),
 * + suppression individuelle/en masse des dossiers.
 *
 * Usage : php test-family-modifications.php <scenario>
 * Scénarios : proposal | apply | reject | replace | nochange | bandeau | delete | bulk | all
 *
 * Charge wp-load, simule des requêtes internes et vérifie les effets.
 */

if ($argc < 2) {
    fwrite(STDERR, "Usage: php test-family-modifications.php <scenario>\n");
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
            'user_login' => 'qrk_modif_test_admin',
            'user_pass' => wp_generate_password(20),
            'user_email' => 'qrk-modif-test-admin@example.com',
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
        'name' => 'Kermesse Test Modifications',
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

function create_code($database, $event_id, $label, $max_uses = 10, $active = 1) {
    $code = $database->generate_secure_token(12);
    $id = $database->insert('registration_codes', [
        'event_id' => $event_id,
        'code' => $code,
        'label' => $label,
        'max_uses' => $max_uses,
        'used_count' => 0,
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
 * Simuler l'auto-inscription d'une famille (comme via /?inscription_kermesse=CODE).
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
    $adult2_email = $overrides['adult2_email'] ?? ('paul' . uniqid() . '@test-kermesse.fr');
    $post = [
        'family_submit' => '1',
        'form_token' => $form_token,
        'website_url' => '',
        'adult1_first_name' => 'Marie',
        'adult1_last_name' => 'Dupont',
        'adult2_first_name' => 'Paul',
        'adult2_last_name' => 'Dupont',
        'adult2_email' => $adult2_email,
        'email' => $email,
        'email_confirm' => $email,
        'rgpd_consent' => '1'
    ];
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
    return ['output' => $output, 'exception' => $exception, 'email' => $email, 'adult2_email' => $adult2_email];
}

function get_family_by_email($database, $event_id, $email) {
    return $database->get_row(
        "SELECT * FROM {$database->get_table_name('families')} WHERE event_id = %d AND email = %s",
        [$event_id, $email]
    );
}

function get_family_children($database, $family_id) {
    return $database->get_results(
        "SELECT * FROM {$database->get_table_name('family_children')} WHERE family_id = %d ORDER BY id ASC",
        [$family_id]
    );
}

function get_family_guests($database, $family_id) {
    return $database->get_results(
        "SELECT * FROM {$database->get_table_name('family_guests')} WHERE family_id = %d ORDER BY id ASC",
        [$family_id]
    );
}

/**
 * Créer une famille (auto-inscription simulée) et l'approuver → participant famille.
 * Retourne ['family', 'participant' (avec champs événement), 'approve_result', 'registration'] ou WP_Error.
 */
function create_approved_family($database, $event_id, $label, $children = null, $guests = []) {
    set_event($database, $event_id, ['family_guests_enabled' => 1, 'auto_inscription' => 1, 'inscription_mode' => 'family']);
    $c = create_code($database, $event_id, $label);
    $r = simulate_family($c['code'], [
        'children' => $children ?: [['first_name' => 'Léa', 'last_name' => 'Dupont', 'class_name' => 'CE2 A']],
        'guests' => $guests
    ]);
    $family = get_family_by_email($database, $event_id, $r['email']);
    if (!$family) {
        $err = $r['exception'] ? $r['exception']->getMessage() : 'raison inconnue';
        return new WP_Error('no_family', 'dossier famille non créé: ' . $err);
    }
    $admin = QR_Kermesse_Admin::get_instance();
    $res = $admin->approve_family($family->id);
    if (is_wp_error($res)) {
        return $res;
    }
    $family = $database->get_row(
        "SELECT * FROM {$database->get_table_name('families')} WHERE id = %d",
        [$family->id]
    );
    $participant = $database->get_row(
        "SELECT p.*, e.name as event_name, e.allow_guests, e.require_approval, e.family_guests_enabled
         FROM {$database->get_table_name('participants')} p
         JOIN {$database->get_table_name('events')} e ON p.event_id = e.id WHERE p.id = %d",
        [$res['participant_id']]
    );
    return ['family' => $family, 'participant' => $participant, 'approve_result' => $res, 'registration' => $r];
}

/**
 * Simuler une soumission du formulaire /qr-modify famille.
 * Retourne ['redirect' => URL|null, 'exception'].
 */
function simulate_modify($participant, $token, $children, $guests, $adult2_email = null) {
    clear_rate_limit();
    $post = [
        'family_modify_submit' => '1',
        'nonce' => wp_create_nonce('qr_modify_family')
    ];
    foreach ($children as $child) {
        $post['child_first_name'][] = $child['first_name'] ?? '';
        $post['child_last_name'][] = $child['last_name'] ?? '';
        $post['child_class_name'][] = $child['class_name'] ?? '';
    }
    foreach ($guests as $guest) {
        $post['guest_first_name'][] = $guest['first_name'] ?? '';
        $post['guest_last_name'][] = $guest['last_name'] ?? '';
    }
    $post['adult2_email'] = $adult2_email !== null ? $adult2_email : (string) ($participant->adult2_email ?? '');
    $_POST = $post;
    $_GET = [];

    $exception = null;
    $redirect = null;
    ob_start();
    try {
        $redirect = call_private(QR_Kermesse_Public::get_instance(), 'process_family_modification', $participant, $token);
    } catch (Exception $e) {
        $exception = $e;
    }
    ob_end_clean();
    return ['redirect' => $redirect, 'exception' => $exception];
}

$failures = 0;
function result($scenario, $pass, $detail = '') {
    global $failures;
    echo ($pass ? "PASS" : "FAIL") . " [$scenario] $detail\n";
    if (!$pass) { $failures++; }
    return $pass;
}

switch ($scenario) {

case 'proposal': {
    $ctx = create_approved_family($database, $event_id, 'Modif proposition');
    if (is_wp_error($ctx)) { result($scenario, false, $ctx->get_error_message()); break; }
    $family = $ctx['family'];
    $participant = $ctx['participant'];
    $ok = (int) $participant->guest_quota === 3; // 2 adultes + 1 enfant
    $qr_before = $participant->qr_code;

    $r = simulate_modify($participant, $participant->modification_token,
        [['first_name' => 'Nina', 'last_name' => 'Dupont', 'class_name' => 'CM1'],
         ['first_name' => 'Tom', 'last_name' => 'Dupont', 'class_name' => 'CP B']],
        [['first_name' => 'Gérard', 'last_name' => 'Dupont']],
        $ctx['registration']['adult2_email']);

    $family = $database->get_row("SELECT * FROM {$database->get_table_name('families')} WHERE id = %d", [$family->id]);
    $children = get_family_children($database, $family->id);
    $guests = get_family_guests($database, $family->id);
    $participant2 = $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$participant->id]);
    $proposal = json_decode((string) $family->pending_changes, true);

    $ok = $ok && strpos((string) $r['redirect'], 'changes_saved=1') !== false && !$r['exception'];
    $ok = $ok && !empty($family->pending_changes) && !empty($family->pending_changes_at);
    $ok = $ok && is_array($proposal) && count($proposal['children']) === 2
        && $proposal['children'][0]['first_name'] === 'Nina' && $proposal['children'][1]['class_name'] === 'CP B'
        && count($proposal['guests']) === 1 && $proposal['guests'][0]['last_name'] === 'Dupont'
        && $proposal['adult2_email'] === $ctx['registration']['adult2_email'];
    // Données approuvées INCHANGÉES
    $ok = $ok && count($children) === 1 && $children[0]->first_name === 'Léa';
    $ok = $ok && count($guests) === 0;
    $ok = $ok && (int) $participant2->guest_quota === 3 && $participant2->qr_code === $qr_before;

    result($scenario, $ok, sprintf('redirect=%s, proposal children=%s, db children=%d, guests=%d, quota=%s, exception=%s',
        $r['redirect'] ?: 'null', is_array($proposal) ? count($proposal['children']) : 'null',
        count($children), count($guests), $participant2->guest_quota, $r['exception'] ? $r['exception']->getMessage() : 'non'));
    break;
}

case 'apply': {
    $ctx = create_approved_family($database, $event_id, 'Modif application');
    if (is_wp_error($ctx)) { result($scenario, false, $ctx->get_error_message()); break; }
    $family = $ctx['family'];
    $participant = $ctx['participant'];
    $old_adult2_email = $ctx['registration']['adult2_email'];
    $new_adult2_email = 'paul.dupont-' . uniqid() . '@test-kermesse.fr';

    // Proposition : enfant remplacé (1) + 1 invité ajouté + email adulte 2 modifié → 2+1+1 = 4
    simulate_modify($participant, $participant->modification_token,
        [['first_name' => 'Zoé', 'last_name' => 'Dupont', 'class_name' => 'GS']],
        [['first_name' => 'Hélène', 'last_name' => 'Martin']],
        $new_adult2_email);

    $family = $database->get_row("SELECT * FROM {$database->get_table_name('families')} WHERE id = %d", [$family->id]);
    $admin = QR_Kermesse_Admin::get_instance();
    $res = $admin->apply_family_changes($family->id);
    if (is_wp_error($res)) { result($scenario, false, 'apply: ' . $res->get_error_message()); break; }

    $family2 = $database->get_row("SELECT * FROM {$database->get_table_name('families')} WHERE id = %d", [$family->id]);
    $children = get_family_children($database, $family->id);
    $guests = get_family_guests($database, $family->id);
    $participant2 = $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$participant->id]);

    $ok = (int) $res['total'] === 4;
    $ok = $ok && count($children) === 1 && $children[0]->first_name === 'Zoé' && $children[0]->class_name === 'GS';
    $ok = $ok && count($guests) === 1 && $guests[0]->first_name === 'Hélène' && $guests[0]->last_name === 'Martin';
    $ok = $ok && $family2->adult2_email === $new_adult2_email;
    $ok = $ok && (int) $participant2->guest_quota === 4;
    $ok = $ok && empty($family2->pending_changes) && empty($family2->pending_changes_at)
        && !empty($family2->decided_at);

    result($scenario, $ok, sprintf('total=%s, enfants=%d (Zoé), invités=%d (Hélène), adult2_email=%s→%s, quota=%s, pending vidées=%s',
        $res['total'], count($children), count($guests), $old_adult2_email, $family2->adult2_email,
        $participant2->guest_quota, empty($family2->pending_changes) ? 'oui' : 'non'));
    break;
}

case 'reject': {
    $ctx = create_approved_family($database, $event_id, 'Modif rejet');
    if (is_wp_error($ctx)) { result($scenario, false, $ctx->get_error_message()); break; }
    $family = $ctx['family'];
    $participant = $ctx['participant'];
    $quota_before = (int) $participant->guest_quota;

    simulate_modify($participant, $participant->modification_token,
        [['first_name' => 'Nina', 'last_name' => 'Dupont', 'class_name' => 'CM1']],
        [['first_name' => 'Gérard', 'last_name' => 'Dupont']],
        $ctx['registration']['adult2_email']);

    $admin = QR_Kermesse_Admin::get_instance();
    $res = $admin->reject_family_changes($family->id, 'noms incomplets');
    if (is_wp_error($res)) { result($scenario, false, 'reject: ' . $res->get_error_message()); break; }

    $family2 = $database->get_row("SELECT * FROM {$database->get_table_name('families')} WHERE id = %d", [$family->id]);
    $children = get_family_children($database, $family->id);
    $guests = get_family_guests($database, $family->id);
    $participant2 = $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$participant->id]);

    $ok = count($children) === 1 && $children[0]->first_name === 'Léa';
    $ok = $ok && count($guests) === 0;
    $ok = $ok && (int) $participant2->guest_quota === $quota_before;
    $ok = $ok && empty($family2->pending_changes) && empty($family2->pending_changes_at);
    $ok = $ok && $family2->admin_note === 'noms incomplets';

    result($scenario, $ok, sprintf('enfants=%d (Léa), invités=%d, quota=%s (inchangé), pending vidées, note=%s',
        count($children), count($guests), $participant2->guest_quota, $family2->admin_note));
    break;
}

case 'replace': {
    $ctx = create_approved_family($database, $event_id, 'Modif remplacement');
    if (is_wp_error($ctx)) { result($scenario, false, $ctx->get_error_message()); break; }
    $family = $ctx['family'];
    $participant = $ctx['participant'];

    simulate_modify($participant, $participant->modification_token,
        [['first_name' => 'Nina', 'last_name' => 'Dupont', 'class_name' => 'CM1']], [],
        $ctx['registration']['adult2_email']);
    $p1 = $database->get_var("SELECT pending_changes FROM {$database->get_table_name('families')} WHERE id = %d", [$family->id]);
    $at1 = $database->get_var("SELECT pending_changes_at FROM {$database->get_table_name('families')} WHERE id = %d", [$family->id]);

    // Deuxième soumission : REMPLACE la première
    simulate_modify($participant, $participant->modification_token,
        [['first_name' => 'Marc', 'last_name' => 'Dupont', 'class_name' => 'CP']],
        [['first_name' => 'Léo', 'last_name' => 'Durand']],
        $ctx['registration']['adult2_email']);

    $family2 = $database->get_row("SELECT * FROM {$database->get_table_name('families')} WHERE id = %d", [$family->id]);
    $proposal = json_decode((string) $family2->pending_changes, true);
    $children = get_family_children($database, $family->id);

    $ok = !empty($p1) && strpos($p1, 'Nina') !== false;
    $ok = $ok && is_array($proposal) && count($proposal['children']) === 1
        && $proposal['children'][0]['first_name'] === 'Marc'
        && count($proposal['guests']) === 1 && $proposal['guests'][0]['first_name'] === 'Léo';
    $ok = $ok && !empty($family2->pending_changes_at) && $family2->pending_changes_at >= $at1;
    $ok = $ok && count($children) === 1 && $children[0]->first_name === 'Léa'; // toujours inchangé

    result($scenario, $ok, 'proposition remplacée (Marc + Léo), enfants approuvés toujours Léa');
    break;
}

case 'nochange': {
    $ctx = create_approved_family($database, $event_id, 'Modif sans changement');
    if (is_wp_error($ctx)) { result($scenario, false, $ctx->get_error_message()); break; }
    $family = $ctx['family'];
    $participant = $ctx['participant'];

    // Soumission identique à l'état approuvé
    $r = simulate_modify($participant, $participant->modification_token,
        [['first_name' => 'Léa', 'last_name' => 'Dupont', 'class_name' => 'CE2 A']], [],
        $ctx['registration']['adult2_email']);

    $family2 = $database->get_row("SELECT * FROM {$database->get_table_name('families')} WHERE id = %d", [$family->id]);

    $ok = !$r['exception'] && strpos((string) $r['redirect'], 'nochange=1') !== false;
    $ok = $ok && empty($family2->pending_changes) && empty($family2->pending_changes_at);

    result($scenario, $ok, sprintf('redirect=%s, pending_changes vide=%s',
        $r['redirect'] ?: 'null', empty($family2->pending_changes) ? 'oui' : 'non'));
    break;
}

case 'bandeau': {
    $ctx = create_approved_family($database, $event_id, 'Modif bandeau');
    if (is_wp_error($ctx)) { result($scenario, false, $ctx->get_error_message()); break; }
    $family = $ctx['family'];
    $participant = $ctx['participant'];

    simulate_modify($participant, $participant->modification_token,
        [['first_name' => 'Nina', 'last_name' => 'Dupont', 'class_name' => 'CM1']], [],
        $ctx['registration']['adult2_email']);

    $_GET = [];
    ob_start();
    call_private(QR_Kermesse_Public::get_instance(), 'display_family_modification_form', $participant);
    $html = ob_get_clean();

    $ok = strpos($html, 'Des modifications sont en attente de validation') !== false
        && strpos($html, 'une nouvelle soumission remplacera la proposition') !== false;

    // Et sans proposition en attente : pas de bandeau
    $admin = QR_Kermesse_Admin::get_instance();
    $admin->reject_family_changes($family->id, '');
    ob_start();
    call_private(QR_Kermesse_Public::get_instance(), 'display_family_modification_form', $participant);
    $html2 = ob_get_clean();
    $ok = $ok && strpos($html2, 'Des modifications sont en attente de validation') === false;

    result($scenario, $ok, 'bandeau affiché avec pending_changes, absent sinon');
    break;
}

case 'delete': {
    $ctx = create_approved_family($database, $event_id, 'Suppression simple');
    if (is_wp_error($ctx)) { result($scenario, false, $ctx->get_error_message()); break; }
    $family = $ctx['family'];
    $participant = $ctx['participant'];

    $admin = QR_Kermesse_Admin::get_instance();
    $res = $admin->delete_family($family->id);
    if (is_wp_error($res)) { result($scenario, false, 'delete: ' . $res->get_error_message()); break; }

    $f = $database->get_var("SELECT COUNT(*) FROM {$database->get_table_name('families')} WHERE id = %d", [$family->id]);
    $c = $database->get_var("SELECT COUNT(*) FROM {$database->get_table_name('family_children')} WHERE family_id = %d", [$family->id]);
    $g = $database->get_var("SELECT COUNT(*) FROM {$database->get_table_name('family_guests')} WHERE family_id = %d", [$family->id]);
    $p = $database->get_var("SELECT COUNT(*) FROM {$database->get_table_name('participants')} WHERE id = %d", [$participant->id]);

    $ok = $res['participant_removed'] === true && (int) $f === 0 && (int) $c === 0 && (int) $g === 0 && (int) $p === 0;
    result($scenario, $ok, sprintf('families=%d children=%d guests=%d participant=%d removed=%s',
        $f, $c, $g, $p, $res['participant_removed'] ? 'oui' : 'non'));
    break;
}

case 'bulk': {
    // A et B pending, C approuvé → bulk_approve ne traite que A et B ; bulk_delete supprime tout
    set_event($database, $event_id, ['family_guests_enabled' => 1, 'auto_inscription' => 1, 'inscription_mode' => 'family']);
    $ids = [];
    foreach (['Groupe A', 'Groupe B'] as $label) {
        $c = create_code($database, $event_id, $label);
        $r = simulate_family($c['code'], ['children' => [['first_name' => 'Enfant' . $label, 'last_name' => 'Test', 'class_name' => 'CP']]]);
        $f = get_family_by_email($database, $event_id, $r['email']);
        if ($f) { $ids[] = (int) $f->id; }
    }
    $ctx = create_approved_family($database, $event_id, 'Groupe C');
    if (is_wp_error($ctx)) { result($scenario, false, $ctx->get_error_message()); break; }
    $ids[] = (int) $ctx['family']->id;
    $approved_participant_id = (int) $ctx['participant']->id;

    // bulk_approve via la page admin (POST complet avec nonce)
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = [
        'families_action' => 'bulk_approve',
        'family_ids' => implode(',', $ids),
        'qr_kermesse_families_nonce' => wp_create_nonce('qr_kermesse_families')
    ];
    $_GET = ['event_id' => $event_id];
    ob_start();
    QR_Kermesse_Admin::get_instance()->families_page();
    $html = ob_get_clean();

    $statuses = [];
    foreach ($ids as $fid) {
        $statuses[$fid] = $database->get_var("SELECT status FROM {$database->get_table_name('families')} WHERE id = %d", [$fid]);
    }
    $ok = $statuses[$ids[0]] === 'approved' && $statuses[$ids[1]] === 'approved' && $statuses[$ids[2]] === 'approved'
        && strpos($html, '2 dossier(s) approuvé(s)') !== false;

    // bulk_delete des 3 dossiers (dont 1 participant lié)
    $_POST = [
        'families_action' => 'bulk_delete',
        'family_ids' => implode(',', $ids),
        'qr_kermesse_families_nonce' => wp_create_nonce('qr_kermesse_families')
    ];
    ob_start();
    QR_Kermesse_Admin::get_instance()->families_page();
    $html2 = ob_get_clean();

    $remaining = 0;
    $p_remaining = 0;
    foreach ($ids as $fid) {
        if ($database->get_var("SELECT COUNT(*) FROM {$database->get_table_name('families')} WHERE id = %d", [$fid])) { $remaining++; }
    }
    $p_remaining = $database->get_var("SELECT COUNT(*) FROM {$database->get_table_name('participants')} WHERE id = %d", [$approved_participant_id]);
    $ok = $ok && $remaining === 0 && (int) $p_remaining === 0
        && strpos($html2, '3 dossier(s) supprimé(s), 3 participant(s) retiré(s)') !== false;

    result($scenario, $ok, sprintf('statuts=%s, restants=%d, participant restant=%d',
        implode('/', array_values($statuses)), $remaining, $p_remaining));
    break;
}

case 'all': {
    $scenarios = ['proposal', 'apply', 'reject', 'replace', 'nochange', 'bandeau', 'delete', 'bulk'];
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

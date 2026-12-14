<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
/**
 * Test CLI de l'auto-inscription DOSSIER FAMILLE (avec validation admin).
 *
 * Usage : php test-family-registration.php <scenario>
 * Scénarios : happy | approve | separate_families | exhausted_code |
 *             duplicate_email | too_many_children | guests_bounds | modify_family | all
 *
 * Charge wp-load, simule des requêtes internes et vérifie les effets.
 */

if ($argc < 2) {
    fwrite(STDERR, "Usage: php test-family-registration.php <scenario>\n");
    exit(1);
}
$scenario = $argv[1];

require '/var/www/wordpress/wp-load.php';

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

// Mocker l'envoi d'emails (pas de serveur SMTP en CLI) + tracer les emails envoyés
$GLOBALS['qrk_emails_sent'] = [];
add_filter('pre_wp_mail', function ($null, $attrs = []) {
    $GLOBALS['qrk_emails_sent'][] = $attrs['to'] ?? ($attrs['subject'] ?? '?');
    return true; // court-circuite wp_mail : succès simulé
}, 10, 2);

// Utilisateur administrateur pour les actions admin (current_user_can)
$admin_user_id = get_current_user_id();
if (!current_user_can('manage_options')) {
    $existing = get_users(['role' => 'administrator', 'number' => 1]);
    if (!empty($existing)) {
        $admin_user_id = $existing[0]->ID;
    } else {
        $admin_user_id = wp_insert_user([
            'user_login' => 'qrk_family_test_admin',
            'user_pass' => wp_generate_password(20),
            'user_email' => 'qrk-family-test-admin@example.com',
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
        'name' => 'Kermesse Test Famille',
        'date_start' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'date_end' => date('Y-m-d H:i:s', strtotime('+7 days')),
        'status' => 'active',
        'auto_inscription' => 1,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql')
    ]);
    $event_id = $database->get_var("SELECT MAX(id) FROM {$database->get_table_name('events')}");
} else {
    $event_id = 1;
}
$event_id = intval($event_id);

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

/**
 * Simuler une soumission du formulaire famille.
 * handle_self_registration se termine par exit : la sortie est capturée
 * via un callback de buffer écrit dans un fichier d'état.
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
    $post = array_merge([
        'family_submit' => '1',
        'form_token' => $form_token,
        'website_url' => '',
        'adult1_first_name' => 'Marie',
        'adult1_last_name' => 'Dupont',
        'adult2_first_name' => 'Paul',
        'adult2_last_name' => 'Dupont',
        'adult2_email' => 'paul' . uniqid() . '@test-kermesse.fr',
        'adult1_guests' => '2',
        'adult2_guests' => '1',
        'email' => $email,
        'email_confirm' => $email,
        'rgpd_consent' => '1'
    ], $overrides);
    unset($post['children']);

    $n = 0;
    foreach ($children as $child) {
        $post['child_first_name'][] = $child['first_name'] ?? '';
        $post['child_last_name'][] = $child['last_name'] ?? '';
        $post['child_class_name'][] = $child['class_name'] ?? '';
        $n++;
    }
    if ($n === 0) {
        $post['child_first_name'] = [''];
        $post['child_last_name'] = [''];
        $post['child_class_name'] = [''];
    }
    $_POST = $post;

    $state_file = tempnam(sys_get_temp_dir(), 'qrk_family_state_');
    ob_start(function ($buffer) use ($state_file, $email) {
        file_put_contents($state_file, json_encode(['output' => $buffer, 'email' => $email]));
        return $buffer;
    });
    $exception = null;
    try {
        // process_family_registration ne fait PAS de exit (contrairement à
        // handle_self_registration) → utilisable directement en CLI
        call_private(QR_Kermesse_Public::get_instance(), 'process_family_registration', $code);
    } catch (Exception $e) {
        $exception = $e;
    }
    $output = ob_get_clean();
    file_put_contents($state_file, json_encode(['output' => $output, 'email' => $email]));
    $data = json_decode(file_get_contents($state_file) ?: '{}', true);
    @unlink($state_file);
    return ['output' => $data['output'] ?? '', 'exception' => $exception, 'email' => $email];
}

/** Appeler une méthode privée/protégée via réflexion */
function call_private($object, $method, ...$args) {
    $ref = new ReflectionMethod($object, $method);
    $ref->setAccessible(true);
    return $ref->invoke($object, ...$args);
}

function get_family_by_email($database, $event_id, $email) {
    return $database->get_row(
        "SELECT * FROM {$database->get_table_name('families')} WHERE event_id = %d AND email = %s",
        [$event_id, $email]
    );
}

function get_family_children($database, $family_id) {
    return $database->get_results(
        "SELECT * FROM {$database->get_table_name('family_children')} WHERE family_id = %d",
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
    'inscription_deadline' => null,
    'date_end' => date('Y-m-d H:i:s', strtotime('+7 days'))
]);

switch ($scenario) {

case 'happy': {
    $c = create_code($database, $event_id, 'Groupe Scolaire Test');
    $r = simulate_family($c['code'], ['adult1_guests' => '2', 'adult2_guests' => '1', 'children' => [
        ['first_name' => 'Léa', 'last_name' => 'Dupont', 'class_name' => 'CE2 A'],
        ['first_name' => 'Tom', 'last_name' => 'Dupont', 'class_name' => 'CP B']
    ]]);
    $ok = !$r['exception'] && strpos($r['output'], 'Votre demande est enregistrée') !== false;
    $family = get_family_by_email($database, $event_id, $r['email']);
    if (!$family) { result($scenario, false, 'dossier famille non créé'); break; }
    $children = get_family_children($database, $family->id);
    $code_row = $database->get_row("SELECT used_count FROM {$database->get_table_name('registration_codes')} WHERE id = %d", [$c['id']]);
    $participant_count = (int) $database->get_var(
        "SELECT COUNT(*) FROM {$database->get_table_name('participants')} WHERE event_id = %d AND email = %s",
        [$event_id, $r['email']]
    );
    $ok = $ok
        && $family->status === 'pending'
        && count($children) === 2
        && (int) $code_row->used_count === 1
        && $participant_count === 0
        && (int) $family->adult1_guests === 0 && (int) $family->adult2_guests === 0 // colonnes legacy plus écrites
        && !empty($family->adult2_first_name)
        && $family->school === 'Groupe Scolaire Test'
        && empty($family->participant_id);
    result($scenario, $ok, sprintf(
        'famille 2 adultes 2 enfants: status=%s, enfants=%d, used_count=%d, participants=%d, school=%s',
        $family->status, count($children), $code_row->used_count, $participant_count, $family->school
    ));
    break;
}

case 'approve': {
    $c = create_code($database, $event_id, 'Approbation Test');
    $r = simulate_family($c['code'], ['adult1_first_name' => 'Sophie', 'adult1_last_name' => 'Martin',
        'adult2_first_name' => 'Luc', 'adult2_last_name' => 'Martin',
        'adult1_guests' => '2', 'adult2_guests' => '1', 'children' => [
            ['first_name' => 'Alice', 'last_name' => 'Martin', 'class_name' => 'CP'],
            ['first_name' => 'Hugo', 'last_name' => 'Martin', 'class_name' => 'CM1']
        ]]);
    $family = get_family_by_email($database, $event_id, $r['email']);
    if (!$family || $family->status !== 'pending') { result($scenario, false, 'dossier pending manquant'); break; }

    $admin = QR_Kermesse_Admin::get_instance();
    $before = (int) $database->get_var("SELECT COUNT(*) FROM {$database->get_table_name('participants')} WHERE qr_code IS NOT NULL");
    $res = $admin->approve_family($family->id);
    if (is_wp_error($res)) { result($scenario, false, 'approve_family: ' . $res->get_error_message()); break; }

    $family2 = $database->get_row("SELECT * FROM {$database->get_table_name('families')} WHERE id = %d", [$family->id]);
    $p = $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$res['participant_id']]);
    $ok = true;
    $ok = $ok && $p && $p->name === 'FAMILLE Martin';
    $ok = $ok && $p && $p->first_name === 'Sophie';
    $ok = $ok && $p && $p->email === $r['email'];
    $ok = $ok && $p && (int) $p->guest_quota === 4; // 2 adultes + 2 enfants (invités nommés : aucun ici)
    $ok = $ok && $p && $p->status === 'registered';
    $ok = $ok && $p && $p->source === 'self_family';
    $ok = $ok && $p && $p->school === 'Approbation Test';
    $ok = $ok && $p && !empty($p->qr_code) && !empty($p->modification_token) && !empty($p->token_expires_at);
    $qr_unique = $p ? ((int) $database->get_var(
        "SELECT COUNT(*) FROM {$database->get_table_name('participants')} WHERE qr_code = %s", [$p->qr_code]
    ) === 1) : false;
    $ok = $ok && $qr_unique;
    $ok = $ok && $family2->status === 'approved' && (int) $family2->participant_id === (int) $res['participant_id']
        && !empty($family2->decided_at);
    $ok = $ok && (int) $p->email_sent === 1;
    // 2e appel : refusé (déjà traité)
    $res2 = $admin->approve_family($family->id);
    $ok = $ok && is_wp_error($res2);
    result($scenario, $ok, sprintf(
        'participant #%d (name=%s, quota=%s, source=%s, qr unique=%s, email_sent=%s, double-approbation refusée=%s)',
        $res['participant_id'], $p->name, $p->guest_quota, $p->source, $qr_unique ? 'oui' : 'non',
        $p->email_sent, is_wp_error($res2) ? 'oui' : 'non'
    ));
    break;
}

case 'separate_families': {
    $c = create_code($database, $event_id, 'Familles séparées');
    $child = ['first_name' => 'Emma', 'last_name' => 'Rousseau', 'class_name' => 'CE1'];
    $r1 = simulate_family($c['code'], ['adult1_first_name' => 'Jean', 'adult1_last_name' => 'Rousseau',
        'adult2_first_name' => '', 'adult2_last_name' => '', 'adult2_guests' => '0', 'children' => [$child]]);
    $r2 = simulate_family($c['code'], ['adult1_first_name' => 'Claire', 'adult1_last_name' => 'Bernard',
        'adult2_first_name' => '', 'adult2_last_name' => '', 'adult2_guests' => '0', 'children' => [$child]]);
    $f1 = get_family_by_email($database, $event_id, $r1['email']);
    $f2 = get_family_by_email($database, $event_id, $r2['email']);
    $ok = $f1 && $f2 && $f1->id !== $f2->id
        && $f1->status === 'pending' && $f2->status === 'pending';
    if ($ok) {
        $c1 = get_family_children($database, $f1->id);
        $c2 = get_family_children($database, $f2->id);
        $ok = count($c1) === 1 && count($c2) === 1
            && $c1[0]->first_name === 'Emma' && $c2[0]->first_name === 'Emma';
    }
    result($scenario, $ok, 'même enfant dans 2 dossiers familles (papa / maman) autorisé sans conflit');
    break;
}

case 'exhausted_code': {
    $c = create_code($database, $event_id, 'Épuisé famille', 1, 1, 1);
    $r = simulate_family($c['code']);
    $refused = $r['exception'] && strpos($r['exception']->getMessage(), 'plus utilisable') !== false;
    result($scenario, $refused, 'code épuisé refusé: ' . ($r['exception'] ? $r['exception']->getMessage() : '(pas d\'exception)'));
    break;
}

case 'duplicate_email': {
    $c = create_code($database, $event_id, 'Doublon famille');
    $r1 = simulate_family($c['code'], ['email' => 'dupfam' . uniqid() . '@test-kermesse.fr']);
    $f1 = get_family_by_email($database, $event_id, $r1['email']);
    $used_after_first = (int) $database->get_var("SELECT used_count FROM {$database->get_table_name('registration_codes')} WHERE id = %d", [$c['id']]);
    $r2 = simulate_family($c['code'], ['email' => $r1['email']]);
    $refused = $r2['exception'] && strpos($r2['exception']->getMessage(), 'Un dossier existe déjà avec cet email') !== false;
    $families = (int) $database->get_var(
        "SELECT COUNT(*) FROM {$database->get_table_name('families')} WHERE event_id = %d AND email = %s",
        [$event_id, $r1['email']]
    );
    $used_after_second = (int) $database->get_var("SELECT used_count FROM {$database->get_table_name('registration_codes')} WHERE id = %d", [$c['id']]);
    result($scenario, $refused && $families === 1 && $used_after_second === $used_after_first,
        "email dupliqué refusé sans doublon (familles=$families, used_count=$used_after_second): " .
        ($r2['exception'] ? $r2['exception']->getMessage() : '(pas d\'exception)'));
    break;
}

case 'too_many_children': {
    $c = create_code($database, $event_id, 'Trop enfants');
    $children = [];
    for ($i = 0; $i < 11; $i++) {
        $children[] = ['first_name' => 'Enfant' . $i, 'last_name' => 'Test', 'class_name' => ''];
    }
    $r = simulate_family($c['code'], ['children' => $children]);
    $refused = $r['exception'] && strpos($r['exception']->getMessage(), 'Maximum 10 enfants') !== false;
    result($scenario, $refused, 'plus de 10 enfants refusé: ' . ($r['exception'] ? $r['exception']->getMessage() : '(pas d\'exception)'));
    break;
}

case 'guests_bounds': {
    // Nouveau modèle : les nombres d'invités par adulte ne sont plus lus — colonnes legacy à 0
    $c = create_code($database, $event_id, 'Bornes invités');
    $r = simulate_family($c['code'], ['adult1_guests' => '15', 'adult2_guests' => '-3']);
    $family = get_family_by_email($database, $event_id, $r['email']);
    $ok = $family && (int) $family->adult1_guests === 0 && (int) $family->adult2_guests === 0;
    result($scenario, $ok, sprintf('nombres d\'invités legacy ignorés (15→%s, -3→%s)',
        $family ? $family->adult1_guests : '?', $family ? $family->adult2_guests : '?'));
    break;
}

case 'modify_family': {
    // Créer + approuver une famille, puis modifier via le token.
    // process_family_modification se termine par exit après redirection :
    // les vérifications sont faites dans une fonction de shutdown.
    $c = create_code($database, $event_id, 'Modification famille');
    $r = simulate_family($c['code'], ['adult1_first_name' => 'Anna', 'adult1_last_name' => 'Petit',
        'adult2_first_name' => 'Marc', 'adult2_last_name' => 'Petit',
        'adult1_guests' => '1', 'adult2_guests' => '2', 'children' => [
            ['first_name' => 'Zoé', 'last_name' => 'Petit', 'class_name' => 'GS'],
            ['first_name' => 'Max', 'last_name' => 'Petit', 'class_name' => 'MS']
        ]]);
    $family = get_family_by_email($database, $event_id, $r['email']);
    $admin = QR_Kermesse_Admin::get_instance();
    $res = $admin->approve_family($family->id);
    if (is_wp_error($res)) { result($scenario, false, 'approbation: ' . $res->get_error_message()); break; }
    $p = $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$res['participant_id']]);
    $ok0 = (int) $p->guest_quota === 4; // 2 adultes + 2 enfants

    // Modification : enfants recalculés + enfant Max supprimé + enfant Nina ajouté
    // → désormais enregistré comme PROPOSITION (données approuvées inchangées jusqu'à application admin)
    $GLOBALS['qrk_modify_ctx'] = [
        'family_id' => $family->id,
        'participant_id' => $res['participant_id'],
        'qr_before' => $p->qr_code,
        'quota_before' => (int) $p->guest_quota
    ];
    register_shutdown_function(function () {
        global $database, $failures;
        $ctx = $GLOBALS['qrk_modify_ctx'];
        $family2 = $database->get_row("SELECT * FROM {$database->get_table_name('families')} WHERE id = %d", [$ctx['family_id']]);
        $children = $database->get_results(
            "SELECT * FROM {$database->get_table_name('family_children')} WHERE family_id = %d ORDER BY id ASC", [$ctx['family_id']]);
        $p2 = $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$ctx['participant_id']]);
        $names = array_map(function ($ch) { return $ch->first_name; }, $children);
        $proposal = json_decode((string) $family2->pending_changes, true);
        // 1) Proposition stockée (enfants Zoé+Nina), données approuvées inchangées (Zoé+Max), quota inchangé
        $ok = $family2 && !empty($family2->pending_changes)
            && is_array($proposal) && count($proposal['children']) === 2
            && $proposal['children'][0]['first_name'] === 'Zoé' && $proposal['children'][1]['first_name'] === 'Nina'
            && count($children) === 2
            && in_array('Zoé', $names) && in_array('Max', $names) && !in_array('Nina', $names)
            && (int) $p2->guest_quota === $ctx['quota_before']
            && $p2->qr_code === $ctx['qr_before'];
        echo ($ok ? 'PASS' : 'FAIL') . " [modify_family] proposition stockée, quota inchangé {$ctx['quota_before']}→{$p2->guest_quota}, enfants approuvés=" .
            count($children) . " (" . implode(',', $names) . "), QR inchangé=" .
            ($p2->qr_code === $ctx['qr_before'] ? 'oui' : 'non') . "\n";
        if (!$ok) { $failures++; }

        // 2) Application par l'admin → enfants remplacés (Zoé, Nina), quota 4
        $admin = QR_Kermesse_Admin::get_instance();
        $res = $admin->apply_family_changes($ctx['family_id']);
        $family3 = $database->get_row("SELECT * FROM {$database->get_table_name('families')} WHERE id = %d", [$ctx['family_id']]);
        $children2 = $database->get_results(
            "SELECT * FROM {$database->get_table_name('family_children')} WHERE family_id = %d ORDER BY id ASC", [$ctx['family_id']]);
        $p3 = $database->get_row("SELECT * FROM {$database->get_table_name('participants')} WHERE id = %d", [$ctx['participant_id']]);
        $names2 = array_map(function ($ch) { return $ch->first_name; }, $children2);
        $ok2 = !is_wp_error($res) && (int) $res['total'] === 4
            && count($children2) === 2 && in_array('Zoé', $names2) && in_array('Nina', $names2) && !in_array('Max', $names2)
            && (int) $p3->guest_quota === 4 && $p3->qr_code === $ctx['qr_before']
            && empty($family3->pending_changes);
        echo ($ok2 ? 'PASS' : 'FAIL') . " [modify_family] application admin: quota {$ctx['quota_before']}→{$p3->guest_quota} (attendu 4), enfants=" .
            count($children2) . " (" . implode(',', $names2) . "), QR inchangé=" .
            ($p3->qr_code === $ctx['qr_before'] ? 'oui' : 'non') . "\n";
        if (!$ok2) { $failures++; }
    });

    $nonce = wp_create_nonce('qr_modify_family');
    clear_rate_limit();
    $_POST = [
        'family_modify_submit' => '1',
        'nonce' => $nonce,
        'child_first_name' => ['Zoé', 'Nina'],
        'child_last_name' => ['Petit', 'Petit'],
        'child_class_name' => ['GS', 'PS']
    ];
    $participant_full = $database->get_row(
        "SELECT p.*, e.name as event_name, e.allow_guests, e.require_approval, e.family_guests_enabled
         FROM {$database->get_table_name('participants')} p
         JOIN {$database->get_table_name('events')} e ON p.event_id = e.id WHERE p.id = %d", [$res['participant_id']]);
    ob_start();
    if (!$ok0) { echo "FAIL [modify_family] quota initial attendu 4, obtenu {$p->guest_quota}\n"; }
    call_private(QR_Kermesse_Public::get_instance(), 'process_family_modification', $participant_full, $p->modification_token);
    // exit à l'intérieur → le shutdown ci-dessus exécute les vérifications
    break;
}

case 'all': {
    // Ne rien faire ici : lancer chaque scénario via un process séparé
    $scenarios = ['happy', 'approve', 'separate_families', 'exhausted_code', 'duplicate_email', 'too_many_children', 'guests_bounds', 'modify_family'];
    $fail = 0;
    foreach ($scenarios as $s) {
        $cmd = 'php ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($s) . ' 2>&1';
        $out = shell_exec($cmd);
        echo trim($out) . "\n";
        if (strpos($out, 'FAIL') !== false) { $fail++; }
    }
    echo $fail === 0 ? "ALL PASS\n" : "$fail SCENARIO(S) FAILED\n";
    exit($fail === 0 ? 0 : 1);
}

default:
    fwrite(STDERR, "Scénario inconnu: $scenario\n");
    exit(1);
}

exit($failures > 0 ? 1 : 0);

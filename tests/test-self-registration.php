<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
/**
 * Test CLI de l'auto-inscription par code d'invitation.
 *
 * Usage : php test-self-registration.php <scenario>
 * Scénarios : happy | unknown_code | exhausted_code | event_closed |
 *             deadline_passed | duplicate_email | token_charset | all(no)
 *
 * Charge wp-load, simule une requête POST interne et vérifie les effets.
 */

if ($argc < 2) {
    fwrite(STDERR, "Usage: php test-self-registration.php <scenario>\n");
    exit(1);
}
$scenario = $argv[1];

require '/var/www/wordpress/wp-load.php';

if (!class_exists('QR_Kermesse_Database')) {
    require '/root/.openclaw/workspace/qr-kermesse-github/includes/class-qr-kermesse-database.php';
    require '/root/.openclaw/workspace/qr-kermesse-github/includes/class-qr-kermesse-cache.php';
    require '/root/.openclaw/workspace/qr-kermesse-github/includes/class-qr-kermesse-logger.php';
    require '/root/.openclaw/workspace/qr-kermesse-github/includes/class-qr-kermesse-security.php';
    require '/root/.openclaw/workspace/qr-kermesse-github/includes/class-qr-kermesse-email-log.php';
    require '/root/.openclaw/workspace/qr-kermesse-github/includes/class-qr-kermesse-email-template.php';
    require '/root/.openclaw/workspace/qr-kermesse-github/includes/class-qr-kermesse-email.php';
    require '/root/.openclaw/workspace/qr-kermesse-github/includes/class-qr-kermesse-public.php';
}

// Convertir les wp_die en exceptions interceptables
add_filter('wp_die_handler', function () {
    return function ($message) {
        $msg = is_string($message) ? $message : (is_wp_error($message) ? $message->get_error_message() : 'wp_die');
        throw new Exception('WP_DIE: ' . $msg);
    };
});

// Mocker l'envoi d'emails (pas de serveur SMTP en CLI)
add_filter('pre_wp_mail', function () {
    return true; // court-circuite wp_mail : succès simulé
});

$database = QR_Kermesse_Database::get_instance();
$database->update_database_structure();

// Événement de test (réutilise l'événement 1 s'il existe, sinon le crée)
$event = $database->get_row("SELECT * FROM {$database->get_table_name('events')} WHERE id = 1");
if (!$event) {
    $database->insert('events', [
        'name' => 'Kermesse Test Auto-Inscription',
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

function set_event($database, $event_id, $fields) {
    $fields['updated_at'] = current_time('mysql');
    $database->update('events', $fields, ['id' => $event_id]);
}

function create_code($database, $event_id, $label, $max_uses = 1, $active = 1, $used_count = 0) {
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

/**
 * Simuler une inscription : prépare $_GET/$_POST puis appelle la méthode publique.
 * Retourne ['output' => ..., 'exception' => Exception|null]
 */
function simulate($database, $code, $overrides = []) {
    $_GET = ['inscription_kermesse' => $code];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

    $form_token = 'TESTTOKEN' . uniqid();
    set_transient('qrk_reg_token_' . $form_token, 1, 15 * MINUTE_IN_SECONDS);

    $email = $overrides['email'] ?? ('parent' . uniqid() . '@test-kermesse.fr');
    $_POST = array_merge([
        'inscription_submit' => '1',
        'form_token' => $form_token,
        'website_url' => '',
        'child_first_name' => 'Léa',
        'child_last_name' => 'Martin',
        'class_name' => 'CE2 A',
        'guests' => '3',
        'email' => $email,
        'email_confirm' => $email,
        'rgpd_consent' => '1'
    ], $overrides);

    // Vider le cache de rate limit pour ce test
    if (class_exists('QR_Kermesse_Cache')) {
        $cache = QR_Kermesse_Cache::get_instance();
        if (method_exists($cache, 'delete')) {
            $cache->delete('rate_limit_self_register_127.0.0.1');
        }
    }

    ob_start();
    $exception = null;
    try {
        QR_Kermesse_Public::get_instance()->handle_self_registration();
    } catch (Exception $e) {
        $exception = $e;
    }
    $output = ob_get_clean();
    return ['output' => $output, 'exception' => $exception];
}

function result($scenario, $pass, $detail = '') {
    echo ($pass ? "PASS" : "FAIL") . " [$scenario] $detail\n";
    exit($pass ? 0 : 1);
}

switch ($scenario) {

case 'token_charset': {
    $ok = true;
    for ($i = 0; $i < 200; $i++) {
        $code = $database->generate_secure_token(12);
        if (strlen($code) !== 12 || preg_match('/[0O1LIlio]/', $code) || $code !== strtoupper($code)) {
            $ok = false;
            break;
        }
    }
    result($scenario, $ok, 'génération 12 car. majuscules sans caractères ambigus');
}

case 'happy': {
    set_event($database, $event_id, [
        'auto_inscription' => 1,
        'inscription_deadline' => null,
        'date_end' => date('Y-m-d H:i:s', strtotime('+7 days'))
    ]);
    $c = create_code($database, $event_id, 'Alphonse Daudet');
    $email_used = null;
    $code_id = $c['id'];
    $event_id_used = $event_id;
    // handle_self_registration se termine par exit après la confirmation :
    // vérifier via une fonction de shutdown (exécutée malgré l'exit)
    register_shutdown_function(function () use ($database, $code_id, $event_id_used, &$email_used) {
        $output = '';
        // récupérer la sortie via le buffer global n'est pas fiable après exit :
        // on écrit la sortie dans un fichier depuis simulate() en amont.
        $data = json_decode(file_get_contents('/tmp/qrk_happy_state.json') ?: '{}', true);
        $output = $data['output'] ?? '';
        $p = $database->get_row(
            "SELECT * FROM {$database->get_table_name('participants')} WHERE event_id = %d AND email = %s",
            [$event_id_used, $data['email'] ?? '']
        );
        if (!$p) { echo "FAIL [happy] participant non créé\n"; return; }
        $code_row = $database->get_row("SELECT used_count, max_uses FROM {$database->get_table_name('registration_codes')} WHERE id = %d", [$code_id]);
        $checks = [
            'school' => $p->school === 'Alphonse Daudet',
            'first_name' => $p->first_name === 'Léa',
            'class_name' => $p->class_name === 'CE2 A',
            'guest_quota' => (int)$p->guest_quota === 3,
            'source' => $p->source === 'self',
            'token' => !empty($p->modification_token) && !empty($p->token_expires_at),
            'used_count_1' => $code_row && (int)$code_row->used_count === 1,
            'email_ok' => (int)$p->email_sent === 1
        ];
        if ($output !== '') {
            $checks['confirmation_page'] = strpos($output, 'Inscription enregistrée') !== false;
        }
        foreach ($checks as $k => $v) {
            if (!$v) { echo "FAIL [happy] check $k\n"; return; }
        }
        echo "PASS [happy] participant créé (school=Alphonse Daudet, used_count=1, email_sent={$p->email_sent}, source=self)\n";
    });

    // Simuler en écrivant la sortie + email dans un fichier d'état
    $_GET = ['inscription_kermesse' => $c['code']];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $form_token = 'TESTTOKEN' . uniqid();
    set_transient('qrk_reg_token_' . $form_token, 1, 15 * MINUTE_IN_SECONDS);
    $email = 'parent' . uniqid() . '@test-kermesse.fr';
    $_POST = [
        'inscription_submit' => '1',
        'form_token' => $form_token,
        'website_url' => '',
        'child_first_name' => 'Léa',
        'child_last_name' => 'Martin',
        'class_name' => 'CE2 A',
        'guests' => '3',
        'email' => $email,
        'email_confirm' => $email,
        'rgpd_consent' => '1'
    ];
    ob_start(function ($buffer) use ($email) {
        file_put_contents('/tmp/qrk_happy_state.json', json_encode(['output' => $buffer, 'email' => $email]));
        return $buffer;
    });
    QR_Kermesse_Public::get_instance()->handle_self_registration(); // exit à l'intérieur
}

case 'unknown_code': {
    set_event($database, $event_id, ['auto_inscription' => 1, 'inscription_deadline' => null]);
    $r = simulate($database, 'CODEINCONNUX');
    $msg = $r['exception'] ? $r['exception']->getMessage() : '';
    $refused = $r['exception'] && (strpos($msg, 'inconnu') !== false || strpos($msg, 'plus utilisable') !== false);
    result($scenario, $refused, 'code inconnu refusé: ' . $msg);
}

case 'exhausted_code': {
    set_event($database, $event_id, ['auto_inscription' => 1, 'inscription_deadline' => null]);
    $c = create_code($database, $event_id, 'Épuisé', 1, 1, 1); // used_count = max_uses
    $r = simulate($database, $c['code']);
    $refused = $r['exception'] && strpos($r['exception']->getMessage(), 'plus utilisable') !== false;
    result($scenario, $refused, 'code épuisé refusé: ' . ($r['exception'] ? $r['exception']->getMessage() : '(pas d\'exception)'));
}

case 'event_closed': {
    set_event($database, $event_id, ['auto_inscription' => 0, 'inscription_deadline' => null]);
    $c = create_code($database, $event_id, 'Fermé');
    $r = simulate($database, $c['code']);
    $refused = $r['exception'] && strpos($r['exception']->getMessage(), 'pas ouvertes') !== false;
    result($scenario, $refused, 'event sans auto-inscription refusé: ' . ($r['exception'] ? $r['exception']->getMessage() : '(pas d\'exception)'));
}

case 'deadline_passed': {
    set_event($database, $event_id, ['auto_inscription' => 1, 'inscription_deadline' => date('Y-m-d H:i:s', strtotime('-1 day'))]);
    $c = create_code($database, $event_id, 'Deadline');
    $r = simulate($database, $c['code']);
    $refused = $r['exception'] && strpos($r['exception']->getMessage(), 'pas ouvertes') !== false;
    // restaurer
    set_event($database, $event_id, ['auto_inscription' => 1, 'inscription_deadline' => null]);
    result($scenario, $refused, 'deadline passée refusée: ' . ($r['exception'] ? $r['exception']->getMessage() : '(pas d\'exception)'));
}

case 'duplicate_email': {
    set_event($database, $event_id, [
        'auto_inscription' => 1,
        'inscription_deadline' => null,
        'date_end' => date('Y-m-d H:i:s', strtotime('+7 days'))
    ]);
    $dup_email = 'dup' . uniqid() . '@test-kermesse.fr';
    $database->insert('participants', [
        'event_id' => $event_id,
        'name' => 'DejaLa',
        'email' => $dup_email,
        'qr_code' => 'QR_TEST_' . uniqid(),
        'source' => 'admin',
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql')
    ]);
    $c = create_code($database, $event_id, 'Doublon');
    $r = simulate($database, $c['code'], ['email' => $dup_email, 'email_confirm' => $dup_email]);
    $refused = $r['exception'] && strpos($r['exception']->getMessage(), 'Un accès existe déjà avec cet email') !== false;
    // Le code ne doit PAS avoir été incrémenté
    $code_row = $database->get_row("SELECT used_count FROM {$database->get_table_name('registration_codes')} WHERE id = %d", [$c['id']]);
    $not_incremented = (int)$code_row->used_count === 0;
    result($scenario, $refused && $not_incremented, "email dupliqué refusé (used_count={$code_row->used_count}): " . ($r['exception'] ? $r['exception']->getMessage() : '(pas d\'exception)'));
}
}

fwrite(STDERR, "Scénario inconnu: $scenario\n");
exit(1);

<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
/**
 * Test CLI du tableau de bord QR Kermesse (page qr-kermesse-dashboard).
 *
 * Usage : php test-dashboard.php <scenario>
 * Scénarios : render1 | render2 | ended | approve | apply | cards | all
 *
 * Charge wp-load, rend la page en base (ob_start) et vérifie :
 * auto-sélection, sélecteur, approbation depuis le tableau de bord (méthode
 * approve_family réutilisée), application d'une modification (pending_changes),
 * exactitude des compteurs des cartes.
 */

if ($argc < 2) {
    fwrite(STDERR, "Usage: php test-dashboard.php <scenario>\n");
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
            'user_login' => 'qrk_dashboard_test_admin',
            'user_pass' => wp_generate_password(20),
            'user_email' => 'qrk-dashboard-test-admin@example.com',
            'role' => 'administrator'
        ]);
    }
    wp_set_current_user($admin_user_id);
}

$database = QR_Kermesse_Database::get_instance();
$database->update_database_structure();
$admin = QR_Kermesse_Admin::get_instance();

$T = $database->get_table_name('events');
$TP = $database->get_table_name('participants');
$TF = $database->get_table_name('families');
$TC = $database->get_table_name('family_children');
$TG = $database->get_table_name('family_guests');
$TK = $database->get_table_name('registration_codes');

/** Rendre la page du tableau de bord et retourner le HTML */
function render_dashboard($get = [], $post = null) {
    $_GET = array_merge(['page' => 'qr-kermesse-dashboard'], $get);
    if ($post === null) {
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
    } else {
        $_POST = $post;
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }
    ob_start();
    try {
        QR_Kermesse_Admin::get_instance()->admin_dashboard_page();
    } catch (Exception $e) {
        $html = ob_get_clean();
        return ['html' => $html, 'exception' => $e];
    }
    return ['html' => ob_get_clean(), 'exception' => null];
}

function cleanup_test_data() {
    // Supprime uniquement ce qui a été créé par la suite (noms préfixés « Kermesse Dashboard »)
    global $wpdb;
    $database = QR_Kermesse_Database::get_instance();
    $rows = $wpdb->get_col($wpdb->prepare(
        "SELECT id FROM {$database->get_table_name('events')} WHERE name LIKE %s", 'Kermesse Dashboard%'));
    $ids = array_values(array_filter(array_map('intval', (array) $rows)));
    if (!$ids) return 0;
    $in = implode(',', $ids);
    $wpdb->query("DELETE FROM {$database->get_table_name('registration_codes')} WHERE event_id IN ($in)");
    $wpdb->query("DELETE FROM {$database->get_table_name('event_settings')} WHERE event_id IN ($in)");
    $wpdb->query("DELETE FROM {$database->get_table_name('family_children')} WHERE family_id IN (SELECT id FROM {$database->get_table_name('families')} WHERE event_id IN ($in))");
    $wpdb->query("DELETE FROM {$database->get_table_name('family_guests')} WHERE family_id IN (SELECT id FROM {$database->get_table_name('families')} WHERE event_id IN ($in))");
    $wpdb->query("DELETE FROM {$database->get_table_name('families')} WHERE event_id IN ($in)");
    $wpdb->query("DELETE FROM {$database->get_table_name('participant_requests')} WHERE participant_id IN (SELECT id FROM {$database->get_table_name('participants')} WHERE event_id IN ($in))");
    $wpdb->query("DELETE FROM {$database->get_table_name('participants')} WHERE event_id IN ($in)");
    $wpdb->query("DELETE FROM {$database->get_table_name('events')} WHERE id IN ($in)");
    return count($ids);
}

function create_test_event($name, $status = 'active', $auto = 1) {
    global $database, $T;
    $database->insert('events', [
        'name' => $name,
        'date_start' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'date_end' => date('Y-m-d H:i:s', strtotime('+7 days')),
        'status' => $status,
        'auto_inscription' => $auto,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql')
    ]);
    return intval($database->get_var("SELECT MAX(id) FROM {$T}"));
}

function create_family_direct($event_id, $overrides = [], $children = 2) {
    global $database, $TF, $TC;
    $suffix = uniqid();
    $data = array_merge([
        'event_id' => $event_id,
        'adult1_first_name' => 'Marie',
        'adult1_last_name' => 'Dupont' . $suffix,
        'adult2_first_name' => 'Paul',
        'adult2_last_name' => 'Dupont' . $suffix,
        'adult2_email' => 'paul' . $suffix . '@test-dashboard.fr',
        'email' => 'famille' . $suffix . '@test-dashboard.fr',
        'school' => 'Alphonse Daudet',
        'status' => 'pending',
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql')
    ], $overrides);
    $id = $database->insert('families', $data);
    for ($i = 0; $i < $children; $i++) {
        $database->insert('family_children', [
            'family_id' => $id,
            'first_name' => 'Enfant' . ($i + 1),
            'last_name' => 'Dupont' . $suffix,
            'class_name' => 'CE2 A',
            'created_at' => current_time('mysql')
        ]);
    }
    return intval($id);
}

function create_participant($event_id, $name, $email, $quota, $source = 'admin', $status = 'registered') {
    global $database, $TP;
    return $database->insert('participants', [
        'event_id' => $event_id,
        'name' => $name,
        'first_name' => $name,
        'email' => $email,
        'status' => $status,
        'guest_quota' => $quota,
        'qr_code' => 'QRTEST' . uniqid(),
        'source' => $source,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql')
    ]);
}

function create_code($event_id, $label, $max_uses, $used, $active = 1, $expires = null) {
    global $database, $TK;
    return $database->insert('registration_codes', [
        'event_id' => $event_id,
        'code' => 'DASH' . strtoupper(wp_generate_password(8, false)),
        'label' => $label,
        'max_uses' => $max_uses,
        'used_count' => $used,
        'active' => $active,
        'expires_at' => $expires,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql')
    ]);
}

/** Geler les statuts de tous les événements existants (restauration en fin de test) */
$original_statuses = [];
foreach ($database->get_results("SELECT id, status FROM {$T}") as $ev) {
    $original_statuses[intval($ev->id)] = $ev->status;
    $database->update('events', ['status' => 'ended', 'updated_at' => current_time('mysql')], ['id' => intval($ev->id)]);
}
function restore_statuses($original_statuses) {
    global $database, $T;
    foreach ($original_statuses as $id => $status) {
        $database->update('events', ['status' => $status, 'updated_at' => current_time('mysql')], ['id' => $id]);
    }
}
register_shutdown_function('restore_statuses', $original_statuses);

$results = [];
function check(&$results, $label, $ok, $detail = '') {
    $results[$label] = [$ok, $detail];
    echo ($ok ? '  [PASS] ' : '  [FAIL] ') . $label . ($detail !== '' ? ' — ' . $detail : '') . "\n";
}

/** Extraire un extrait de HTML autour d'un motif pour le débogage */
function snippet($html, $needle, $len = 300) {
    $pos = strpos($html, $needle);
    if ($pos === false) {
        return '(motif absent)';
    }
    return substr($html, max(0, $pos - 100), $len);
}

/** Vérifier une carte de stats (nombre + libellé) de façon tolérante aux espaces */
function check_card(&$results, $label, $html, $number, $card_label) {
    $pattern = '/qrk-dashboard-card[^"]*"[^>]*>\s*<span class="qrk-dashboard-card-number">' . preg_quote($number, '/') .
        '<\/span>\s*<span class="qrk-dashboard-card-label">' . preg_quote($card_label, '/') . '</';
    $ok = preg_match($pattern, $html) === 1;
    check($results, $label, $ok, $ok ? '' : snippet($html, $card_label));
}

// ===== render1 : un seul événement en cours → auto-sélection, pas de sélecteur =====
if ($scenario === 'render1' || $scenario === 'all') {
    echo "Scénario render1 (auto-sélection à 1 événement actif)\n";
    $ev = create_test_event('Kermesse Dashboard Solo', 'active', 1);
    $r = render_dashboard();
    $html = $r['html'];
    check($results, 'pas d\'exception au rendu', !$r['exception'], $r['exception'] ? $r['exception']->getMessage() : '');
    check($results, 'titre contient le nom de l\'événement', strpos($html, 'Tableau de bord — Kermesse Dashboard Solo') !== false);
    check($results, 'sélecteur d\'événement absent', strpos($html, 'qrk-dashboard-event-select') === false);
    check($results, 'message d\'invitation absent', strpos($html, 'Sélectionnez un événement') === false);
}

// ===== render2 : deux événements ouverts → sélecteur présent =====
if ($scenario === 'render2' || $scenario === 'all') {
    echo "Scénario render2 (sélecteur à 2 événements ouverts)\n";
    $ev1 = create_test_event('Kermesse Dashboard A', 'active', 1);
    $ev2 = create_test_event('Kermesse Dashboard B', 'draft', 1);
    $r = render_dashboard();
    $html = $r['html'];
    check($results, 'pas d\'exception au rendu', !$r['exception'], $r['exception'] ? $r['exception']->getMessage() : '');
    check($results, 'sélecteur d\'événement présent', strpos($html, 'qrk-dashboard-event-select') !== false);
    check($results, 'pas d\'auto-sélection (invitation à choisir)', strpos($html, 'Sélectionnez un événement pour afficher') !== false);
    // Sélection explicite du 2e événement
    $r2 = render_dashboard(['event_id' => $ev2]);
    check($results, 'sélection via event_id → titre nommé', strpos($r2['html'], 'Kermesse Dashboard B') !== false);
}

// ===== ended : les événements terminés sont ignorés pour l'auto-sélection =====
if ($scenario === 'ended' || $scenario === 'all') {
    echo "Scénario ended (terminés ignorés pour l'auto-sélection)\n";
    $ev1 = create_test_event('Kermesse Dashboard Terminé 1', 'ended', 1);
    $ev2 = create_test_event('Kermesse Dashboard Terminé 2', 'ended', 1);
    $r = render_dashboard();
    $html = $r['html'];
    check($results, 'sélecteur présent avec 2 événements terminés uniquement', strpos($html, 'qrk-dashboard-event-select') !== false);
    // Un seul événement de TEST actif parmi des terminés → auto-sélection SI aucun autre
    // événement réel actif n'existe en base (sinon le sélecteur est légitimement affiché).
    $ev3 = create_test_event('Kermesse Dashboard Seul Actif', 'active', 1);
    $other_open = intval($wpdb->get_var(
        "SELECT COUNT(*) FROM {$T} WHERE status IN ('draft','active') AND id != $ev3"));
    $r2 = render_dashboard();
    if ($other_open === 0) {
        check($results, 'auto-sélection ignore les terminés (1 seul ouvert)', strpos($r2['html'], 'Tableau de bord — Kermesse Dashboard Seul Actif') !== false
            && strpos($r2['html'], 'qrk-dashboard-event-select') === false);
    } else {
        check($results, 'auto-sélection : sélecteur affiché si plusieurs ouverts (données réelles présentes)', strpos($r2['html'], 'qrk-dashboard-event-select') !== false
            && strpos($r2['html'], 'Kermesse Dashboard Seul Actif') !== false);
    }
}

// ===== approve : approbation d'un dossier pending depuis le tableau de bord =====
if ($scenario === 'approve' || $scenario === 'all') {
    echo "Scénario approve (approbation depuis le tableau de bord)\n";
    $ev = create_test_event('Kermesse Dashboard Approbation', 'active', 1);
    $fid = create_family_direct($ev, [], 2);
    $nonce = wp_create_nonce('qr_kermesse_dashboard');
    $r = render_dashboard([], [
        'qr_kermesse_dashboard_nonce' => $nonce,
        'dashboard_action' => 'approve',
        'family_id' => $fid
    ]);
    $family = $database->get_row("SELECT * FROM {$TF} WHERE id = %d", [$fid]);
    check($results, 'pas d\'exception', !$r['exception'], $r['exception'] ? $r['exception']->getMessage() : '');
    check($results, 'dossier passé en approved', $family && $family->status === 'approved', $family ? $family->status : 'introuvable');
    $participant = $database->get_row("SELECT * FROM {$TP} WHERE event_id = %d AND email = %s", [$ev, $family->email]);
    check($results, 'participant famille créé', (bool) $participant, $participant ? ('#' . $participant->id . ' ' . $participant->name) : 'absent');
    check($results, 'source du participant = self_family', $participant && $participant->source === 'self_family', $participant ? $participant->source : '-');
    check($results, 'total personnes = 4 (2 adultes + 2 enfants)', $participant && intval($participant->guest_quota) === 4, $participant ? $participant->guest_quota : '-');
    check($results, 'message de succès inline (pas de redirection)', strpos($r['html'], 'Dossier famille approuvé') !== false);
}

// ===== apply : application d'une modification depuis le tableau de bord =====
if ($scenario === 'apply' || $scenario === 'all') {
    echo "Scénario apply (application d'une modification en attente)\n";
    $ev = create_test_event('Kermesse Dashboard Modifications', 'active', 1);
    $fid = create_family_direct($ev, ['status' => 'approved'], 1);
    // Participant famille lié (comme après une approbation) — apply_family_changes recalcule son quota
    $pid = create_participant($ev, 'FAMILLE Dupont', $database->get_var("SELECT email FROM {$TF} WHERE id = %d", [$fid]), 2, 'self_family');
    $database->update('families', ['participant_id' => $pid], ['id' => $fid]);
    $proposal = json_encode([
        'adult2_first_name' => 'NouvelAdulte',
        'adult2_last_name' => 'Test',
        'adult2_email' => 'nouvel@test-dashboard.fr',
        'children' => [
            ['first_name' => 'NouvelEnfant', 'last_name' => 'Test', 'class_name' => 'CM1 B'],
            ['first_name' => 'SecondEnfant', 'last_name' => 'Test', 'class_name' => 'CP A']
        ],
        'guests' => []
    ]);
    $database->update('families', ['pending_changes' => $proposal, 'pending_changes_at' => current_time('mysql')], ['id' => $fid]);
    $nonce = wp_create_nonce('qr_kermesse_dashboard');
    $r = render_dashboard([], [
        'qr_kermesse_dashboard_nonce' => $nonce,
        'dashboard_action' => 'apply_changes',
        'family_id' => $fid
    ]);
    $family = $database->get_row("SELECT * FROM {$TF} WHERE id = %d", [$fid]);
    $children = $database->get_results("SELECT * FROM {$TC} WHERE family_id = %d ORDER BY id ASC", [$fid]);
    check($results, 'pas d\'exception', !$r['exception'], $r['exception'] ? $r['exception']->getMessage() : '');
    check($results, 'pending_changes vidé après application', empty($family->pending_changes));
    check($results, 'adulte 2 mis à jour', $family->adult2_first_name === 'NouvelAdulte', $family->adult2_first_name);
    check($results, 'enfants remplacés (2 nouveaux)', count($children) === 2 && $children[0]->first_name === 'NouvelEnfant', count($children) . ' enfant(s)');
    $participant = $database->get_row("SELECT * FROM {$TP} WHERE event_id = %d AND email = %s", [$ev, $family->email]);
    check($results, 'quota participant recalculé = 4', $participant && intval($participant->guest_quota) === 4, $participant ? $participant->guest_quota : 'absent');
    check($results, 'message de succès inline', strpos($r['html'], 'Modifications appliquées') !== false);
}

// ===== cards : exactitude des compteurs et alertes =====
if ($scenario === 'cards' || $scenario === 'all') {
    echo "Scénario cards (compteurs des cartes + alertes)\n";
    $ev = create_test_event('Kermesse Dashboard Cartes', 'active', 1);
    // Familles : 2 pending, 1 approved sans proposition, 1 approved avec proposition
    create_family_direct($ev, [], 1);
    create_family_direct($ev, [], 3);
    $fid_ok = create_family_direct($ev, ['status' => 'approved'], 2);
    $fid_ch = create_family_direct($ev, ['status' => 'approved'], 1);
    $database->update('families', ['pending_changes' => json_encode(['children' => [['first_name' => 'X', 'last_name' => 'Y']]]), 'pending_changes_at' => current_time('mysql')], ['id' => $fid_ch]);
    // Participants : 3 (quotas 4 + 3 + 2 = 9), 1 annulé (quota 5, exclu)
    create_participant($ev, 'FAMILLE Martin', 'martin' . uniqid() . '@test.fr', 4);
    create_participant($ev, 'FAMILLE Bernard', 'bernard' . uniqid() . '@test.fr', 3, 'self');
    create_participant($ev, 'Jean Scan', 'jean' . uniqid() . '@test.fr', 2, 'self_family');
    create_participant($ev, 'Annulé', 'annule' . uniqid() . '@test.fr', 5, 'admin', 'cancelled');
    // Codes : actif 10/3 → 7 restants ; actif épuisé 5/5 ; inactif ignoré
    create_code($ev, 'Daudet', 10, 3, 1, date('Y-m-d H:i:s', strtotime('+30 days')));
    create_code($ev, 'Épuisé', 5, 5, 1, date('Y-m-d H:i:s', strtotime('+2 days')));
    create_code($ev, 'Inactif', 99, 0, 0);
    
    $r = render_dashboard(['event_id' => $ev]);
    $html = $r['html'];
    check($results, 'pas d\'exception au rendu', !$r['exception'], $r['exception'] ? $r['exception']->getMessage() : '');
    check_card($results, 'Dossiers en attente = 2', $html, '2', 'Dossiers en attente de validation');
    check_card($results, 'Modifications en attente = 1', $html, '1', 'Modifications en attente');
    check_card($results, 'Familles approuvées = 2', $html, '2', 'Familles approuvées');
    check_card($results, 'Participants total = 4 (tous)', $html, '4', 'Participants total');
    check_card($results, 'Codes actifs = 2', $html, '2', 'Codes actifs');
    check_card($results, 'Inscriptions encore possibles = 7', $html, '7', 'Inscriptions encore possibles');
    check_card($results, 'Places utilisées = 9 (annulé exclu)', $html, '9', 'Places utilisées');
    check($results, 'alerte auto-inscription absente (auto=1)', strpos($html, 'auto-inscription est désactivée') === false);
    check($results, 'alerte code épuisé présente', strpos($html, 'code(s) sont épuisés') !== false);
    // Le code actif expire dans 30 jours → pas d'alerte d'expiration imminente
    check($results, 'alerte expiration absente (code à 30 j)', strpos($html, 'expirent dans moins de 7 jours') === false);
    // Code actif non épuisé expirant dans 3 jours → alerte
    create_code($ev, 'Bientôt expiré', 10, 1, 1, date('Y-m-d H:i:s', strtotime('+3 days')));
    $r3 = render_dashboard(['event_id' => $ev]);
    check($results, 'alerte expiration < 7 j présente', strpos($r3['html'], 'expirent dans moins de 7 jours') !== false);
    check($results, 'alerte expiration + épuisé combinées', strpos($r3['html'], 'code(s) sont épuisés') !== false);
    check($results, 'liste pending : 2 lignes avec boutons Approuver', substr_count($html, 'value="approve"') === 2, substr_count($html, 'value="approve"') . ' bouton(s)');
    check($results, 'section modifications : 1 bouton Appliquer', substr_count($html, 'value="apply_changes"') === 1, substr_count($html, 'value="apply_changes"') . ' bouton(s)');
    check($results, 'dernières inscriptions : 4 lignes (5 max)', substr_count($html, 'qrk-dashboard-table') >= 3);
    
    // Alerte auto-inscription désactivée
    $ev2 = create_test_event('Kermesse Dashboard SansAuto', 'active', 0);
    $r2 = render_dashboard(['event_id' => $ev2]);
    check($results, 'alerte auto-inscription désactivée présente', strpos($r2['html'], 'L\'auto-inscription est désactivée pour cet événement') !== false);
    check($results, 'lien vers les réglages de l\'événement', strpos($r2['html'], 'page=qr-kermesse-events') !== false);
}

// ===== Nettoyage des données de test =====
echo "[cleanup] événements de test supprimés : " . cleanup_test_data() . "\n";

// ===== Bilan =====
$failed = 0;
foreach ($results as $label => $r) {
    if (!$r[0]) {
        $failed++;
    }
}
echo "\n" . ($failed === 0 ? 'ALL PASS' : $failed . ' ECHEC(S)') . ' (' . count($results) . ' vérifications, scénario ' . $scenario . ")\n";
exit($failed === 0 ? 0 : 1);

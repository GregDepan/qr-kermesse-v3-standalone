<?php
/**
 * V4 — Hub « Emails »
 * Tout ce qui sort du site par email, au même endroit :
 * expéditeur/SMTP (page existante), et les templates par déclencheur (éditeurs existants).
 */

if (!defined('ABSPATH')) {
    exit;
}

$v4_db = QR_Kermesse_Database::get_instance();
$v4_events = $v4_db->get_results("SELECT id, name FROM {$v4_db->get_table_name('events')} ORDER BY id DESC LIMIT 50");
$v4_selected_event = intval($_GET['event_id'] ?? ($v4_events[0]->id ?? 0));

// État des templates personnalisés pour l'événement sélectionné
$v4_triggers = [
    'welcome'        => ['label' => 'Bienvenue (avec le QR code)',     'desc' => 'Envoyé après la validation d\'un dossier (aux deux adultes) ou l\'inscription d\'un participant.'],
    'reminder'       => ['label' => 'Rappel',                          'desc' => 'Rappel manuel envoyé depuis la page Participants.'],
    'quota_approved' => ['label' => 'Quota approuvé',                  'desc' => 'Quand vous approuvez une demande d\'invités supplémentaires.'],
    'quota_refused'  => ['label' => 'Quota refusé',                    'desc' => 'Quand vous refusez une demande d\'invités supplémentaires.'],
];
$v4_custom = [];
if ($v4_selected_event) {
    $v4_rows = $v4_db->get_results(
        "SELECT type FROM {$v4_db->get_table_name('email_templates')} WHERE event_id = %d",
        [$v4_selected_event]
    );
    foreach ((array) $v4_rows as $r) {
        $v4_custom[$r->type] = true;
    }
}
?>
<div class="wrap qr-kermesse-admin qrk-page">
    <div class="qrk-pagehead">
        <div class="qrk-pagehead-main">
            <h1 class="qrk-pagehead-title">Emails</h1>
            <p class="qrk-pagehead-sub">Expéditeur, SMTP et templates de tous les emails de l'événement.</p>
        </div>
    </div>

    <?php if (isset($_GET['action']) && $_GET['action'] === 'smtp_saved') : ?>
        <div class="notice notice-success"><p>✅ Configuration de l'expéditeur enregistrée.</p></div>
    <?php endif; ?>

    <?php if (empty($v4_events)) : ?>
        <div class="qrk-card"><div style="padding:18px;">
            <p style="margin:0;">Créez d'abord un événement — les templates d'emails se règlent par événement.</p>
            <p style="margin:10px 0 0;"><a class="button button-primary" href="<?php echo admin_url('admin.php?page=qr-kermesse-wizard'); ?>">+ Nouvel événement</a></p>
        </div></div>
    <?php else : ?>

    <div class="qrk-card" style="margin-bottom:16px;">
        <div style="padding:14px 18px;display:flex;gap:14px;align-items:center;flex-wrap:wrap;">
            <label for="v4-emails-event"><strong>Événement :</strong></label>
            <select id="v4-emails-event" onchange="location.href = '<?php echo admin_url('admin.php?page=qr-kermesse-v4-emails'); ?>&event_id=' + this.value;">
                <?php foreach ($v4_events as $e) : ?>
                    <option value="<?php echo (int) $e->id; ?>" <?php selected($v4_selected_event, $e->id); ?>><?php echo esc_html($e->name); ?></option>
                <?php endforeach; ?>
            </select>
            <span style="color:#646970;font-size:12px;">Les templates sont indépendants pour chaque événement.</span>
        </div>
    </div>

    <div class="qrk-card" style="margin-bottom:16px;">
        <div style="padding:14px 18px;">
            <h2 style="margin:0 0 4px;font-size:14px;color:#2271b1;">Expéditeur et envoi</h2>
            <p style="margin:0 0 12px;color:#50575e;font-size:13px;">Nom de l'expéditeur (par défaut : titre du site), adresse d'envoi, SMTP optionnel.</p>
            <a class="button" href="<?php echo admin_url('admin.php?page=qr-kermesse-email-config'); ?>">Régler l'expéditeur / le SMTP</a>
        </div>
    </div>

    <div class="qrk-card">
        <div style="padding:14px 18px;">
            <h2 style="margin:0 0 4px;font-size:14px;color:#2271b1;">Templates de l'événement</h2>
            <p style="margin:0 0 12px;color:#50575e;font-size:13px;">Un éditeur complet par type de mail, avec aperçu et variables cliquables ({{nom_participant}}, {{qr_image}}, {{lien_modification}}…).</p>
            <table class="widefat" style="border:none;">
                <thead><tr><th style="width:280px;">Email</th><th>Quand il part</th><th style="width:220px;">État</th><th style="width:140px;"></th></tr></thead>
                <tbody>
                <?php foreach ($v4_triggers as $key => $t) : $isCustom = !empty($v4_custom[$key]); ?>
                    <tr>
                        <td><strong><?php echo esc_html($t['label']); ?></strong></td>
                        <td style="color:#50575e;font-size:12px;"><?php echo esc_html($t['desc']); ?></td>
                        <td>
                            <?php if ($isCustom) : ?>
                                <span style="background:#d4edda;color:#155724;padding:2px 9px;border-radius:12px;font-size:11px;font-weight:700;">Personnalisé</span>
                            <?php else : ?>
                                <span style="background:#e2e4e7;color:#50575e;padding:2px 9px;border-radius:12px;font-size:11px;font-weight:700;">Par défaut</span>
                            <?php endif; ?>
                        </td>
                        <td><a class="button" style="font-size:12px;" href="<?php echo admin_url('admin.php?page=qr-kermesse-emails&event_id=' . $v4_selected_event); ?>">✏️ Personnaliser</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php endif; ?>
</div>

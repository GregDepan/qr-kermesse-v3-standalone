<?php
/**
 * V4 — Assistant de création d'événement
 * Une page, trois questions : les infos, comment les gens s'inscrivent, les emails.
 */

if (!defined('ABSPATH')) {
    exit;
}

$wiz_errors = $errors ?? [];
$wiz_saved = intval($_GET['saved'] ?? 0);
$wiz_event_id = intval($_GET['event_id'] ?? 0);
$wiz_signup = sanitize_key($_GET['signup'] ?? 'code');
$wiz_code = sanitize_text_field($_GET['code'] ?? '');
$wiz_db = QR_Kermesse_Database::get_instance();
$wiz_event = $wiz_event_id ? $wiz_db->get_row("SELECT * FROM {$wiz_db->get_table_name('events')} WHERE id = %d", [$wiz_event_id]) : null;
$wiz_invite_base = home_url('/?inscription_kermesse=');
$wiz_events = $wiz_db->get_results("SELECT id, name FROM {$wiz_db->get_table_name('events')} WHERE name <> '' ORDER BY id DESC LIMIT 100");

if ($wiz_saved && $wiz_event) :
?>
<div class="wrap qr-kermesse-admin qrk-page">
    <div class="qrk-pagehead">
        <div class="qrk-pagehead-main">
            <h1 class="qrk-pagehead-title">✅ L'événement « <?php echo esc_html($wiz_event->name); ?> » est prêt</h1>
            <p class="qrk-pagehead-sub">Voici ce qu'il reste à faire, dans l'ordre.</p>
        </div>
    </div>

    <?php if ($wiz_signup === 'code' && $wiz_code) : ?>
    <div class="qrk-card" style="margin-bottom:16px;">
        <div style="padding:16px 18px;">
            <h2 style="margin:0 0 8px;font-size:15px;">1️⃣ Distribuez le lien d'invitation aux familles</h2>
            <p style="margin:0 0 12px;color:#50575e;font-size:13px;">Chaque famille qui ouvre ce lien s'inscrit et dépose son dossier — le dossier arrive ensuite dans <strong>Dossiers</strong>, et le QR code part par email après votre validation.</p>
            <div style="display:flex;gap:8px;align-items:center;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;padding:10px 12px;">
                <code style="flex:1;font-size:12px;word-break:break-all;" id="wiz-invite-link"><?php echo esc_html($wiz_invite_base . $wiz_code); ?></code>
                <button type="button" class="button button-primary" onclick="navigator.clipboard.writeText(document.getElementById('wiz-invite-link').textContent).then(() => this.textContent='Copié ✓');">📋 Copier</button>
            </div>
            <?php if ($wiz_signup === 'code') : ?>
            <p style="margin:10px 0 0;color:#646970;font-size:12px;">Codes supplémentaires : <a href="<?php echo admin_url('admin.php?page=qr-kermesse-codes&event_id=' . $wiz_event_id); ?>">Codes d'inscription</a> (par groupe scolaire, avec quotas d'usage et expiration).</p>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php
    $wiz_copy = json_decode(sanitize_text_field(wp_unslash($_GET['copy'] ?? '')), true);
    if (is_array($wiz_copy)) :
        if (!empty($wiz_copy['error'])) : ?>
        <div class="notice notice-error"><p>⚠️ Reprise des dossiers : <?php echo esc_html($wiz_copy['error']); ?></p></div>
        <?php else : ?>
        <div class="notice notice-success"><p>
            <?php printf('Dossiers repris : %d participant(s) et %d dossier(s) famille copiés depuis l\'événement précédent.', (int) $wiz_copy['copied'], (int) $wiz_copy['families']); ?>
            <?php if (!empty($wiz_copy['failed'])) : ?> ⚠️ <?php echo (int) $wiz_copy['failed']; ?> n'ont pas pu être copiés (email déjà présent ?).<?php endif; ?>
        </p></div>
    <?php endif; endif; ?>

    <div class="qrk-card" style="margin-bottom:16px;">
        <div style="padding:16px 18px;">
            <h2 style="margin:0 0 8px;font-size:15px;">2️⃣ Validez les dossiers qui arrivent</h2>
            <p style="margin:0;color:#50575e;font-size:13px;">Chaque matin (ou quand le badge est rouge) : onglet <strong>À valider</strong> → un clic par dossier, le QR code part par email aux deux adultes.</p>
            <p style="margin:10px 0 0;"><a class="button button-primary" href="<?php echo admin_url('admin.php?page=qr-kermesse-validations'); ?>">Ouvrir les Dossiers</a></p>
        </div>
    </div>
    <div class="qrk-card" style="margin-bottom:16px;">
        <div style="padding:16px 18px;">
            <h2 style="margin:0 0 8px;font-size:15px;">3️⃣ Personnalisez les emails (facultatif)</h2>
            <p style="margin:0;color:#50575e;font-size:13px;">Les templates par défaut conviennent — si vous voulez les adapter, tout est centralisé dans <strong>Emails</strong>.</p>
            <p style="margin:10px 0 0;"><a class="button" href="<?php echo admin_url('admin.php?page=qr-kermesse-emails-v4'); ?>">Personnaliser les emails</a></p>
        </div>
    </div>
    <p><a href="<?php echo admin_url('admin.php?page=qr-kermesse-v4-home'); ?>">← Retour à l'accueil</a></p>
    </div>
<?php
    return;
endif;
?>
<div class="wrap qr-kermesse-admin qrk-page">
    <div class="qrk-pagehead">
        <div class="qrk-pagehead-main">
            <h1 class="qrk-pagehead-title">Nouvel événement</h1>
            <p class="qrk-pagehead-sub">Trois questions et c'est prêt — le reste se règle ensuite.</p>
        </div>
    </div>

    <?php if (!empty($wiz_errors)) : ?>
        <div class="notice notice-error"><p><?php echo esc_html(implode(' · ', $wiz_errors)); ?></p></div>
    <?php endif; ?>

    <form method="post" style="background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:18px 20px;">
        <?php wp_nonce_field('qrk_wizard', 'qrk_wizard_nonce'); ?>
        <input type="hidden" name="qrk_wizard_action" value="create_event">

        <h2 style="margin:0 0 12px;font-size:14px;color:#2271b1;">1 · L'événement</h2>
        <table class="form-table" style="margin-top:0;">
            <tr><th><label for="wiz-name">Nom <span style="color:#d63638;">*</span></label></th>
                <td><input type="text" id="wiz-name" name="name" required style="width:100%;" placeholder="Ex. Kermesse 2027"></td></tr>
            <tr><th><label for="wiz-date-start">Dates <span style="color:#d63638;">*</span></label></th>
                <td>
                    <input type="date" id="wiz-date-start" name="date_start" required value="<?php echo esc_attr(date('Y-m-d', strtotime('+14 days'))); ?>">
                    <span style="margin:0 6px;">→</span>
                    <input type="date" name="date_end" required value="<?php echo esc_attr(date('Y-m-d', strtotime('+15 days'))); ?>">
                </td></tr>
            <tr><th><label for="wiz-location">Lieu</label></th>
                <td><input type="text" id="wiz-location" name="location" style="width:100%;" placeholder="Ex. École Jean Jaurès"></td></tr>
            <tr><th><label for="wiz-desc">Description</label></th>
                <td><textarea id="wiz-desc" name="description" rows="2" style="width:100%;"></textarea></td></tr>
        </table>

        <h2 style="margin:20px 0 12px;font-size:14px;color:#2271b1;">2 · Comment les gens s'inscrivent</h2>
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:14px;" id="wiz-signup-cards">
            <label style="border:2px solid #2271b1;border-radius:8px;padding:14px;cursor:pointer;display:block;">
                <input type="radio" name="signup_mode" value="code" checked style="margin-right:6px;">
                <strong>Par code d'invitation</strong>
                <p style="margin:6px 0 0;font-size:12px;color:#50575e;">Les familles ouvrent un lien, remplissent le formulaire, vous validez leur dossier.</p>
            </label>
            <label style="border:1px solid #c3c4c7;border-radius:8px;padding:14px;cursor:pointer;display:block;">
                <input type="radio" name="signup_mode" value="import" style="margin-right:6px;">
                <strong>Import d'une liste</strong>
                <p style="margin:6px 0 0;font-size:12px;color:#50575e;">Vous avez déjà la liste des familles (CSV) — vous l'importerez juste après.</p>
            </label>
            <label style="border:1px solid #c3c4c7;border-radius:8px;padding:14px;cursor:pointer;display:block;">
                <input type="radio" name="signup_mode" value="none" style="margin-right:6px;">
                <strong>Sans inscription en ligne</strong>
                <p style="margin:6px 0 0;font-size:12px;color:#50575e;">Vous ajoutez les participants manuellement ou plus tard.</p>
            </label>
        </div>
        <div id="wiz-code-options" style="background:#f6f7f7;border:1px solid #dcdcde;border-radius:8px;padding:12px 16px;margin-bottom:14px;">
            <table class="form-table" style="margin:0;">
                <tr><th>Formulaire</th><td>
                    <label style="margin-right:16px;"><input type="radio" name="inscription_type" value="family" checked> Dossier famille (adultes + enfants + invités)</label>
                    <label><input type="radio" name="inscription_type" value="simple"> Enfant simple (prénom + classe)</label>
                </td></tr>
                <tr><th>Codes</th><td>
                    <input type="number" name="code_count" value="1" min="1" max="50" style="width:70px;"> code(s),
                    <input type="number" name="code_max_uses" value="50" min="1" max="999" style="width:80px;"> utilisations max chacun,
                    libellé <input type="text" name="code_label" placeholder="Ex. Groupe A" style="width:160px;">
                </td></tr>
                <tr><th>Invités</th><td>
                    <label><input type="checkbox" name="allow_guests" checked> Autoriser les invités par famille</label>
                    &nbsp;&nbsp;<input type="number" name="default_guest_quota" value="2" min="0" max="20" style="width:60px;"> invités par défaut
                    &nbsp;&nbsp;<label><input type="checkbox" name="family_guests_enabled"> Invités nommés (prénom + nom de chaque invité)</label>
                </td></tr>
            </table>
        </div>
        <div id="wiz-import-options" style="display:none;background:#f6f7f7;border:1px solid #dcdcde;border-radius:8px;padding:12px 16px;margin-bottom:14px;">
            <p style="margin:0;font-size:13px;color:#50575e;">Après la création, vous arriverez directement sur la page <strong>Participants</strong> de cet événement avec l'outil d'import CSV ouvert.</p>
        </div>

        <div style="background:#f6f7f7;border:1px solid #dcdcde;border-radius:8px;padding:12px 16px;margin-bottom:14px;">
            <strong>Reprendre les dossiers d'un événement précédent</strong>
            <p style="margin:6px 0 8px;font-size:12px;color:#50575e;">Optionnel — copie les dossiers famille déjà validés d'un ancien événement (participants et invités), pour ne pas faire remplir le formulaire à nouveau.</p>
            <label>Événement source :</label>
            <select name="copy_from_event" style="margin:0 8px;">
                <option value="0">— Aucun, partir de zéro —</option>
                <?php foreach ((array) $wiz_events as $we) : ?>
                    <option value="<?php echo (int) $we->id; ?>"><?php echo esc_html($we->name); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <h2 style="margin:20px 0 12px;font-size:14px;color:#2271b1;">3 · Les emails</h2>
        <p style="margin:0 0 10px;color:#50575e;font-size:13px;">Templates par défaut prêts (bienvenue avec QR, validation, quota). L'expéditeur et le SMTP se règlent dans <strong>Emails</strong> à tout moment.</p>

        <p style="margin:20px 0 0;">
            <button type="submit" class="button button-primary button-hero">Créer l'événement</button>
            <a class="button button-hero" href="<?php echo admin_url('admin.php?page=qr-kermesse-v4-home'); ?>">Annuler</a>
        </p>
    </form>
</div>
<script>
(function() {
    const radios = document.querySelectorAll('input[name="signup_mode"]');
    function sync() {
        let v = 'code';
        radios.forEach(r => { if (r.checked) v = r.value; });
        document.getElementById('wiz-code-options').style.display = v === 'code' ? '' : 'none';
        document.getElementById('wiz-import-options').style.display = v === 'import' ? '' : 'none';
    }
    radios.forEach(r => r.addEventListener('change', sync));
    sync();
})();
</script>

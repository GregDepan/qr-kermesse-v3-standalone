<?php
/**
 * Page unifiée « Validations » (3.0.41)
 * Onglets : À valider (file unifiée dossiers + modifications + quotas) ·
 *           Dossiers famille (page complète existante) · Quotas (page complète existante) ·
 *           Historique (lecture seule).
 * Les quotas utilisent l'endpoint AJAX validé qr_kermesse_approve_request.
 */

if (!defined('ABSPATH')) {
    exit;
}

$families_nonce = wp_create_nonce('qr_kermesse_families');
$quota_nonce = wp_create_nonce('qr_kermesse_admin');
$validations_base = admin_url('admin.php?page=qr-kermesse-validations');

// Aperçu d'un dossier (enfants + invités chargés ponctuellement)
if (!function_exists('qrk_validations_family_children')) {
    function qrk_validations_family_children($database, $family_id) {
        return (array) $database->get_results(
            "SELECT first_name, last_name, class_name FROM {$database->get_table_name('family_children')} WHERE family_id = %d ORDER BY id",
            [$family_id]
        );
    }
}
if (!function_exists('qrk_validations_family_guests')) {
    function qrk_validations_family_guests($database, $family_id) {
        return (array) $database->get_results(
            "SELECT first_name, last_name FROM {$database->get_table_name('family_guests')} WHERE family_id = %d ORDER BY id",
            [$family_id]
        );
    }
}
// Libellé type
if (!function_exists('qrk_validations_status_label')) {
    function qrk_validations_status_label($status) {
        $labels = [
            'approved' => '✅ Validé',
            'rejected' => '❌ Rejeté',
            'removed' => '🗑️ Supprimé',
        ];
        return $labels[$status] ?? esc_html($status);
    }
}
?>
<div class="wrap qr-kermesse-admin qrk-page">
    <div class="qrk-pagehead">
        <div class="qrk-pagehead-main">
            <h1 class="qrk-pagehead-title">Validations</h1>
            <p class="qrk-pagehead-sub">Dossiers famille · modifications parentales · demandes de quota — tout se traite ici</p>
        </div>
        
    </div>

    <?php foreach ($messages as $m): ?>
        <div class="notice notice-success is-dismissible"><p>✅ <?php echo esc_html($m); ?></p></div>
    <?php endforeach; ?>
    <?php foreach ($errors as $e): ?>
        <div class="notice notice-error is-dismissible"><p>⚠️ <?php echo esc_html($e); ?></p></div>
    <?php endforeach; ?>
    <div id="qrk-validations-notices"></div>

    <style>
    /* Validations : pleine largeur + présentation unifiée entre onglets */
    .qr-kermesse-admin.qrk-page { max-width: 100% !important; }

    /* En-tête sobre : titre + sous-titre à gauche, accès rapides à droite */
    .qrk-pagehead { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; padding: 4px 0 14px; border-bottom: 1px solid #dcdcde; margin-bottom: 16px; }
    .qrk-pagehead-title { margin: 0; padding: 0; font-size: 23px; line-height: 1.2; font-weight: 700; color: #1d2327; display: flex; align-items: center; gap: 10px; }
    .qrk-pagehead-sub { margin: 4px 0 0; font-size: 13px; color: #646970; }
    .qrk-pagehead-chips { display: flex; gap: 8px; flex-shrink: 0; }
    .qrk-chip { display: inline-flex; align-items: center; gap: 7px; padding: 6px 13px; border: 1px solid #c3c4c7; border-radius: 6px; background: #fff; color: #2c3338; font-size: 13px; font-weight: 600; text-decoration: none; }
    .qrk-chip strong { font-size: 12px; background: #f0f0f1; border-radius: 9px; padding: 1px 8px; color: #2c3338; }
    .qrk-chip.qrk-chip-active { background: #2271b1; border-color: #2271b1; color: #fff; }
    .qrk-chip.qrk-chip-active strong { background: rgba(255,255,255,.22); color: #fff; }
    .qrk-chip:hover { border-color: #2271b1; color: #2271b1; }
    .qrk-chip.qrk-chip-active:hover { color: #fff; }
    @media (max-width: 960px) { .qrk-pagehead { flex-direction: column; align-items: flex-start; } }

    /* Cartes unifiées (.qrk-card : PAS « .card », collision avec WP forms.min.css max-width:520px) */
    .qrk-tabcount { display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 18px; padding: 0 6px; margin-left: 6px; border-radius: 9px; background: #c3c4c7; color: #fff; font-size: 11px; font-weight: 700; vertical-align: middle; }
    .qrk-tabcount.qrk-tabcount-hot { background: #d63638; }

    .qrk-card { background: #fff; border: 1px solid #c3c4c7; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 2px rgba(0,0,0,.04); }
    #qrk-validations-content .qr-kermesse-card {
        background: #fff; border: 1px solid #c3c4c7; border-radius: 8px;
        padding: 0; box-shadow: 0 1px 2px rgba(0,0,0,.04); overflow: hidden; margin-bottom: 16px;
    }
    #qrk-validations-content .qr-kermesse-card-header {
        border-bottom: 1px solid #dcdcde; background: #f6f7f7; padding: 10px 14px; margin: 0;
    }
    #qrk-validations-content .qr-filters { padding: 12px 14px; margin: 0; }

    /* Statistiques (onglet quotas) harmonisées */
    #qrk-validations-content .qr-kermesse-stats-row {
        display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin: 0 0 16px;
    }
    #qrk-validations-content .qr-kermesse-stat-card {
        background: #fff; border: 1px solid #c3c4c7; border-radius: 8px; padding: 12px 16px; margin: 0; box-shadow: 0 1px 2px rgba(0,0,0,.04);
    }

    /* Tables : mêmes en-têtes, mêmes cellules partout */
    #qrk-validations-content table { width: 100% !important; border: none; box-shadow: none; }
    #qrk-validations-content table.widefat thead th,
    #qrk-validations-content table.widefat tfoot th {
        background: #f6f7f7; border-bottom: 1px solid #dcdcde;
        font-size: 12px; color: #50575e; padding: 10px 12px; text-align: left; font-weight: 600;
    }
    #qrk-validations-content table.widefat td { padding: 9px 12px; font-size: 13px; }
    #qrk-validations-content table.widefat.striped > tbody > :nth-child(odd) { background: #f9fafb; }
    #qrk-validations-content .wp-list-table { border: none; }

    /* Badges de statut (dossiers) : même forme de pastille que la file unifiée */
    #qrk-validations-content td span[style*="background:#fff3cd"],
    #qrk-validations-content td span[style*="background:#d4edda"],
    #qrk-validations-content td span[style*="background:#f8d7da"],
    #qrk-validations-content td span[style*="background:#cfe2ff"] {
        border-radius: 12px; font-size: 11px; font-weight: 700; padding: 2px 9px; display: inline-block;
    }

    #qrk-validations-content .notice { margin: 0 0 14px; }

    /* Onglet Participants embarqué : h1 et bannière dégradée → style unifié */
    #qrk-validations-content h1 { display: none; }
    #qrk-validations-content div[style*="linear-gradient(135deg, #2271b1"] {
        background: #fff !important; color: #2c3338 !important;
        border: 1px solid #c3c4c7; border-radius: 8px;
        box-shadow: none !important; padding: 14px 18px !important; margin-bottom: 16px;
    }
    #qrk-validations-content div[style*="linear-gradient(135deg, #2271b1"] button {
        background: #f0f0f1 !important; border: 1px solid #c3c4c7 !important;
        color: #2c3338 !important; border-radius: 6px !important;
    }
    #qrk-validations-content div[style*="linear-gradient(135deg, #2271b1"] button:hover {
        background: #e2e4e7 !important;
    }
    </style>

    <!-- Onglets -->
    <nav class="nav-tab-wrapper qrk-tabwrap">
        <a class="nav-tab <?php echo $valid_tab === 'todo' ? 'nav-tab-active' : ''; ?>"
           href="<?php echo esc_url($validations_base); ?>&tab=todo">📥 À valider
            <span class="qrk-tabcount<?php echo count($todo_rows) > 0 ? ' qrk-tabcount-hot' : ''; ?>"><?php echo count($todo_rows); ?></span></a>
        <a class="nav-tab <?php echo $valid_tab === 'families' ? 'nav-tab-active' : ''; ?>"
           href="<?php echo esc_url($validations_base); ?>&tab=families&embed=validations">Dossiers famille</a>
        <a class="nav-tab <?php echo $valid_tab === 'quotas' ? 'nav-tab-active' : ''; ?>"
           href="<?php echo esc_url($validations_base); ?>&tab=quotas&embed=validations">Quotas</a>
        <a class="nav-tab <?php echo $valid_tab === 'participants' ? 'nav-tab-active' : ''; ?>"
           href="<?php echo esc_url($validations_base); ?>&tab=participants&embed=validations">Participants</a>
        <a class="nav-tab <?php echo $valid_tab === 'history' ? 'nav-tab-active' : ''; ?>"
           href="<?php echo esc_url($validations_base); ?>&tab=history">🗂️ Historique</a>
    </nav>

    <div id="qrk-validations-content">
    <?php if ($valid_tab === 'todo'): ?>

        <?php if (empty($todo_rows)): ?>
            <div class="qrk-empty" style="background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:40px;text-align:center;color:#787c82;">
                <div style="font-size:32px;">🎉</div>
                <p style="font-size:14px;">Rien à valider : aucune inscription, modification ou demande de quota en attente.</p>
            </div>
        <?php else: ?>
        <!-- Barre de filtres + actions en masse -->
        <form method="post" id="qrk-todo-bulk-form" style="margin-bottom:12px;">
            <input type="hidden" name="qr_kermesse_families_nonce" value="<?php echo esc_attr($families_nonce); ?>">
            <input type="hidden" name="validations_action" value="bulk_approve">
            <input type="hidden" name="bulk_targets" id="qrk-bulk-targets" value="">
            <input type="hidden" name="quota_msg" id="qrk-quota-msg" value="">
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                <select id="qrk-filter-event" style="padding:5px 8px;">
                    <option value="">Tous les événements</option>
                    <?php foreach ((array) $events_list as $evl): ?>
                        <option value="<?php echo esc_attr($evl->id); ?>"><?php echo esc_html($evl->name . ($evl->status !== 'active' ? ' (' . $evl->status . ')' : '')); ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="qrk-filter-type" style="padding:5px 8px;">
                    <option value="">Tous les types</option>
                    <option value="family">Dossiers</option>
                    <option value="modification">Modifications</option>
                    <option value="quota">Quotas</option>
                </select>
                <input type="text" id="qrk-filter-search" placeholder="🔍 Nom, email…" style="padding:5px 8px;width:220px;">
                <span style="flex:1;"></span>
                <span id="qrk-selection-info" style="color:#787c82;">Sélection : 0</span>
                <button type="submit" class="button button-primary" id="qrk-bulk-approve">✔ Approuver la sélection</button>
            </div>
        </form>

        <div class="qrk-card" style="background:#fff;border:1px solid #c3c4c7;border-radius:8px;overflow:hidden;">
            <table class="widefat" id="qrk-todo-table">
                <thead><tr>
                    <th style="width:2em;"><input type="checkbox" id="qrk-todo-select-all" title="Tout cocher"></th>
                    <th style="width:130px;">Type</th>
                    <th>Qui / Quoi</th>
                    <th>Détail</th>
                    <th style="width:14%;">Événement</th>
                    <th style="width:90px;">Date</th>
                    <th style="width:280px;">Actions</th>
                    <th style="width:2em;"></th>
                </tr></thead>
                <tbody>
                <?php foreach ($todo_rows as $row): ?>
                    <?php
                    $kind = $row['kind'];
                    $d = $row['data'];
                    
                    if ($kind === 'quota'): 
                        $who = $d->participant_name ?: trim(($d->first_name ?? '') . ' ' . '');
                        $who_email = $d->participant_email;
                        $delta = intval($d->new_quota) - intval($d->current_quota);
                        $detail = 'Quota d\'invités : ' . intval($d->current_quota) . ' → ' . intval($d->new_quota) . ' (' . ($delta > 0 ? '+' : '') . $delta . ')';
                        if (!empty($d->message)) {
                            $detail .= ' — « ' . mb_substr($d->message, 0, 80) . ' »';
                        }
                        $row_date = $d->created_at;
                        $row_event = $d->event_name;
                        $actions = 'quota';
                    else:
                        $who = 'Famille ' . $d->adult1_last_name;
                        $who_email = $d->email;
                        $row_date = ($kind === 'modification') ? ($d->pending_changes_at ?? $d->updated_at) : $d->created_at;
                        $row_event = $d->event_name;
                        $children = qrk_validations_family_children($database, $d->id);
                        $guests = qrk_validations_family_guests($database, $d->id);
                        
                        if ($kind === 'family') {
                            $n_adults = 1 + (!empty($d->adult2_first_name) ? 1 : 0);
                            $detail = $n_adults . ' adulte(s) · ' . count($children) . ' enfant(s)' . (count($guests) > 0 ? ' · ' . count($guests) . ' invité(s)' : '');
                            if (!empty($d->school)) {
                                $detail .= ' · ' . $d->school;
                            }
                            $actions = 'family';
                        } else {
                            // Modification : diff entre la proposition et l'état actuel
                            $proposal = $this->get_family_pending_proposal($d);
                            $p_children = [];
                            foreach ((array) ($proposal['children'] ?? []) as $pc) {
                                $p_children[] = trim(($pc['first_name'] ?? '') . ' ' . ($pc['last_name'] ?? ''));
                            }
                            $c_children = array_map(function ($c) {
                                return trim($c->first_name . ' ' . $c->last_name);
                            }, $children);
                            $added = array_diff($p_children, $c_children);
                            $removed = array_diff($c_children, $p_children);
                            $diff_parts = [];
                            foreach ($added as $a) {
                                $diff_parts[] = '➕ ' . $a;
                            }
                            foreach ($removed as $r) {
                                $diff_parts[] = '➖ ' . $r;
                            }
                            if (isset($proposal['adult1_email']) && $proposal['adult1_email'] !== $d->email && !empty($proposal['adult1_email'])) {
                                $diff_parts[] = '✉️ email : ' . $d->email . ' → ' . $proposal['adult1_email'];
                            }
                            if (isset($proposal['guests']) && count((array) $proposal['guests']) !== count($guests)) {
                                $diff_parts[] = '👥 invités : ' . count($guests) . ' → ' . count((array) $proposal['guests']);
                            }
                            $detail = empty($diff_parts) ? 'Proposition du parent (voir détail)' : implode(' · ', array_map('esc_html', $diff_parts));
                            $actions = 'modification';
                        }
                    endif;
                    
                    $row_id_attr = $kind . ':' . ($kind === 'quota' ? $d->id : $d->id);
                    $row_key = ($kind === 'quota') ? 'q' . $d->id : $d->id;
                    ?>
                    <tr class="qrk-todo-row" data-kind="<?php echo esc_attr($kind); ?>"
                        data-event="<?php echo esc_attr($d->event_id ?? ''); ?>"
                        data-search="<?php echo esc_attr(mb_strtolower($who . ' ' . $who_email)); ?>"
                        data-rowkey="<?php echo esc_attr($row_key); ?>"
                        style="<?php echo $kind !== 'quota' ? 'background:#fcf9e8;' : ''; ?>">
                        <td><input type="checkbox" class="qrk-todo-check" value="<?php echo esc_attr($row_id_attr); ?>"></td>
                        <td>
                            <?php if ($kind === 'family'): ?>
                                <span style="background:#e6f0fa;color:#135e96;padding:3px 10px;border-radius:12px;font-weight:700;font-size:11px;">📄 Dossier</span>
                            <?php elseif ($kind === 'modification'): ?>
                                <span style="background:#f0e6fa;color:#5c2f8a;padding:3px 10px;border-radius:12px;font-weight:700;font-size:11px;">✏️ Modification</span>
                            <?php else: ?>
                                <span style="background:#e6f7ee;color:#008a4b;padding:3px 10px;border-radius:12px;font-weight:700;font-size:11px;">🎟️ Quota</span>
                            <?php endif; ?>
                        </td>
                        <td class="qrk-who">
                            <strong><?php echo esc_html($who); ?></strong>
                            <small style="color:#787c82;display:block;"><?php echo esc_html($who_email); ?></small>
                        </td>
                        <td class="qrk-detail" style="color:#50575e;font-size:12px;"><?php echo wp_kses_post($detail); ?></td>
                        <td><?php echo esc_html($row_event); ?></td>
                        <td style="color:#787c82;font-size:12px;"><?php echo esc_html(human_time_diff(strtotime($row_date))); ?></td>
                        <td class="qrk-actions" style="white-space:nowrap;">
                            <?php if ($kind === 'family'): ?>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="qr_kermesse_families_nonce" value="<?php echo esc_attr($families_nonce); ?>">
                                    <input type="hidden" name="validations_action" value="approve">
                                    <input type="hidden" name="family_id" value="<?php echo (int) $d->id; ?>">
                                    <button type="submit" class="button button-primary" style="font-size:12px;">✔ Valider</button>
                                </form>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=qr-kermesse-validations&tab=families&embed=validations&event_id=' . intval($d->event_id) . '&edit_family=' . $d->id)); ?>" class="button" style="font-size:12px;">✏️ Corriger</a>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Rejeter ce dossier famille ?');">
                                    <input type="hidden" name="qr_kermesse_families_nonce" value="<?php echo esc_attr($families_nonce); ?>">
                                    <input type="hidden" name="validations_action" value="reject">
                                    <input type="hidden" name="family_id" value="<?php echo (int) $d->id; ?>">
                                    <button type="submit" class="button" style="font-size:12px;color:#b32d2e;border-color:#b32d2e;">✕ Rejeter</button>
                                </form>
                            <?php elseif ($kind === 'modification'): ?>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="qr_kermesse_families_nonce" value="<?php echo esc_attr($families_nonce); ?>">
                                    <input type="hidden" name="validations_action" value="apply_changes">
                                    <input type="hidden" name="family_id" value="<?php echo (int) $d->id; ?>">
                                    <button type="submit" class="button button-primary" style="font-size:12px;">✔ Appliquer</button>
                                </form>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Rejeter la modification proposée par le parent ?');">
                                    <input type="hidden" name="qr_kermesse_families_nonce" value="<?php echo esc_attr($families_nonce); ?>">
                                    <input type="hidden" name="validations_action" value="reject_changes">
                                    <input type="hidden" name="family_id" value="<?php echo (int) $d->id; ?>">
                                    <button type="submit" class="button" style="font-size:12px;color:#b32d2e;border-color:#b32d2e;">✕ Rejeter</button>
                                </form>
                            <?php else: ?>
                                <button type="button" class="button button-primary qrk-quota-btn" data-request="<?php echo (int) $d->id; ?>" data-do="approve" style="font-size:12px;">✔ Approuver</button>
                                <button type="button" class="button qrk-quota-btn" data-request="<?php echo (int) $d->id; ?>" data-do="reject" style="font-size:12px;color:#b32d2e;border-color:#b32d2e;">✕ Rejeter</button>
                            <?php endif; ?>
                        </td>
                        <td class="qrk-expand" style="cursor:pointer;color:#2271b1;font-weight:700;" data-target="exp-<?php echo esc_attr($row_key); ?>">›</td>
                    </tr>
                    <!-- Ligne de détail cachée -->
                    <tr class="qrk-exp-row" id="exp-<?php echo esc_attr($row_key); ?>" style="display:none;">
                        <td></td><td></td>
                        <td colspan="6" style="background:#f6f9fc;padding:14px 18px;">
                            <?php if ($kind === 'quota'): ?>
                                <div style="font-weight:700;color:#008a4b;font-size:12px;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px;">Demande de quota</div>
                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px 24px;">
                                    <div>Participant : <strong><?php echo esc_html($who); ?></strong> (<?php echo esc_html($who_email); ?>)</div>
                                    <div>Quota : <strong><?php echo intval($d->current_quota); ?> → <?php echo intval($d->new_quota); ?></strong> (<?php echo $delta > 0 ? '+' : ''; echo $delta; ?>)</div>
                                    <div style="grid-column:span 2;">Message du parent : <em><?php echo esc_html($d->message ?: '—'); ?></em></div>
                                </div>
                                <p style="margin-top:10px;color:#787c82;font-size:12px;">L'approubation met à jour le quota du participant et envoie l'email de confirmation (endpoint validé).</p>
                            <?php else: ?>
                                <div style="font-weight:700;color:#135e96;font-size:12px;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px;">
                                    <?php echo $kind === 'family' ? 'Aperçu du dossier' : 'Modification proposée'; ?> — Famille <?php echo esc_html($d->adult1_last_name); ?><?php echo !empty($d->school) ? ' · ' . esc_html($d->school) : ''; ?>
                                </div>
                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:4px 24px;">
                                    <div>
                                        <div style="display:flex;justify-content:space-between;border-bottom:1px dashed #d5dbe1;padding:3px 0;"><span>Adulte 1</span><strong><?php echo esc_html($d->adult1_first_name . ' ' . $d->adult1_last_name); ?> · <?php echo esc_html($d->email); ?></strong></div>
                                        <?php if (!empty($d->adult2_first_name)): ?>
                                        <div style="display:flex;justify-content:space-between;border-bottom:1px dashed #d5dbe1;padding:3px 0;"><span>Adulte 2</span><strong><?php echo esc_html($d->adult2_first_name . ' ' . $d->adult2_last_name); ?><?php echo !empty($d->adult2_email) ? ' · ' . esc_html($d->adult2_email) : ''; ?></strong></div>
                                        <?php endif; ?>
                                        <div style="display:flex;justify-content:space-between;border-bottom:1px dashed #d5dbe1;padding:3px 0;"><span>Invités nommés</span><strong><?php echo count($guests) > 0 ? esc_html(implode(', ', array_map(function ($g) { return trim($g->first_name . ' ' . $g->last_name); }, $guests))) : '0'; ?></strong></div>
                                    </div>
                                    <div>
                                        <?php foreach ($children as $c): ?>
                                            <div style="display:flex;justify-content:space-between;border-bottom:1px dashed #d5dbe1;padding:3px 0;">
                                                <span>Enfant</span>
                                                <strong><?php echo esc_html($c->first_name . ' ' . $c->last_name . ($c->class_name ? ' — ' . $c->class_name : '')); ?></strong>
                                            </div>
                                        <?php endforeach; ?>
                                        <div style="display:flex;justify-content:space-between;border-bottom:1px dashed #d5dbe1;padding:3px 0;"><span>Total personnes</span><strong><?php echo intval(count($children) + count($guests) + 1 + (!empty($d->adult2_first_name) ? 1 : 0)); ?></strong></div>
                                    </div>
                                </div>
                                <?php if ($kind === 'family' && !empty($d->pending_changes)): ?>
                                    <div class="notice notice-warning inline" style="margin-top:10px;padding:8px 12px;">⚠️ Une modification du parent est en attente sur ce dossier — appliquez ou rejetez d'abord.</div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div style="padding:10px 14px;background:#f6f7f7;border-top:1px solid #dcdcde;color:#787c82;">
                <span id="qrk-todo-count"><?php echo count($todo_rows); ?> élément(s) à traiter</span>
            </div>
        </div>
        <?php endif; ?>

        <script>
        (function() {
            const ajaxUrl = '<?php echo esc_url(admin_url('admin-ajax.php')); ?>';
            const nonce = '<?php echo esc_js($quota_nonce); ?>';
            const $ = jQuery;

            function showNotice(message, isError) {
                $('#qrk-validations-notices').html('<div class="notice ' + (isError ? 'notice-error' : 'notice-success') + ' is-dismissible"><p>' + message + '</p></div>');
            }

            // ----- Filtres -----
            function applyFilters() {
                const ev = $('#qrk-filter-event').val();
                const ty = $('#qrk-filter-type').val();
                const se = ($('#qrk-filter-search').val() || '').toLowerCase();
                let visible = 0;
                $('tr.qrk-todo-row').each(function() {
                    const $r = $(this);
                    const ok = (!ev || $r.data('event') == ev) && (!ty || $r.data('kind') === ty) && (!se || String($r.data('search')).indexOf(se) > -1);
                    $r.toggle(ok);
                    $('#exp-' + $r.data('rowkey')).toggle(ok && $r.hasClass('qrk-open'));
                    if (ok) visible++;
                });
                $('#qrk-todo-count').text(visible + ' élément(s) à traiter (filtrés)');
            }
            $(document).on('change input', '#qrk-filter-event, #qrk-filter-type, #qrk-filter-search', applyFilters);

            // ----- Dépliage -----
            $('.qrk-expand').on('click', function() {
                const $row = $(this).closest('tr.qrk-todo-row');
                const target = $('#exp-' + $row.data('rowkey'));
                target.toggle();
                $row.toggleClass('qrk-open', target.is(':visible'));
                $(this).text(target.is(':visible') ? '⌄' : '›');
            });

            // ----- Sélection + masse -----
            function updateSelection() {
                const n = $('.qrk-todo-check:checked').length;
                $('#qrk-selection-info').text('Sélection : ' + n);
            }
            $('#qrk-todo-select-all').on('change', function() {
                $('tr.qrk-todo-row:visible .qrk-todo-check').prop('checked', this.checked);
                updateSelection();
            });
            $(document).on('change', '.qrk-todo-check', updateSelection);

            function processQuotas(ids, action, onDone) {
                let processed = 0, fails = 0, emailInfo = null;
                if (ids.length === 0) { onDone(true); return; }
                ids.forEach(function(id) {
                    $.post(ajaxUrl, {
                        action: 'qr_kermesse_approve_request',
                        request_id: id,
                        request_action: action,
                        nonce: nonce
                    }).done(function(response) {
                        processed++;
                        if (response && response.success) {
                            emailInfo = { sent: !!(response.data && response.data.email_sent), error: (response.data && response.data.email_error) || '' };
                            const $row = $('tr.qrk-todo-row[data-rowkey="q' + id + '"]');
                            $row.css('opacity', .45).find('.qrk-actions').html('<em style="color:#787c82;">' + (action === 'approve' ? 'Approuvée' : 'Rejetée') + '</em>');
                            $row.find('.qrk-todo-check').prop('checked', false).prop('disabled', true);
                        } else {
                            fails++;
                            showNotice('Erreur pour la demande #' + id + ' : ' + (response && response.data ? (response.data.message || JSON.stringify(response.data)) : 'réponse invalide'), true);
                        }
                        if (processed === ids.length) { onDone(fails === 0, emailInfo); }
                    }).fail(function() {
                        processed++;
                        fails++;
                        if (processed === ids.length) { onDone(fails === 0, emailInfo); }
                    });
                });
            }

            $('#qrk-bulk-approve').on('click', function(e) {
                const quotaIds = $('.qrk-todo-check:checked').filter(function() { return this.value.indexOf('quota:') === 0; }).map(function() { return this.value.substr(6); }).get();
                const famMod = $('.qrk-todo-check:checked').filter(function() { return this.value.indexOf('quota:') !== 0; }).map(function() { return this.value; }).get();
                $('#qrk-bulk-targets').val(famMod.join(','));
                if (quotaIds.length === 0) {
                    if (famMod.length === 0) { e.preventDefault(); return false; }
                    return true; // POST classique fam/mod
                }
                e.preventDefault();
                processQuotas(quotaIds, 'approve', function(ok, emailInfo) {
                    let msg = quotaIds.length + ' demande(s) de quota approuvée(s).';
                    if (emailInfo) {
                        msg += emailInfo.sent ? ' Emails de confirmation envoyés ✓' : ' ⚠️ Email de confirmation NON envoyé : ' + (emailInfo.error || 'limite 1 email/minute — réessayez dans 1 minute.');
                    }
                    $('#qrk-quota-msg').val(msg);
                    if (famMod.length > 0) { $('#qrk-todo-bulk-form')[0].submit(); }
                    else { showNotice(msg, false); updateSelection(); }
                });
            });

            // ----- Boutons quota unitaires (endpoint validé) -----
            $('.qrk-quota-btn').on('click', function() {
                const btn = $(this);
                const id = btn.data('request');
                const doAct = btn.data('do');
                btn.prop('disabled', true);
                processQuotas([id], doAct, function(ok, emailInfo) {
                    btn.prop('disabled', false);
                    if (ok) {
                        let msg = 'Demande #' + id + ' ' + (doAct === 'approve' ? 'approuvée' : 'rejetée') + '.';
                        if (doAct === 'approve' && emailInfo) {
                            msg += emailInfo.sent ? ' Email de confirmation envoyé ✓' : ' ⚠️ Email NON envoyé : ' + (emailInfo.error || 'limite 1 email/minute — réessayez dans 1 minute.');
                        }
                        showNotice(msg, false);
                        updateSelection();
                    }
                });
            });
        })();
        </script>

    <?php elseif ($valid_tab === 'families'): ?>
        <?php
        $qrk_ev = intval($_GET['event_id'] ?? ($families_event_selected ?? 0));
        $qrk_db = QR_Kermesse_Database::get_instance();
        $qrk_bare = $qrk_ev > 0 ? $qrk_db->get_results(
            "SELECT id, name FROM {$qrk_db->get_table_name('participants')} WHERE event_id = %d AND id NOT IN (SELECT COALESCE(participant_id, 0) FROM {$qrk_db->get_table_name('families')} WHERE event_id = %d AND participant_id > 0)",
            [$qrk_ev, $qrk_ev]
        ) : [];
        if (!empty($qrk_bare)) : ?>
        <div class="notice notice-info" style="margin:0 0 14px;"><p>ℹ️ <?php echo count($qrk_bare); ?> participant(s) de cet événement n'ont pas de dossier famille (créés par l'ancien système ou directement en admin) — ils figurent dans <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $qrk_ev); ?>">Participants</a>, pas ici.</p></div>
        <?php endif; ?>
        <?php ob_start(); $this->families_page(); echo ob_get_clean(); ?>

    <?php elseif ($valid_tab === 'quotas'): ?>
        <?php
        // Onglet Quotas simplifié : la liste complète des demandes (en attente d'abord),
        // même style que la file « À valider ». L'ancien endpoint AJAX validé est réutilisé tel quel.
        $qrk_db = QR_Kermesse_Database::get_instance();
        $all_quota_requests = $qrk_db->get_results(
            "SELECT pr.*, p.name AS participant_name, p.email AS participant_email, p.event_id AS p_event_id, e.name AS event_name
             FROM {$qrk_db->get_table_name('participant_requests')} pr
             LEFT JOIN {$qrk_db->get_table_name('participants')} p ON p.id = pr.participant_id
             LEFT JOIN {$qrk_db->get_table_name('events')} e ON e.id = p.event_id
             ORDER BY (pr.status = 'pending') DESC, pr.created_at DESC
             LIMIT 500"
        );
        ?>
        <div class="qrk-card" style="margin-bottom:16px;">
            <table class="widefat" id="qrk-quota-table">
                <thead><tr>
                    <th style="width:110px;">Statut</th>
                    <th>Participant</th>
                    <th>Quota</th>
                    <th>Raison</th>
                    <th>Événement</th>
                    <th>Date</th>
                    <th style="width:190px;">Actions</th>
                </tr></thead>
                <tbody>
                <?php if (empty($all_quota_requests)) : ?>
                    <tr><td colspan="7" style="padding:20px;text-align:center;color:#787c82;">Aucune demande de quota.</td></tr>
                <?php else : foreach ($all_quota_requests as $q) :
                    $qid = (int) $q->id;
                    $delta = (int) $q->new_quota - (int) $q->old_quota;
                    ?>
                    <tr class="qrk-quotarow" data-request="<?php echo $qid; ?>">
                        <td>
                            <?php if ($q->status === 'pending') : ?>
                                <span class="qrk-qstatus" style="background:#fff3cd;color:#664d03;">En attente</span>
                            <?php elseif ($q->status === 'approved') : ?>
                                <span class="qrk-qstatus" style="background:#d4edda;color:#155724;">Approuvée</span>
                            <?php else : ?>
                                <span class="qrk-qstatus" style="background:#f8d7da;color:#721c24;">Rejetée</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?php echo esc_html($q->participant_name ?: '—'); ?></strong>
                            <?php if ($q->participant_email) : ?><small style="color:#787c82;display:block;"><?php echo esc_html($q->participant_email); ?></small><?php endif; ?>
                        </td>
                        <td style="white-space:nowrap;font-size:12px;">
                            <strong><?php echo (int) $q->old_quota; ?> → <?php echo (int) $q->new_quota; ?></strong>
                            <span style="color:#008a4b;font-weight:700;">(+<?php echo $delta; ?>)</span>
                        </td>
                        <td style="color:#50575e;font-size:12px;"><?php echo esc_html(mb_strimwidth($q->reason ?? '', 0, 60, '…')); ?></td>
                        <td style="font-size:12px;"><?php echo esc_html($q->event_name ?: '—'); ?></td>
                        <td style="color:#787c82;font-size:12px;"><?php echo esc_html(human_time_diff(strtotime($q->created_at))); ?></td>
                        <td class="qrk-qactions" style="white-space:nowrap;">
                            <?php if ($q->status === 'pending') : ?>
                                <button type="button" class="button button-primary qrk-quota-btn" data-request="<?php echo $qid; ?>" data-do="approve" style="font-size:12px;">✔ Approuver</button>
                                <button type="button" class="button qrk-quota-btn" data-request="<?php echo $qid; ?>" data-do="reject" style="font-size:12px;color:#b32d2e;border-color:#b32d2e;">✕ Rejeter</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <style>
        .qrk-qstatus { display:inline-block; padding:2px 9px; border-radius:12px; font-size:11px; font-weight:700; }
        </style>
        <script>
        (function() {
            const ajaxUrl = <?php echo json_encode(admin_url('admin-ajax.php')); ?>;
            const nonce = <?php echo json_encode($quota_nonce); ?>;
            const $ = jQuery;
            function showNotice(msg, isErr) {
                const d = document.createElement('div');
                d.className = 'notice ' + (isErr ? 'notice-error' : 'notice-success') + ' is-dismissible';
                d.style.margin = '0 0 14px';
                d.innerHTML = '<p>' + (isErr ? '⚠️ ' : '✅ ') + msg + '</p>';
                document.getElementById('qrk-validations-notices').appendChild(d);
            }
            $('.qrk-quota-btn').on('click', function() {
                const btn = jQuery(this);
                const id = btn.data('request');
                const doAct = btn.data('do');
                const $row = btn.closest('tr');
                btn.prop('disabled', true);
                jQuery.post(ajaxUrl, {
                    action: 'qr_kermesse_approve_request',
                    request_id: id,
                    request_action: doAct,
                    nonce: nonce
                }).done(function(response) {
                    btn.prop('disabled', false);
                    if (response && response.success) {
                        $row.find('.qrk-qstatus')
                            .attr('style', doAct === 'approve' ? 'background:#d4edda;color:#155724;' : 'background:#f8d7da;color:#721c24;')
                            .text(doAct === 'approve' ? 'Approuvée' : 'Rejetée');
                        $row.find('.qrk-qactions').html('<em style="color:#787c82;">' + (doAct === 'approve' ? 'Approuvée' : 'Rejetée') + '</em>');
                        let msg = 'Demande #' + id + ' ' + (doAct === 'approve' ? 'approuvée' : 'rejetée') + '.';
                        const emailInfo = { sent: !!(response.data && response.data.email_sent), error: (response.data && response.data.email_error) || '' };
                        if (doAct === 'approve') {
                            msg += emailInfo.sent ? ' Email de confirmation envoyé ✓' : ' ⚠️ Email NON envoyé : ' + (emailInfo.error || 'limite 1 email/minute — réessayez dans 1 minute.');
                        }
                        showNotice(msg, false);
                    } else {
                        showNotice('Erreur pour la demande #' + id + ' : ' + (response && response.data ? (response.data.message || JSON.stringify(response.data)) : 'réponse invalide'), true);
                    }
                }).fail(function() {
                    btn.prop('disabled', false);
                    showNotice('Erreur réseau pour la demande #' + id, true);
                });
            });
        })();
        </script>

    <?php elseif ($valid_tab === 'participants'): ?>
        <?php
        // Onglet Participants : la page complète embarquée (même moteur que la page autonome).
        // Bannière/h1 internes neutralisés par le CSS ci-dessous pour rester dans le style unifié.
        ob_start();
        $this->participants_page();
        echo ob_get_clean();
        ?>

    <?php else: /* history */ ?>
        <?php
        // Filtre événement de l'historique
        $h_event = intval($_GET['event_id'] ?? 0);
        ?>
        <form method="get" style="margin-bottom:12px;">
            <input type="hidden" name="page" value="qr-kermesse-validations">
            <input type="hidden" name="tab" value="history">
            <select name="event_id" onchange="this.form.submit()" style="padding:5px 8px;">
                <option value="0">Tous les événements</option>
                <?php foreach ((array) $events_list as $evl): ?>
                    <option value="<?php echo esc_attr($evl->id); ?>" <?php selected($h_event, $evl->id); ?>><?php echo esc_html($evl->name); ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <div class="qrk-card" style="background:#fff;border:1px solid #c3c4c7;border-radius:8px;margin-bottom:20px;">
            <div style="padding:10px 14px;font-weight:700;background:#f6f7f7;border-bottom:1px solid #dcdcde;">📄 Dossiers famille traités</div>
            <table class="widefat striped">
                <thead><tr>
                    <th>Famille</th><th>Email</th><th>Événement</th><th>Statut</th><th>Décision</th>
                </tr></thead>
                <tbody>
                <?php if (empty($history_families)): ?>
                    <tr><td colspan="5" style="text-align:center;color:#787c82;">Aucun dossier traité pour le moment.</td></tr>
                <?php endif; ?>
                <?php foreach ((array) $history_families as $hf): ?>
                    <?php if ($h_event > 0 && intval($hf->event_id) !== $h_event) continue; ?>
                    <tr>
                        <td><strong>Famille <?php echo esc_html($hf->adult1_last_name); ?></strong></td>
                        <td><?php echo esc_html($hf->email); ?></td>
                        <td><?php echo esc_html($hf->event_name); ?></td>
                        <td><?php echo qrk_validations_status_label($hf->status); ?></td>
                        <td style="color:#787c82;font-size:12px;"><?php echo !empty($hf->decided_at) ? esc_html(human_time_diff(strtotime($hf->decided_at))) : '—'; ?> (<?php echo esc_html(human_time_diff(strtotime($hf->created_at))); ?>)</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="qrk-card" style="background:#fff;border:1px solid #c3c4c7;border-radius:8px;">
            <div style="padding:10px 14px;font-weight:700;background:#f6f7f7;border-bottom:1px solid #dcdcde;">🎟️ Demandes de quota traitées</div>
            <table class="widefat striped">
                <thead><tr>
                    <th>Participant</th><th>Événement</th><th>Quota</th><th>Statut</th><th>Traité</th>
                </tr></thead>
                <tbody>
                <?php if (empty($history_quotas)): ?>
                    <tr><td colspan="5" style="text-align:center;color:#787c82;">Aucune demande traitée pour le moment.</td></tr>
                <?php endif; ?>
                <?php foreach ((array) $history_quotas as $hq): ?>
                    <?php if ($h_event > 0 && intval($hq->event_id ?? 0) !== $h_event) continue; ?>
                    <tr>
                        <td><strong><?php echo esc_html($hq->participant_name); ?></strong></td>
                        <td><?php echo esc_html($hq->event_name); ?></td>
                        <td><?php echo intval($hq->current_quota); ?> → <?php echo intval($hq->new_quota); ?></td>
                        <td><?php echo $hq->status === 'approved' ? '✅ Approuvée' : '❌ Rejetée'; ?></td>
                        <td style="color:#787c82;font-size:12px;"><?php echo !empty($hq->processed_at) ? esc_html(human_time_diff(strtotime($hq->processed_at))) : '—'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    </div>
</div>

<?php
/**
 * Liste des événements — style unifié V4 (table sobre, recherche conservée)
 */

if (!defined('ABSPATH')) {
    exit;
}

// Les événements sont préparés par la classe Admin
// Variable $events disponible ici

// Afficher les messages de succès/erreur
if (isset($_GET['created'])) {
    $copied_msg = '';
    if (isset($_GET['copied']) && intval($_GET['copied']) > 0) {
        $copied_msg = '<p><strong>📋 ' . intval($_GET['copied']) . ' participant(s) repris'
            . (isset($_GET['copied_families']) && intval($_GET['copied_families']) > 0 ? ' (dont ' . intval($_GET['copied_families']) . ' dossier(s) famille)' : '')
            . ' :</strong> nouveaux QR codes générés, emails à renvoyer depuis la liste des participants. L\'inscription reste ouverte.</p>';
    }
    if (isset($_GET['copy_error']) && $_GET['copy_error'] !== '') {
        echo '<div class="notice notice-warning is-dismissible"><p><strong>⚠️ ' . esc_html(sanitize_text_field($_GET['copy_error'])) . '</strong></p></div>';
    }
    echo '<div class="notice notice-success is-dismissible"><p><strong>🎉 Événement créé avec succès !</strong> Vous pouvez maintenant ajouter des participants.</p>' . $copied_msg . '</div>';
}
if (isset($_GET['updated'])) {
    echo '<div class="notice notice-success is-dismissible"><p><strong>✅ Événement mis à jour avec succès !</strong></p></div>';
}
if (isset($_GET['deleted'])) {
    echo '<div class="notice notice-success is-dismissible"><p><strong>🗑️ Événement supprimé avec succès !</strong> Toutes les données associées ont été effacées.</p></div>';
}
if (isset($_GET['error']) && $_GET['error'] === 'delete') {
    echo '<div class="notice notice-error is-dismissible"><p><strong>❌ Erreur lors de la suppression !</strong> Veuillez réessayer.</p></div>';
}
?>

<div class="wrap qr-kermesse-admin qrk-page">
    <div class="qrk-pagehead">
        <div class="qrk-pagehead-main">
            <h1 class="qrk-pagehead-title">Événements</h1>
            <p class="qrk-pagehead-sub">Créez un événement et suivez ses inscriptions, dossiers et emails.</p>
        </div>
        <div class="qrk-pagehead-chips">
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-wizard'); ?>" class="button button-primary">+ Nouvel événement (assistant)</a>
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=add'); ?>" class="button">Formulaire complet</a>
        </div>
    </div>

    <div class="qrk-card" style="margin-bottom:16px;">
        <div class="qrk-card-body" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
            <input type="text" id="events-search" placeholder="Rechercher un événement…" autocomplete="off" style="min-width:240px;">
            <select id="status-filter" style="min-width:180px;">
                <option value="">Tous les statuts</option>
                <option value="draft">Brouillon</option>
                <option value="active">Actif</option>
                <option value="ended">Terminé</option>
                <option value="cancelled">Annulé</option>
            </select>
        </div>
    </div>

    <?php if (empty($events)): ?>
        <div class="qrk-card">
            <div class="qrk-card-body" style="text-align:center;padding:32px;">
                <p style="font-size:15px;font-weight:600;margin:0 0 6px;">Aucun événement trouvé</p>
                <p style="color:#646970;margin:0 0 16px;">Créez votre premier événement pour commencer à gérer les participants et leurs QR codes.</p>
                <a href="<?php echo admin_url('admin.php?page=qr-kermesse-wizard'); ?>" class="button button-primary button-hero">+ Nouvel événement</a>
            </div>
        </div>
    <?php else: ?>
        <div class="qrk-card">
            <table class="widefat" id="events-container">
                <thead>
                    <tr>
                        <th style="width:34%;">Événement</th>
                        <th style="width:22%;">Dates</th>
                        <th style="width:16%;">Lieu</th>
                        <th style="width:10%;">Participants</th>
                        <th style="width:18%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($events as $event):
                    $delete_url = wp_nonce_url(
                        admin_url('admin.php?page=qr-kermesse-events&action=delete&id=' . $event->id),
                        'delete_event_' . $event->id
                    );
                    $start_date = new DateTime($event->date_start);
                    $end_date = new DateTime($event->date_end);

                    $status_labels = [
                        'draft'     => 'Brouillon',
                        'active'    => 'Actif',
                        'ended'     => 'Terminé',
                        'cancelled' => 'Annulé',
                    ];
                    $status_label = $status_labels[$event->status] ?? 'Inconnu';
                    $badge = [
                        'draft'     => 'qrk-badge-info',
                        'active'    => 'qrk-badge-ok',
                        'ended'     => 'qrk-badge-wait',
                        'cancelled' => 'qrk-badge-ko',
                    ];
                    $badge_class = $badge[$event->status] ?? 'qrk-badge-info';
                ?>
                    <tr data-status="<?php echo esc_attr($event->status); ?>" data-name="<?php echo esc_attr(strtolower($event->name . ' ' . $event->location)); ?>">
                        <td>
                            <strong style="font-size:14px;"><a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=edit&id=' . $event->id); ?>" style="text-decoration:none;color:#1d2327;"><?php echo esc_html($event->name); ?></a></strong>
                            <span class="qrk-badge <?php echo $badge_class; ?>" style="margin-left:8px;"><?php echo esc_html($status_label); ?></span>
                            <?php if ($event->description): ?>
                                <div style="color:#646970;font-size:12px;margin-top:4px;"><?php echo esc_html(wp_trim_words($event->description, 14)); ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="font-size:13px;color:#2c3338;">
                            <?php echo $start_date->format('d/m/Y'); ?> → <?php echo $end_date->format('d/m/Y'); ?>
                        </td>
                        <td style="font-size:13px;color:#2c3338;"><?php echo esc_html($event->location ?: '—'); ?></td>
                        <td style="font-size:13px;">
                            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-validations&tab=participants&embed=validations&event_id=' . $event->id); ?>"><?php echo (int) $event->participant_count; ?></a>
                        </td>
                        <td>
                            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=edit&id=' . $event->id); ?>" class="button button-small" style="margin-right:4px;">✏️ Modifier</a>
                            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-validations&tab=participants&embed=validations&event_id=' . $event->id); ?>" class="button button-small" style="margin-right:4px;">👥 Participants</a>
                            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-emails&event_id=' . $event->id); ?>" class="button button-small" style="margin-right:4px;">✉️ Emails</a>
                            <a href="<?php echo $delete_url; ?>" class="button button-small" style="color:#b32d2e;border-color:#b32d2e;" onclick="return confirm('Êtes-vous sûr de vouloir supprimer cet événement ? Cette action est irréversible.');">🗑️</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
// Recherche + filtre statut en temps réel
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('events-search');
    const statusFilter = document.getElementById('status-filter');
    const container = document.getElementById('events-container');

    if (searchInput && container) {
        function filterEvents() {
            const searchTerm = searchInput.value.toLowerCase();
            const statusTerm = statusFilter.value;
            const rows = container.querySelectorAll('tbody tr');

            rows.forEach(row => {
                const name = row.getAttribute('data-name') || '';
                const status = row.getAttribute('data-status') || '';
                const matches = name.includes(searchTerm) && (!statusTerm || status === statusTerm);
                row.style.display = matches ? '' : 'none';
            });
        }

        searchInput.addEventListener('input', filterEvents);
        statusFilter.addEventListener('change', filterEvents);
    }
});
</script>

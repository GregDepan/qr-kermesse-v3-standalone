<?php
/**
 * Template pour la configuration des emails - Style Sneat Moderne
 * 
 * @package QR_Kermesse
 * @version 3.0.5
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

// Récupérer la configuration email actuelle
$email_handler = QR_Kermesse_Email::get_instance();
$smtp_config = $email_handler->get_smtp_config();

// Gestion des messages
$message = '';
$message_type = '';

if (isset($_GET['message'])) {
    switch ($_GET['message']) {
        case 'smtp_saved':
            $message = 'Configuration SMTP sauvegardée avec succès !';
            $message_type = 'success';
            break;
    }
}

if (isset($_GET['test_result'])) {
    $test_message = urldecode($_GET['test_message'] ?? '');
    if ($_GET['test_result'] === 'success') {
        $message = 'Test envoyé avec succès ! ' . $test_message;
        $message_type = 'success';
    } else {
        $message = 'Échec du test : ' . $test_message;
        $message_type = 'error';
    }
}

// Obtenir les statistiques d'envoi
$database = QR_Kermesse_Database::get_instance();
$email_stats = null;
if ($database) {
    $email_stats = $database->get_row(
        "SELECT 
            COUNT(*) as total_emails,
            SUM(CASE WHEN status IN ('sent', 'success') THEN 1 ELSE 0 END) as sent,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
            AVG(attempt_number) as avg_attempts
         FROM {$database->get_table_name('email_logs')} 
         WHERE sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
    );
}
?>

<div class="wrap qr-kermesse-admin">
    <!-- Header moderne -->
    <div class="qr-kermesse-dashboard-header">
        <div class="qr-kermesse-welcome">
            <h1>
                <span class="dashicons dashicons-email"></span>
                Configuration Email
            </h1>
            <p class="qr-kermesse-subtitle">Configurez SMTP et gérez les templates d'emails</p>
        </div>
    </div>

    <!-- Alertes -->
    <?php if ($message): ?>
        <div class="qr-kermesse-alert <?php echo $message_type === 'success' ? 'success' : 'error'; ?>" style="margin-bottom: 1.5rem;">
            <?php echo esc_html($message); ?>
        </div>
    <?php endif; ?>

    <!-- Statistiques rapides -->
    <?php if ($email_stats): ?>
        <div class="qr-kermesse-stats-cards qr-kermesse-grid cols-4" style="margin-bottom: 1.5rem;">
            <div class="qr-kermesse-stat-item">
                <div class="qr-kermesse-stat-number" style="color: var(--qr-primary);"><?php echo number_format($email_stats->total_emails); ?></div>
                <div class="qr-kermesse-stat-label">Emails envoyés</div>
            </div>
            <div class="qr-kermesse-stat-item">
                <div class="qr-kermesse-stat-number" style="color: var(--qr-success);"><?php echo number_format($email_stats->sent); ?></div>
                <div class="qr-kermesse-stat-label">Succès</div>
            </div>
            <div class="qr-kermesse-stat-item">
                <div class="qr-kermesse-stat-number" style="color: var(--qr-error);"><?php echo number_format($email_stats->failed); ?></div>
                <div class="qr-kermesse-stat-label">Échecs</div>
            </div>
            <div class="qr-kermesse-stat-item">
                <div class="qr-kermesse-stat-number" style="color: var(--qr-info);"><?php echo number_format($email_stats->avg_attempts, 1); ?></div>
                <div class="qr-kermesse-stat-label">Tentatives moy.</div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Carte principale -->
    <div class="qr-kermesse-card">
        <!-- Tabs navigation -->
        <div style="display: flex; gap: 0; border-bottom: 1px solid var(--qr-border); margin-bottom: 1.5rem;">
            <button class="qr-kermesse-tab-button active" data-tab="smtp-config" style="padding: 0.75rem 1.5rem; background: none; border: none; border-bottom: 2px solid var(--qr-primary); color: var(--qr-primary); font-weight: 500; cursor: pointer; transition: var(--qr-transition);">
                ⚙️ Configuration SMTP
            </button>
            <button class="qr-kermesse-tab-button" data-tab="email-templates" style="padding: 0.75rem 1.5rem; background: none; border: none; border-bottom: 2px solid transparent; color: var(--qr-text-light); font-weight: 500; cursor: pointer; transition: var(--qr-transition);">
                📧 Templates
            </button>
            <button class="qr-kermesse-tab-button" data-tab="email-test" style="padding: 0.75rem 1.5rem; background: none; border: none; border-bottom: 2px solid transparent; color: var(--qr-text-light); font-weight: 500; cursor: pointer; transition: var(--qr-transition);">
                🧪 Test
            </button>
            <button class="qr-kermesse-tab-button" data-tab="email-logs" style="padding: 0.75rem 1.5rem; background: none; border: none; border-bottom: 2px solid transparent; color: var(--qr-text-light); font-weight: 500; cursor: pointer; transition: var(--qr-transition);">
                📝 Logs
            </button>
        </div>

        <!-- Tab: SMTP Config -->
        <div id="smtp-config" class="qr-kermesse-tab-content active">
            <form method="post" action="<?php echo admin_url('admin.php'); ?>" class="qr-kermesse-form">
                <input type="hidden" name="page" value="qr-kermesse-email-config">
                <input type="hidden" name="action" value="save_smtp">
                <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('qr_kermesse_admin'); ?>">

                <!-- Toggle SMTP -->
                <div class="qr-kermesse-form-group" style="margin-bottom: 1.5rem; padding-bottom: 1.5rem; border-bottom: 1px solid var(--qr-border);">
                    <label style="display: flex; align-items: center; gap: 0.75rem; font-weight: 500; font-size: 0.9375rem; color: var(--qr-heading);">
                        <input type="checkbox" id="smtp_enabled" name="smtp_enabled" <?php checked($smtp_config['enabled']); ?> style="width: 18px; height: 18px;">
                        Activer SMTP
                    </label>
                    <p style="margin-top: 0.5rem; color: var(--qr-text-light); font-size: 0.8125rem;">Si désactivé, utilise la configuration mail par défaut de WordPress</p>
                </div>

                <!-- SMTP Settings -->
                <div id="smtp-settings" style="<?php echo $smtp_config['enabled'] ? '' : 'display: none;'; ?>">
                    <h3 style="margin-bottom: 1rem; font-size: 1rem; color: var(--qr-heading);">🌐 Paramètres du serveur</h3>

                    <div class="qr-kermesse-grid cols-2" style="margin-bottom: 1.25rem;">
                        <div>
                            <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                                Serveur SMTP <span style="color: var(--qr-error);">*</span>
                            </label>
                            <input type="text" id="smtp_host" name="smtp_host" value="<?php echo esc_attr($smtp_config['host']); ?>" required
                                   style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem;">
                            <p style="margin-top: 0.375rem; color: var(--qr-text-light); font-size: 0.8125rem;">Ex: smtp.gmail.com, smtp-mail.outlook.com, ssl0.ovh.net</p>
                        </div>

                        <div>
                            <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                                Port
                            </label>
                            <select id="smtp_port" name="smtp_port" style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem; background: var(--qr-bg-white);">
                                <option value="587" <?php selected($smtp_config['port'], 587); ?>>587 (TLS)</option>
                                <option value="465" <?php selected($smtp_config['port'], 465); ?>>465 (SSL)</option>
                                <option value="25" <?php selected($smtp_config['port'], 25); ?>>25 (Non sécurisé)</option>
                                <option value="2525" <?php selected($smtp_config['port'], 2525); ?>>2525 (Alternative)</option>
                            </select>
                        </div>
                    </div>

                    <div class="qr-kermesse-grid cols-2" style="margin-bottom: 1.25rem;">
                        <div>
                            <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                                Identifiant
                            </label>
                            <input type="text" id="smtp_user" name="smtp_user" value="<?php echo esc_attr($smtp_config['username']); ?>"
                                   style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem;">
                        </div>

                        <div>
                            <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                                Mot de passe
                            </label>
                            <input type="password" id="smtp_password" name="smtp_password" value="<?php echo esc_attr($smtp_config['password']); ?>"
                                   style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem;">
                        </div>
                    </div>

                    <div class="qr-kermesse-grid cols-2" style="margin-bottom: 1.25rem;">
                        <div>
                            <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                                De (expéditeur)
                            </label>
                            <input type="email" id="smtp_from_email" name="smtp_from_email" value="<?php echo esc_attr($smtp_config['from_email']); ?>"
                                   style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem;">
                        </div>

                        <div>
                            <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                                Nom de l'expéditeur
                            </label>
                            <input type="text" id="smtp_from_name" name="smtp_from_name" value="<?php echo esc_attr($smtp_config['from_name']); ?>"
                                   style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem;">
                        </div>
                    </div>

                    <div class="qr-kermesse-form-group" style="margin-bottom: 1.25rem;">
                        <label style="display: flex; align-items: center; gap: 0.5rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                            <input type="checkbox" name="smtp_auth" <?php checked($smtp_config['auth']); ?> style="width: 16px; height: 16px;">
                            Authentification requise
                        </label>
                    </div>

                    <div class="qr-kermesse-form-group" style="margin-bottom: 1.25rem;">
                        <label style="display: flex; align-items: center; gap: 0.5rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                            <input type="checkbox" name="smtp_ssl" <?php checked($smtp_config['ssl']); ?> style="width: 16px; height: 16px;">
                            SSL/TLS
                        </label>
                    </div>
                </div>

                <!-- Submit -->
                <div style="margin-top: 1.5rem;">
                    <button type="submit" class="qr-kermesse-button primary">
                        💾 Sauvegarder la configuration
                    </button>
                </div>
            </form>
        </div>

        <!-- Tab: Templates -->
        <div id="email-templates" class="qr-kermesse-tab-content">
            <p style="color: var(--qr-text); margin-bottom: 1rem;">Personnalisez les templates d'emails pour chaque événement.</p>
            <p style="color: var(--qr-text-light); font-size: 0.875rem;">Redirection vers la page de gestion des templates...</p>
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-emails'); ?>" class="qr-kermesse-button primary">
                📧 Gérer les templates
            </a>
        </div>

        <!-- Tab: Test -->
        <div id="email-test" class="qr-kermesse-tab-content">
            <h3 style="margin-bottom: 1rem; font-size: 1rem; color: var(--qr-heading);">🧪 Envoyer un email de test</h3>
            <form method="post" action="<?php echo admin_url('admin.php'); ?>" class="qr-kermesse-form">
                <input type="hidden" name="page" value="qr-kermesse-email-config">
                <input type="hidden" name="action" value="test_smtp">
                <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('qr_kermesse_admin'); ?>">

                <div class="qr-kermesse-form-group" style="margin-bottom: 1.25rem;">
                    <label style="display: block; margin-bottom: 0.375rem; font-weight: 500; font-size: 0.875rem; color: var(--qr-heading);">
                        Email de destination
                    </label>
                    <input type="email" name="test_email" required placeholder="votre@email.com"
                           style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid var(--qr-border); border-radius: var(--qr-radius); font-size: 0.9375rem;">
                </div>

                <button type="submit" class="qr-kermesse-button secondary">
                    🧪 Envoyer le test
                </button>
            </form>
        </div>

        <!-- Tab: Logs -->
        <div id="email-logs" class="qr-kermesse-tab-content">
            <h3 style="margin-bottom: 1rem; font-size: 1rem; color: var(--qr-heading);">📝 Logs d'envoi (30 derniers jours)</h3>
            <p style="color: var(--qr-text-light); font-size: 0.875rem;">Consultez l'historique des envois d'emails.</p>
            <!-- TODO: Ajouter tableau des logs -->
        </div>
    </div>
</div>

<script>
// Gestion des tabs
document.addEventListener('DOMContentLoaded', function() {
    const tabButtons = document.querySelectorAll('.qr-kermesse-tab-button');
    const tabContents = document.querySelectorAll('.qr-kermesse-tab-content');

    tabButtons.forEach(button => {
        button.addEventListener('click', function() {
            const tabId = this.getAttribute('data-tab');

            // Désactiver tous les tabs
            tabButtons.forEach(btn => {
                btn.classList.remove('active');
                btn.style.borderBottomColor = 'transparent';
                btn.style.color = 'var(--qr-text-light)';
            });

            // Activer le tab cliqué
            this.classList.add('active');
            this.style.borderBottomColor = 'var(--qr-primary)';
            this.style.color = 'var(--qr-primary)';

            // Afficher le contenu correspondant
            tabContents.forEach(content => {
                content.classList.remove('active');
                content.style.display = 'none';
            });

            const activeContent = document.getElementById(tabId);
            if (activeContent) {
                activeContent.classList.add('active');
                activeContent.style.display = 'block';
            }
        });
    });

    // Toggle SMTP settings
    const smtpEnabled = document.getElementById('smtp_enabled');
    const smtpSettings = document.getElementById('smtp-settings');

    if (smtpEnabled && smtpSettings) {
        smtpEnabled.addEventListener('change', function() {
            smtpSettings.style.display = this.checked ? '' : 'none';
        });
    }
});
</script>

<style>
.qr-kermesse-tab-content {
    display: none;
}
.qr-kermesse-tab-content.active {
    display: block;
}
</style>

<?php
/**
 * Template pour la configuration des emails
 * 
 * @package QR_Kermesse
 * @version 3.0.0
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

<div class="wrap">
    <h1>🔧 Configuration Email</h1>
    
    <?php if ($message): ?>
        <div class="notice notice-<?php echo esc_attr($message_type); ?> is-dismissible">
            <p><?php echo esc_html($message); ?></p>
        </div>
    <?php endif; ?>
    
    <div class="qr-kermesse-email-config">
        <!-- Statistiques rapides -->
        <?php if ($email_stats): ?>
            <div class="email-stats-summary">
                <h2>📊 Statistiques des 30 derniers jours</h2>
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-number"><?php echo number_format($email_stats->total_emails); ?></div>
                        <div class="stat-label">Emails envoyés</div>
                    </div>
                    <div class="stat-card success">
                        <div class="stat-number"><?php echo number_format($email_stats->sent); ?></div>
                        <div class="stat-label">Succès</div>
                    </div>
                    <div class="stat-card error">
                        <div class="stat-number"><?php echo number_format($email_stats->failed); ?></div>
                        <div class="stat-label">Échecs</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo number_format($email_stats->avg_attempts, 1); ?></div>
                        <div class="stat-label">Tentatives moyennes</div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <div class="email-config-tabs">
            <nav class="nav-tab-wrapper">
                <a href="#smtp-config" class="nav-tab nav-tab-active">⚙️ Configuration SMTP</a>
                <a href="#email-templates" class="nav-tab">📧 Templates</a>
                <a href="#email-test" class="nav-tab">🧪 Test</a>
                <a href="#email-logs" class="nav-tab">📝 Logs</a>
            </nav>
            
            <!-- Onglet Configuration SMTP -->
            <div id="smtp-config" class="tab-content active">
                <div class="card">
                    <h2>Configuration du serveur SMTP</h2>
                    
                    <form method="post" action="<?php echo admin_url('admin.php'); ?>">
                        <input type="hidden" name="page" value="qr-kermesse-email-config">
                        <input type="hidden" name="action" value="save_smtp">
                        <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('qr_kermesse_admin'); ?>">
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="smtp_enabled">Activer SMTP</label>
                                </th>
                                <td>
                                    <label class="switch">
                                        <input type="checkbox" id="smtp_enabled" name="smtp_enabled" <?php checked($smtp_config['enabled']); ?>>
                                        <span class="slider"></span>
                                    </label>
                                    <p class="description">Si désactivé, utilise la configuration mail par défaut de WordPress</p>
                                </td>
                            </tr>
                        </table>
                        </div>

                        <!-- Expéditeur : indépendant du SMTP (appliqué aussi en mail par défaut de WordPress) -->
                        <h3>📨 Expéditeur des emails</h3>
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="from_email">Email expéditeur</label>
                                </th>
                                <td>
                                    <input type="email" id="from_email" name="from_email" value="<?php echo esc_attr($smtp_config['from_email']); ?>" class="regular-text">
                                    <p class="description">Laissez vide pour utiliser l'email par défaut de WordPress</p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">
                                    <label for="from_name">Nom expéditeur</label>
                                </th>
                                <td>
                                    <input type="text" id="from_name" name="from_name" value="<?php echo esc_attr($smtp_config['from_name']); ?>" class="regular-text">
                                    <p class="description">Appliqué même sans SMTP — laissez vide pour utiliser le titre du site</p>
                                </td>
                            </tr>
                        </table>

                        <div id="smtp-settings" style="<?php echo $smtp_config['enabled'] ? '' : 'display: none;'; ?>">
                            <h3>🌐 Paramètres du serveur</h3>
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="smtp_host">Serveur SMTP <span class="required">*</span></label>
                                    </th>
                                    <td>
                                        <input type="text" id="smtp_host" name="smtp_host" value="<?php echo esc_attr($smtp_config['host']); ?>" class="regular-text" required>
                                        <p class="description">Ex: smtp.gmail.com, smtp-mail.outlook.com, ssl0.ovh.net</p>
                                    </td>
                                </tr>
                                
                                <tr>
                                    <th scope="row">
                                        <label for="smtp_port">Port</label>
                                    </th>
                                    <td>
                                        <select id="smtp_port" name="smtp_port">
                                            <option value="587" <?php selected($smtp_config['port'], 587); ?>>587 (TLS)</option>
                                            <option value="465" <?php selected($smtp_config['port'], 465); ?>>465 (SSL)</option>
                                            <option value="25" <?php selected($smtp_config['port'], 25); ?>>25 (Non sécurisé)</option>
                                            <option value="2525" <?php selected($smtp_config['port'], 2525); ?>>2525 (Alternative)</option>
                                        </select>
                                    </td>
                                </tr>
                                
                                <tr>
                                    <th scope="row">
                                        <label for="smtp_encryption">Chiffrement</label>
                                    </th>
                                    <td>
                                        <select id="smtp_encryption" name="smtp_encryption">
                                            <option value="tls" <?php selected($smtp_config['encryption'], 'tls'); ?>>TLS (Recommandé)</option>
                                            <option value="ssl" <?php selected($smtp_config['encryption'], 'ssl'); ?>>SSL</option>
                                            <option value="none" <?php selected($smtp_config['encryption'], 'none'); ?>>Aucun</option>
                                        </select>
                                    </td>
                                </tr>
                            </table>
                            
                            <h3>🔐 Authentification</h3>
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="smtp_auth">Utiliser l'authentification</label>
                                    </th>
                                    <td>
                                        <label class="switch">
                                            <input type="checkbox" id="smtp_auth" name="smtp_auth" <?php checked($smtp_config['auth']); ?>>
                                            <span class="slider"></span>
                                        </label>
                                    </td>
                                </tr>
                                
                                <tr class="smtp-auth-field">
                                    <th scope="row">
                                        <label for="smtp_username">Nom d'utilisateur</label>
                                    </th>
                                    <td>
                                        <input type="text" id="smtp_username" name="smtp_username" value="<?php echo esc_attr($smtp_config['username']); ?>" class="regular-text" autocomplete="username">
                                    </td>
                                </tr>
                                
                                <tr class="smtp-auth-field">
                                    <th scope="row">
                                        <label for="smtp_password">Mot de passe</label>
                                    </th>
                                    <td>
                                        <input type="password" id="smtp_password" name="smtp_password" value="<?php echo esc_attr($smtp_config['password']); ?>" class="regular-text" autocomplete="current-password">
                                        <p class="description">⚠️ Pour Gmail, utilisez un mot de passe d'application</p>
                                    </td>
                                </tr>
                            </table>
                            
                            <h3>⚡ Paramètres avancés</h3>
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="smtp_timeout">Timeout (secondes)</label>
                                    </th>
                                    <td>
                                        <input type="number" id="smtp_timeout" name="smtp_timeout" value="<?php echo esc_attr($smtp_config['timeout']); ?>" min="5" max="120" class="small-text">
                                    </td>
                                </tr>
                                
                                <tr>
                                    <th scope="row">
                                        <label for="retry_attempts">Tentatives de retry</label>
                                    </th>
                                    <td>
                                        <input type="number" id="retry_attempts" name="retry_attempts" value="<?php echo esc_attr($smtp_config['retry_attempts']); ?>" min="1" max="10" class="small-text">
                                    </td>
                                </tr>
                                
                                <tr>
                                    <th scope="row">
                                        <label for="retry_delay">Délai entre tentatives (secondes)</label>
                                    </th>
                                    <td>
                                        <input type="number" id="retry_delay" name="retry_delay" value="<?php echo esc_attr($smtp_config['retry_delay']); ?>" min="1" max="60" class="small-text">
                                    </td>
                                </tr>
                            </table>
                        </div>
                        
                        <p class="submit">
                            <input type="submit" name="submit" class="button-primary" value="💾 Sauvegarder la configuration">
                        </p>
                    </form>
                    
                    <!-- Configurations prédéfinies -->
                    <div class="smtp-presets">
                        <h3>⚡ Configurations rapides</h3>
                        <div class="preset-buttons">
                            <button type="button" class="button preset-btn" data-preset="gmail">
                                📧 Gmail
                            </button>
                            <button type="button" class="button preset-btn" data-preset="outlook">
                                📨 Outlook
                            </button>
                            <button type="button" class="button preset-btn" data-preset="ovh">
                                🌐 OVH
                            </button>
                            <button type="button" class="button preset-btn" data-preset="custom">
                                ⚙️ Personnalisé
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Onglet Templates -->
            <div id="email-templates" class="tab-content">
                <div class="card">
                    <h2>Templates d'emails</h2>
                    
                    <?php 
                    $templates = $email_handler->get_email_templates();
                    foreach ($templates as $key => $template): 
                    ?>
                        <div class="template-preview">
                            <h3><?php echo esc_html($template['name']); ?></h3>
                            <p><?php echo esc_html($template['description']); ?></p>
                            
                            <?php if ($key === 'default'): ?>
                                <div class="template-actions">
                                    <span class="template-status">✅ Actuel</span>
                                </div>
                            <?php else: ?>
                                <div class="template-actions">
                                    <button type="button" class="button" onclick="previewTemplate('<?php echo esc_attr($key); ?>')">👁️ Aperçu</button>
                                    <button type="button" class="button button-primary" onclick="selectTemplate('<?php echo esc_attr($key); ?>')">✅ Utiliser</button>
                                </div>
                            <?php endif; ?>
                        </div>                    <?php endforeach; ?>
                    
                    <!-- Section Test QR Codes Gmail -->
                    <div style="margin-top: 40px; padding-top: 30px; border-top: 2px solid #e5e5e5;">
                        <h3>🧪 Test QR Codes Gmail</h3>
                        <div class="gmail-test-section" style="background: #f0f8ff; padding: 20px; border-radius: 8px; border: 1px solid #b3d9ff;">
                            <p><strong>📧 Testez la compatibilité Gmail :</strong></p>
                            <p>Gmail a des restrictions spéciales sur les images. Utilisez ces tests pour vérifier que vos QR codes s'affichent correctement.</p>
                            
                            <div style="margin: 20px 0;">
                                <h4>🎯 Options de test :</h4>
                                
                                <div style="margin: 15px 0;">
                                    <label>
                                        <input type="radio" name="gmail_test_type" value="gmail_optimized" checked>
                                        <strong>Template Gmail Optimisé</strong> - QR codes en URL + fallback texte
                                    </label>
                                </div>
                                
                                <div style="margin: 15px 0;">
                                    <label>
                                        <input type="radio" name="gmail_test_type" value="default">
                                        <strong>Template Standard</strong> - Pour comparaison
                                    </label>
                                </div>
                            </div>
                            
                            <div style="margin: 20px 0;">
                                <input type="email" id="gmail_test_email" placeholder="Votre adresse Gmail" value="<?php echo esc_attr(get_option('admin_email')); ?>" style="width: 300px; margin-right: 10px;">
                                <button type="button" id="test-gmail-qr" class="button button-primary">
                                    📧 Tester QR sur Gmail
                                </button>
                            </div>
                            
                            <div style="font-size: 13px; color: #666;">
                                <p>💡 <strong>Instructions :</strong></p>
                                <ul>
                                    <li>✅ Utilisez votre vraie adresse Gmail pour un test réel</li>
                                    <li>📱 Vérifiez sur ordinateur ET mobile Gmail</li>
                                    <li>🔄 Testez avec les deux templates pour voir la différence</li>
                                    <li>🎯 Le QR code doit être visible + code texte en backup</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
              <!-- Onglet Test -->
            <div id="email-test" class="tab-content">
                <div class="card">
                    <h2>Test de configuration</h2>
                    
                    <!-- Version AJAX pour éviter les pages blanches -->
                    <div id="test-email-form">
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="test_email">Email de test</label>
                                </th>
                                <td>
                                    <input type="email" id="test_email" name="test_email" value="<?php echo esc_attr(get_option('admin_email')); ?>" class="regular-text" required>
                                    <p class="description">Un email de test sera envoyé à cette adresse</p>
                                </td>
                            </tr>
                        </table>
                        
                        <p class="submit">
                            <button type="button" id="send-test-email" class="button-primary">🧪 Envoyer un email de test</button>
                            <span id="test-loading" style="display: none;">
                                <span class="spinner is-active" style="float: none; margin: 0 10px;"></span>
                                Envoi en cours...
                            </span>
                        </p>
                    </div>
                    
                    <!-- Résultat du test -->
                    <div id="test-result" style="display: none; margin-top: 20px;"></div>
                    
                    <!-- Fallback: formulaire classique -->
                    <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd;">
                        <h3>🔄 Méthode alternative (si AJAX ne fonctionne pas)</h3>
                        <form method="post" action="<?php echo admin_url('admin.php'); ?>">
                            <input type="hidden" name="page" value="qr-kermesse-email-config">
                            <input type="hidden" name="action" value="test_smtp">
                            <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('qr_kermesse_admin'); ?>">
                            
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="test_email_fallback">Email de test</label>
                                    </th>
                                    <td>
                                        <input type="email" id="test_email_fallback" name="test_email" value="<?php echo esc_attr(get_option('admin_email')); ?>" class="regular-text" required>
                                    </td>
                                </tr>
                            </table>
                            
                            <p class="submit">
                                <input type="submit" name="submit" class="button" value="📤 Test par formulaire classique">
                            </p>
                        </form>
                    </div>
                    
                    <div class="test-info">
                        <h3>ℹ️ Informations de test</h3>
                        <ul>
                            <li>✅ Le test vérifie la configuration email (SMTP ou WordPress par défaut)</li>
                            <li>📧 Un email de confirmation sera envoyé</li>
                            <li>🔍 Les erreurs seront affichées clairement</li>
                            <li>📊 Le résultat sera enregistré dans les logs</li>
                            <li>⚙️ Fonctionne même sans configuration SMTP (utilise WordPress par défaut)</li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <!-- Onglet Logs -->
            <div id="email-logs" class="tab-content">
                <div class="card">
                    <h2>Logs des emails récents</h2>
                    
                    <?php
                    if ($database) {
                        $recent_logs = $database->get_results(
                            "SELECT * FROM {$database->get_table_name('email_logs')} 
                             ORDER BY sent_at DESC 
                             LIMIT 50"
                        );
                        
                        if ($recent_logs): ?>
                            <div class="logs-table-container">
                                <table class="wp-list-table widefat fixed striped">
                                    <thead>
                                        <tr>
                                            <th>Date/Heure</th>
                                            <th>Destinataire</th>
                                            <th>Sujet</th>
                                            <th>Type</th>
                                            <th>Statut</th>
                                            <th>Tentatives</th>
                                            <th>Erreur</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_logs as $log): ?>
                                            <tr>
                                                <td><?php echo esc_html(date('d/m/Y H:i:s', strtotime($log->sent_at))); ?></td>
                                                <td><?php echo esc_html($log->recipient); ?></td>
                                                <td><?php echo esc_html(wp_trim_words($log->subject, 8)); ?></td>
                                                <td>
                                                    <span class="email-type-badge <?php echo esc_attr($log->email_type); ?>">
                                                        <?php echo esc_html($log->email_type); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="status-badge <?php echo esc_attr($log->status); ?>">
                                                        <?php 
                                                        $status_icons = [
                                                            'success' => '✅',
                                                            'sent' => '✅',
                                                            'failed' => '❌',
                                                            'pending' => '⏳'
                                                        ];
                                                        echo ($status_icons[$log->status] ?? '❓') . ' ' . esc_html($log->status);
                                                        ?>
                                                    </span>
                                                </td>
                                                <td><?php echo esc_html($log->attempt_number); ?></td>
                                                <td>
                                                    <?php if ($log->error_message): ?>
                                                        <span class="error-message" title="<?php echo esc_attr($log->error_message); ?>">
                                                            <?php echo esc_html(wp_trim_words($log->error_message, 10)); ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="no-error">-</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="no-logs">
                                <p>📭 Aucun log d'email trouvé.</p>
                            </div>
                        <?php endif;
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.qr-kermesse-email-config {
    max-width: 1200px;
}

.email-stats-summary {
    margin-bottom: 30px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-top: 15px;
}

.stat-card {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.stat-card.success {
    border-left: 4px solid #46b450;
}

.stat-card.error {
    border-left: 4px solid #dc3232;
}

.stat-number {
    font-size: 32px;
    font-weight: bold;
    color: #333;
    line-height: 1;
}

.stat-label {
    font-size: 14px;
    color: #666;
    margin-top: 8px;
}

.email-config-tabs .nav-tab-wrapper {
    border-bottom: 1px solid #ccc;
    margin-bottom: 20px;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

.switch {
    position: relative;
    display: inline-block;
    width: 60px;
    height: 34px;
}

.switch input {
    opacity: 0;
    width: 0;
    height: 0;
}

.slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: #ccc;
    transition: .4s;
    border-radius: 34px;
}

.slider:before {
    position: absolute;
    content: "";
    height: 26px;
    width: 26px;
    left: 4px;
    bottom: 4px;
    background-color: white;
    transition: .4s;
    border-radius: 50%;
}

input:checked + .slider {
    background-color: #2196F3;
}

input:checked + .slider:before {
    transform: translateX(26px);
}

.smtp-presets {
    margin-top: 30px;
    padding-top: 20px;
    border-top: 1px solid #ddd;
}

.preset-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.preset-btn {
    min-width: 120px;
}

.template-preview {
    border: 1px solid #ddd;
    border-radius: 5px;
    padding: 15px;
    margin-bottom: 15px;
}

.template-actions {
    margin-top: 10px;
}

.template-status {
    color: #46b450;
    font-weight: bold;
}

.logs-table-container {
    max-height: 600px;
    overflow-y: auto;
}

.email-type-badge,
.status-badge {
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: bold;
}

.status-badge.success,
.status-badge.sent {
    background: #d4edda;
    color: #155724;
}

.status-badge.failed {
    background: #f8d7da;
    color: #721c24;
}

.status-badge.pending {
    background: #fff3cd;
    color: #856404;
}

.error-message {
    color: #dc3232;
    cursor: help;
}

.no-error {
    color: #666;
}

.required {
    color: #dc3232;
}

.test-info ul {
    background: #f0f8ff;
    border-left: 4px solid #2196F3;
    padding: 15px 20px;
    margin: 20px 0;
}

/* Résultat du test d'email */
#test-result .notice {
    margin: 0;
    padding: 15px;
    border-radius: 6px;
}

#test-loading {
    color: #0073aa;
    font-weight: 500;
}

.spinner {
    background: url('data:image/gif;base64,R0lGODlhEAAQAPQAAP///wAAAPDw8IqKiuDg4EZGRnp6egAAAFhYWCQkJKysrL6+vhQUFJycnAQEBDY2NmhoaAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACH/C05FVFNDQVBFMi4wAwEAAAAh/hpDcmVhdGVkIHdpdGggYWpheGxvYWQuaW5mbwAh+QQJCgAAACwAAAAAEAAQAAAFdyAgAgIJIeWoAkRCCMdBkKtIHIngyMKsErPBYbADpkSCwhDmQCHwIiAlkAAAGhiGPAADKQcCAAGGAQEsIhiEAQAFBAEAAQADAAEJAAAHAAAGJGQAAQAGRwEAAQAHDBAGBQAAAQAGAAIGJGQAAQAGRwEABQ0GBQAAAAAAAAASAAMAAAgCAAYAAhMFBQAh+QQJCgAAACwAAAAAEAAQAAAFeCAgAgFBIWdKBQcSBwcJFCQlJjgmJzMoOBEpOz0wOzouJC8lLScAAUc8GhAECQcFAAEAAQAGBwYGBQMBAQAKAAYAAAMBYgMIAQAAAQAIBQMIBQMDAAAGUhAAAQAGUhAGBggAAQAHUhAGiBAJQQcGAAMJAhALBhQkUhAAIfkECQoAAAAsAAAAABAAEAAABXggIAICRRclJTgmJzMpOhEpODU2OTYnKCglJCQlIiQlJS0mJC8mJy8nJSkmJTgpJiwlKCUlJy0nJysAAhcREAcCAAQGEAMAAQMGAAIGJGQAAQAGUhAGBgcDAQsGAA0DAAAIAQIAAQAGJGQAAQAGUhAGbYIGAAACdgAAAhAGAAIGBQEAAhAGAAABAAAGBAMGBQAAAAASAAYAAhMFBQAh+QQJCgAAACwAAAAAEAAQAAAFeCAgAgFBIWdKJTgmJzMpOhEpOTk7OzkwOzEqJCklJiYlJjcnJSkmJTgpJiwlKCUlJy0nJysAAhcREAcCAAQGEAMAAQMGAAIGJGQAAQAGRwEAAQAHDBAGBQ0AAAEAAQAGAAIGJGQAAQAGRwEGAQoDAAAGBAMGBQAAACwAAAAIAAcAAwcBAAMNAAECAAUJAAATBQUAOw==') no-repeat;
    display: inline-block;
    width: 16px;
    height: 16px;
    vertical-align: middle;
}

.no-logs p {
    text-align: center;
    color: #666;
    font-style: italic;
    padding: 40px;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Gestion des onglets
    $('.nav-tab').on('click', function(e) {
        e.preventDefault();
        
        $('.nav-tab').removeClass('nav-tab-active');
        $(this).addClass('nav-tab-active');
        
        $('.tab-content').removeClass('active');
        $($(this).attr('href')).addClass('active');
    });
    
    // Afficher/masquer les paramètres SMTP
    $('#smtp_enabled').on('change', function() {
        if ($(this).is(':checked')) {
            $('#smtp-settings').slideDown();
        } else {
            $('#smtp-settings').slideUp();
        }
    });
    
    // Afficher/masquer les champs d'authentification
    $('#smtp_auth').on('change', function() {
        if ($(this).is(':checked')) {
            $('.smtp-auth-field').show();
        } else {
            $('.smtp-auth-field').hide();
        }
    }).trigger('change');
    
    // Test d'email via AJAX
    $('#send-test-email').on('click', function(e) {
        e.preventDefault();
        
        var testEmail = $('#test_email').val();
        if (!testEmail || !isValidEmail(testEmail)) {
            showTestResult(false, 'Veuillez saisir une adresse email valide.');
            return;
        }
        
        // Afficher le loading
        $('#test-loading').show();
        $('#send-test-email').prop('disabled', true);
        $('#test-result').hide();
        
        // Envoyer la requête AJAX
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'qr_kermesse_test_email',
                test_email: testEmail,
                nonce: '<?php echo wp_create_nonce('qr_kermesse_admin'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    showTestResult(true, response.data.message);
                } else {
                    showTestResult(false, response.data || 'Erreur inconnue');
                }
            },
            error: function(xhr, status, error) {
                showTestResult(false, 'Erreur AJAX: ' + error + ' (Utilisez la méthode alternative ci-dessous)');
            },
            complete: function() {
                $('#test-loading').hide();
                $('#send-test-email').prop('disabled', false);
            }
        });
    });
    
    // Afficher le résultat du test
    function showTestResult(success, message) {
        var resultDiv = $('#test-result');
        var cssClass = success ? 'notice-success' : 'notice-error';
        var icon = success ? '✅' : '❌';
        
        resultDiv.html(
            '<div class="notice ' + cssClass + '"><p>' +
            '<strong>' + icon + ' Résultat du test :</strong><br>' +
            message +
            '</p></div>'
        ).show();
    }
      // Validation email
    function isValidEmail(email) {
        var regex = /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;
        return regex.test(email);
    }
    
    // Test QR codes Gmail
    $('#test-gmail-qr').on('click', function(e) {
        e.preventDefault();
        
        var testEmail = $('#gmail_test_email').val();
        var testType = $('input[name="gmail_test_type"]:checked').val();
        
        if (!testEmail || !isValidEmail(testEmail)) {
            alert('Veuillez saisir une adresse email Gmail valide.');
            return;
        }
        
        // Vérifier que c'est bien Gmail
        if (!testEmail.includes('@gmail.com')) {
            if (!confirm('Cette adresse ne semble pas être Gmail. Continuer quand même ?')) {
                return;
            }
        }
        
        // Afficher le loading
        var $button = $(this);
        var originalText = $button.text();
        $button.text('📧 Envoi en cours...').prop('disabled', true);
        
        // Envoyer la requête AJAX
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'qr_kermesse_test_gmail_qr',
                test_email: testEmail,
                template_type: testType,
                nonce: '<?php echo wp_create_nonce('qr_kermesse_admin'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    alert('✅ Email de test Gmail envoyé !\n\n' + response.data.message + 
                          '\n\n📧 Vérifiez votre boîte Gmail (et les spams) dans quelques minutes.');
                } else {
                    alert('❌ Erreur : ' + response.data);
                }
            },
            error: function(xhr, status, error) {
                alert('❌ Erreur de connexion : ' + error);
            },
            complete: function() {
                $button.text(originalText).prop('disabled', false);
            }
        });
    });
    
    // Configurations prédéfinies
    $('.preset-btn').on('click', function() {
        const preset = $(this).data('preset');
        
        switch(preset) {
            case 'gmail':
                $('#smtp_host').val('smtp.gmail.com');
                $('#smtp_port').val('587');
                $('#smtp_encryption').val('tls');
                $('#smtp_auth').prop('checked', true).trigger('change');
                break;
                
            case 'outlook':
                $('#smtp_host').val('smtp-mail.outlook.com');
                $('#smtp_port').val('587');
                $('#smtp_encryption').val('tls');
                $('#smtp_auth').prop('checked', true).trigger('change');
                break;
                
            case 'ovh':
                $('#smtp_host').val('ssl0.ovh.net');
                $('#smtp_port').val('587');
                $('#smtp_encryption').val('tls');
                $('#smtp_auth').prop('checked', true).trigger('change');
                break;
                
            case 'custom':
                // Réinitialiser les champs
                $('#smtp_host').val('');
                $('#smtp_port').val('587');
                $('#smtp_encryption').val('tls');
                break;
        }
        
        // Activer SMTP si ce n'est pas déjà fait
        $('#smtp_enabled').prop('checked', true).trigger('change');
    });
});

function previewTemplate(templateKey) {
    // TODO: Implémenter la prévisualisation des templates
    alert('Prévisualisation du template : ' + templateKey);
}

function selectTemplate(templateKey) {
    // TODO: Implémenter la sélection de template
    alert('Template sélectionné : ' + templateKey);
}
</script>

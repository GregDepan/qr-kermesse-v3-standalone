<?php
/**
 * Page de diagnostic QR Codes
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

// Charger les helpers
require_once QR_KERMESSE_PATH . 'templates/admin-helpers.php';

qr_kermesse_admin_header(
    'Diagnostic QR Codes', 
    'dashicons-admin-tools', 
    [
        ['url' => admin_url('admin.php?page=qr-kermesse-email-config'), 'text' => '← Retour à la config email']
    ]
);

// Test de création d'un QR code
$test_results = [];
$qr_dir_path = '';
$qr_dir_url = '';

if (class_exists('QR_Kermesse_Email')) {
    $email_handler = QR_Kermesse_Email::get_instance();
    
    // Vérification du dossier uploads
    $upload_dir = wp_upload_dir();
    $qr_dir_path = $upload_dir['basedir'] . '/qr-codes/';
    $qr_dir_url = $upload_dir['baseurl'] . '/qr-codes/';
    
    $test_results['folder_exists'] = file_exists($qr_dir_path);
    $test_results['folder_writable'] = is_writable($upload_dir['basedir']);
    $test_results['htaccess_exists'] = file_exists($qr_dir_path . '.htaccess');
    
    // Test de création de QR code
    if (isset($_POST['test_qr_generation'])) {
        $test_code = 'TEST-' . date('YmdHis');
        
        try {
            // Créer le QR code de test
            $qr_url = 'https://api.qrserver.com/v1/create-qr-code/?' . http_build_query([
                'size' => '200x200',
                'data' => $test_code,
                'format' => 'png',
                'margin' => 10,
                'qzone' => 1
            ]);
            
            $qr_data = wp_remote_get($qr_url, ['timeout' => 10]);
            
            if (!is_wp_error($qr_data) && wp_remote_retrieve_response_code($qr_data) === 200) {
                $test_results['api_accessible'] = true;
                $test_results['test_qr_code'] = $test_code;
                $test_results['test_qr_url'] = $qr_url;
                
                // Essayer de sauvegarder
                if (!file_exists($qr_dir_path)) {
                    wp_mkdir_p($qr_dir_path);
                }
                
                $image_data = wp_remote_retrieve_body($qr_data);
                $filename = 'test_qr_' . md5($test_code) . '.png';
                $file_path = $qr_dir_path . $filename;
                $file_url = $qr_dir_url . $filename;
                
                $saved = file_put_contents($file_path, $image_data);
                $test_results['file_saved'] = ($saved !== false);
                $test_results['saved_file_path'] = $file_path;
                $test_results['saved_file_url'] = $file_url;
                $test_results['file_accessible'] = false;
                
                // Tester l'accessibilité du fichier
                if ($saved) {
                    $check_response = wp_remote_get($file_url, ['timeout' => 5]);
                    $test_results['file_accessible'] = !is_wp_error($check_response) && wp_remote_retrieve_response_code($check_response) === 200;
                }
            } else {
                $test_results['api_accessible'] = false;
                $test_results['api_error'] = is_wp_error($qr_data) ? $qr_data->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($qr_data);
            }
        } catch (Exception $e) {
            $test_results['exception'] = $e->getMessage();
        }
    }
}

?>

<div class="qr-kermesse-card">
    <div class="qr-kermesse-card-header">
        <h3>🔍 Diagnostic du Système QR Codes</h3>
    </div>
    
    <div style="padding: 20px;">
        
        <!-- État du système -->
        <h4>📋 État du Système</h4>
        <table class="form-table">
            <tr>
                <th>Classe Email disponible</th>
                <td>
                    <?php if (class_exists('QR_Kermesse_Email')): ?>
                        <span style="color: green;">✅ Disponible</span>
                    <?php else: ?>
                        <span style="color: red;">❌ Non disponible</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th>Dossier uploads accessible</th>
                <td>
                    <?php 
                    $upload_dir = wp_upload_dir();
                    if (is_writable($upload_dir['basedir'])): 
                    ?>
                        <span style="color: green;">✅ Accessible en écriture</span><br>
                        <small><?php echo esc_html($upload_dir['basedir']); ?></small>
                    <?php else: ?>
                        <span style="color: red;">❌ Non accessible en écriture</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th>Dossier qr-codes</th>
                <td>
                    <?php if (!empty($qr_dir_path)): ?>
                        <?php if (file_exists($qr_dir_path)): ?>
                            <span style="color: green;">✅ Existe</span><br>
                            <small><?php echo esc_html($qr_dir_path); ?></small>
                        <?php else: ?>
                            <span style="color: orange;">⚠️ N'existe pas encore (sera créé automatiquement)</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span style="color: red;">❌ Impossible à déterminer</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th>API QR Server accessible</th>
                <td>
                    <?php
                    $api_test = wp_remote_get('https://api.qrserver.com/v1/create-qr-code/?size=50x50&data=test', ['timeout' => 5]);
                    if (!is_wp_error($api_test) && wp_remote_retrieve_response_code($api_test) === 200):
                    ?>
                        <span style="color: green;">✅ Accessible</span>
                    <?php else: ?>
                        <span style="color: red;">❌ Non accessible</span>
                        <?php if (is_wp_error($api_test)): ?>
                            <br><small>Erreur: <?php echo esc_html($api_test->get_error_message()); ?></small>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
        
        <!-- Test de génération -->
        <h4>🧪 Test de Génération QR Code</h4>
        
        <form method="post">
            <p>
                <button type="submit" name="test_qr_generation" class="button button-primary">
                    🔄 Tester la génération d'un QR code
                </button>
            </p>
        </form>
        
        <?php if (!empty($test_results)): ?>
            <h5>📊 Résultats du Test</h5>
            <table class="form-table">
                <?php foreach ($test_results as $key => $value): ?>
                    <tr>
                        <th><?php 
                            $labels = [
                                'folder_exists' => 'Dossier existe',
                                'folder_writable' => 'Dossier accessible en écriture',
                                'htaccess_exists' => 'Fichier .htaccess créé',
                                'api_accessible' => 'API accessible',
                                'file_saved' => 'Fichier sauvegardé',
                                'file_accessible' => 'Fichier accessible via URL',
                                'test_qr_code' => 'Code de test généré',
                                'test_qr_url' => 'URL de l\'API',
                                'saved_file_url' => 'URL du fichier sauvegardé',
                                'api_error' => 'Erreur API',
                                'exception' => 'Exception'
                            ];
                            echo esc_html($labels[$key] ?? $key);
                        ?></th>
                        <td>
                            <?php if (is_bool($value)): ?>
                                <?php if ($value): ?>
                                    <span style="color: green;">✅ Oui</span>
                                <?php else: ?>
                                    <span style="color: red;">❌ Non</span>
                                <?php endif; ?>
                            <?php elseif ($key === 'test_qr_url' || $key === 'saved_file_url'): ?>
                                <a href="<?php echo esc_url($value); ?>" target="_blank"><?php echo esc_html($value); ?></a>
                            <?php else: ?>
                                <code><?php echo esc_html($value); ?></code>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
            
            <?php if (isset($test_results['saved_file_url']) && $test_results['file_accessible']): ?>
                <h5>🖼️ QR Code de Test Généré</h5>
                <div style="text-align: center; padding: 20px; background: #f9f9f9; border-radius: 8px;">
                    <img src="<?php echo esc_url($test_results['saved_file_url']); ?>" alt="QR Code de test" style="max-width: 200px; border: 2px solid #ddd; border-radius: 8px;" />
                    <p><strong>Code:</strong> <?php echo esc_html($test_results['test_qr_code']); ?></p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <!-- Recommandations -->
        <h4>💡 Recommandations</h4>
        <div style="background: #e8f4f8; padding: 15px; border-radius: 8px; border-left: 4px solid #00a0d2;">
            <h5>Pour Gmail :</h5>
            <ul>
                <li>✅ Utilisez le template "Gmail Optimisé" dans la configuration email</li>
                <li>✅ Les QR codes sont maintenant sauvegardés comme fichiers accessibles via URL</li>
                <li>✅ Un code texte de fallback est toujours inclus</li>
                <li>✅ Le système nettoie automatiquement les anciens QR codes</li>
            </ul>
            
            <h5>Compatibilité :</h5>
            <ul>
                <li><strong>Gmail :</strong> QR codes en images + fallback texte</li>
                <li><strong>Outlook :</strong> Supporte tous les formats</li>
                <li><strong>Apple Mail :</strong> Excellente compatibilité</li>
                <li><strong>Mobile :</strong> Responsive design</li>
            </ul>
        </div>
        
        <?php if (!empty($qr_dir_path) && file_exists($qr_dir_path)): ?>
            <h4>📁 Fichiers QR Codes Existants</h4>
            <?php
            $qr_files = glob($qr_dir_path . 'qr_*.png');
            if (!empty($qr_files)):
            ?>
                <p>Nombre de QR codes sauvegardés : <strong><?php echo count($qr_files); ?></strong></p>
                <p><small>Le nettoyage automatique supprime les fichiers de plus de 30 jours.</small></p>
            <?php else: ?>
                <p>Aucun QR code sauvegardé pour le moment.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

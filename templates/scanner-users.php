<?php
/**
 * Template pour la gestion des utilisateurs Scanner
 */

if (!defined('ABSPATH')) {
    exit;
}

// Charger les helpers
require_once QR_KERMESSE_PATH . 'templates/admin-helpers.php';

// Traitement des actions
if (isset($_POST['create_scanner_user']) && wp_verify_nonce($_POST['qr_kermesse_nonce'], 'qr_kermesse_scanner_users')) {
    $username = sanitize_user($_POST['username']);
    $email = sanitize_email($_POST['email']);
    $password = $_POST['password'];
    $display_name = sanitize_text_field($_POST['display_name']);
    
    if (!username_exists($username) && !email_exists($email)) {
        $user_id = wp_create_user($username, $password, $email);
        
        if (!is_wp_error($user_id)) {
            // Assigner le rôle scanner
            $user = new WP_User($user_id);
            $user->set_role('qr_scanner');
            
            // Mettre à jour le nom d'affichage
            wp_update_user([
                'ID' => $user_id,
                'display_name' => $display_name
            ]);
            
            echo '<div class="notice notice-success"><p>Utilisateur scanner créé avec succès !</p></div>';
        } else {
            echo '<div class="notice notice-error"><p>Erreur lors de la création : ' . $user_id->get_error_message() . '</p></div>';
        }
    } else {
        echo '<div class="notice notice-error"><p>Nom d\'utilisateur ou email déjà existant.</p></div>';
    }
}

// Récupérer les utilisateurs avec le rôle scanner
$scanner_users = get_users([
    'role' => 'qr_scanner',
    'orderby' => 'display_name'
]);

qr_kermesse_admin_header('Utilisateurs Scanner', 'dashicons-admin-users', [
    ['url' => admin_url('admin.php?page=qr-kermesse'), 'text' => '← Retour au tableau de bord']
]);
?>

<div class="qr-kermesse-card">
    <div class="qr-kermesse-card-header">
        <h3><i class="dashicons dashicons-info"></i> À propos du rôle Scanner</h3>
    </div>
    
    <div class="qr-kermesse-info-section">
        <div class="info-grid">
            <div class="info-card">
                <h4><i class="dashicons dashicons-admin-users"></i> Rôle Scanner</h4>
                <p>Les utilisateurs avec le rôle <strong>Scanner</strong> peuvent :</p>
                <ul>
                    <li>✅ Accéder à la page de scan dédiée : <code>/scanner</code></li>
                    <li>✅ Scanner les QR codes avec caméra ou saisie manuelle</li>
                    <li>✅ Voir les statistiques de scan en temps réel</li>
                    <li>❌ Ne peuvent PAS accéder à l'administration WordPress</li>
                </ul>
            </div>
            
            <div class="info-card">
                <h4><i class="dashicons dashicons-smartphone"></i> Page Scanner</h4>
                <p>Interface dédiée optimisée pour :</p>
                <ul>
                    <li>📱 Mobiles et tablettes</li>
                    <li>📷 Scanner avec caméra</li>
                    <li>⌨️ Saisie manuelle de codes</li>
                    <li>📊 Statistiques instantanées</li>
                </ul>
                <p><strong>URL d'accès :</strong> <a href="<?php echo site_url('/scanner'); ?>" target="_blank"><?php echo site_url('/scanner'); ?></a></p>
            </div>
        </div>
    </div>
</div>

<!-- Formulaire de création -->
<div class="qr-kermesse-card">
    <div class="qr-kermesse-card-header">
        <h3><i class="dashicons dashicons-plus-alt"></i> Créer un utilisateur Scanner</h3>
    </div>
    
    <form method="post" class="qr-form">
        <?php wp_nonce_field('qr_kermesse_scanner_users', 'qr_kermesse_nonce'); ?>
        
        <div class="form-grid">
            <div class="form-group">
                <label for="username">Nom d'utilisateur *</label>
                <input type="text" id="username" name="username" required 
                       pattern="[a-zA-Z0-9_-]+" 
                       title="Lettres, chiffres, tirets et underscores uniquement">
                <small>Lettres, chiffres, tirets et underscores uniquement</small>
            </div>
            
            <div class="form-group">
                <label for="email">Email *</label>
                <input type="email" id="email" name="email" required>
            </div>
            
            <div class="form-group">
                <label for="display_name">Nom d'affichage *</label>
                <input type="text" id="display_name" name="display_name" required 
                       placeholder="Ex: Jean Dupont">
            </div>
            
            <div class="form-group">
                <label for="password">Mot de passe *</label>
                <input type="password" id="password" name="password" required minlength="8">
                <small>Minimum 8 caractères</small>
            </div>
        </div>
        
        <div class="form-actions">
            <button type="submit" name="create_scanner_user" class="qr-btn qr-btn-primary">
                <i class="dashicons dashicons-plus-alt"></i> Créer l'utilisateur
            </button>
        </div>
    </form>
</div>

<!-- Liste des utilisateurs scanner -->
<div class="qr-kermesse-card">
    <div class="qr-kermesse-card-header">
        <h3><i class="dashicons dashicons-admin-users"></i> Utilisateurs Scanner existants (<?php echo count($scanner_users); ?>)</h3>
    </div>
    
    <?php if (empty($scanner_users)): ?>
        <div class="qr-empty-state">
            <span class="dashicons dashicons-admin-users"></span>
            <h3>Aucun utilisateur Scanner</h3>
            <p>Créez votre premier utilisateur Scanner pour permettre le scan des QR codes.</p>
        </div>
    <?php else: ?>
        <div class="qr-table-container">
            <table class="qr-table">
                <thead>
                    <tr>
                        <th>Nom d'affichage</th>
                        <th>Nom d'utilisateur</th>
                        <th>Email</th>
                        <th>Date de création</th>
                        <th>Dernière connexion</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($scanner_users as $user): ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html($user->display_name); ?></strong>
                        </td>
                        <td>
                            <code><?php echo esc_html($user->user_login); ?></code>
                        </td>
                        <td>
                            <a href="mailto:<?php echo esc_attr($user->user_email); ?>">
                                <?php echo esc_html($user->user_email); ?>
                            </a>
                        </td>
                        <td>
                            <?php echo date('d/m/Y H:i', strtotime($user->user_registered)); ?>
                        </td>
                        <td>
                            <?php 
                            $last_login = get_user_meta($user->ID, 'last_login', true);
                            if ($last_login) {
                                echo date('d/m/Y H:i', strtotime($last_login));
                            } else {
                                echo '<span style="color: #666;">Jamais connecté</span>';
                            }
                            ?>
                        </td>
                        <td class="actions">
                            <a href="<?php echo admin_url('user-edit.php?user_id=' . $user->ID); ?>" 
                               class="qr-btn-icon" title="Modifier">
                                <span class="dashicons dashicons-edit"></span>
                            </a>
                            
                            <?php if ($user->ID !== get_current_user_id()): ?>
                            <a href="<?php echo wp_nonce_url(admin_url('users.php?action=delete&user=' . $user->ID), 'bulk-users'); ?>" 
                               class="qr-btn-icon qr-btn-danger" 
                               title="Supprimer"
                               onclick="return confirm('Êtes-vous sûr de vouloir supprimer cet utilisateur ?');">
                                <span class="dashicons dashicons-trash"></span>
                            </a>
                            <?php endif; ?>
                            
                            <button class="qr-btn-icon test-access" 
                                    data-user-id="<?php echo $user->ID; ?>"
                                    title="Tester l'accès scanner">
                                <span class="dashicons dashicons-visibility"></span>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Informations supplémentaires -->
<div class="qr-kermesse-card">
    <div class="qr-kermesse-card-header">
        <h3><i class="dashicons dashicons-info"></i> Instructions pour les organisateurs</h3>
    </div>
    
    <div class="instructions-section">
        <div class="instruction-step">
            <div class="step-number">1</div>
            <div class="step-content">
                <h4>Créer un compte Scanner</h4>
                <p>Utilisez le formulaire ci-dessus pour créer un compte dédié au scan.</p>
            </div>
        </div>
        
        <div class="instruction-step">
            <div class="step-number">2</div>
            <div class="step-content">
                <h4>Partager les identifiants</h4>
                <p>Donnez le nom d'utilisateur et mot de passe à l'organisateur chargé du scan.</p>
            </div>
        </div>
        
        <div class="instruction-step">
            <div class="step-number">3</div>
            <div class="step-content">
                <h4>Accéder à la page Scanner</h4>
                <p>L'organisateur doit aller sur <strong><?php echo site_url('/scanner'); ?></strong> et se connecter.</p>
            </div>
        </div>
        
        <div class="instruction-step">
            <div class="step-number">4</div>
            <div class="step-content">
                <h4>Scanner les QR codes</h4>
                <p>Sélectionner l'événement puis utiliser la caméra ou la saisie manuelle.</p>
            </div>
        </div>
    </div>
</div>

<style>
.info-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.5rem;
    margin-top: 1rem;
}

.info-card {
    background: #f8f9fa;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 1.5rem;
}

.info-card h4 {
    color: #495057;
    margin-bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.info-card ul {
    margin: 1rem 0;
    padding-left: 1.5rem;
}

.info-card li {
    margin-bottom: 0.5rem;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    font-weight: 600;
    margin-bottom: 0.5rem;
    color: #495057;
}

.form-group input {
    padding: 0.75rem;
    border: 1px solid #ced4da;
    border-radius: 4px;
    font-size: 1rem;
}

.form-group small {
    margin-top: 0.25rem;
    color: #6c757d;
    font-size: 0.875rem;
}

.instructions-section {
    margin-top: 1rem;
}

.instruction-step {
    display: flex;
    align-items: flex-start;
    margin-bottom: 1.5rem;
    padding: 1rem;
    background: #f8f9fa;
    border-radius: 8px;
    border-left: 4px solid #0073aa;
}

.step-number {
    background: #0073aa;
    color: white;
    width: 30px;
    height: 30px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    margin-right: 1rem;
    flex-shrink: 0;
}

.step-content h4 {
    margin: 0 0 0.5rem 0;
    color: #495057;
}

.step-content p {
    margin: 0;
    color: #6c757d;
}

@media (max-width: 768px) {
    .info-grid {
        grid-template-columns: 1fr;
    }
    
    .form-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
jQuery(document).ready(function($) {
    // Test d'accès scanner
    $('.test-access').on('click', function() {
        const userId = $(this).data('user-id');
        const scannerUrl = '<?php echo site_url('/scanner'); ?>';
        
        // Ouvrir dans un nouvel onglet
        window.open(scannerUrl, '_blank');
    });
    
    // Génération automatique du nom d'utilisateur
    $('#display_name').on('input', function() {
        const displayName = $(this).val();
        const username = displayName.toLowerCase()
            .replace(/[^a-z0-9]/g, '')
            .substring(0, 20);
        
        if (username && !$('#username').val()) {
            $('#username').val(username);
        }
    });
});
</script>

<?php
qr_kermesse_admin_footer();
?>

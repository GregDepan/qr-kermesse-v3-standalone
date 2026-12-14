<?php
/**
 * ⚠️ FICHIER CRITIQUE - Classe de gestion des emails QR Kermesse ⚠️
 * 
 * SYSTÈME UNIFIÉ D'ENVOI D'EMAILS AVEC PROTECTION :
 * - Templates personnalisés avec variables dynamiques
 * - Génération automatique des QR codes images
 * - Gestion des liens de modification sécurisés
 * - Support SMTP configuré
 * - Logs complets des envois
 * 
 * ⚠️ MÉTHODES CRITIQUES PROTÉGÉES ⚠️
 * - generate_qr_code_image() : Génération QR (PUBLIC - utilisée par admin)
 * - generate_modification_token() : Tokens sécurisés (PUBLIC - utilisée par admin)
 * - process_email_variables() : Remplacement variables (PUBLIC - utilisée par admin)
 * - send_email() : Envoi unifié (PUBLIC - utilisée par admin)
 * 
 * AVANT TOUTE MODIFICATION :
 * 1. Sauvegarder ce fichier
 * 2. Tester l'envoi d'emails d'accueil et de quota
 * 3. Vérifier les images QR dans les emails
 * 4. Contrôler les logs d'erreur
 * 
 * @package QR_Kermesse
 * @version 3.0.0
 * @since 19 juin 2025 - Refonte complète du système d'envoi
 * @last_update 23 juin 2025 - Correction visibilité méthodes et protection
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe QR_Kermesse_Email
 */
class QR_Kermesse_Email {
    
    private static $instance = null;
    private $database;
    private $logger;
    
    // Configuration SMTP par défaut
    private $smtp_config = [
        'enabled' => false,
        'host' => '',
        'port' => 587,
        'encryption' => 'tls', // tls, ssl, none
        'auth' => true,
        'enabled' => false,
        'host' => '',
        'port' => 587,
        'username' => '',
        'password' => '',
        'from_email' => '',
        'from_name' => 'QR Kermesse',
        'timeout' => 30,
        'retry_attempts' => 3,
        'retry_delay' => 5 // secondes
    ];
    
    private function __construct() {
        if (class_exists('QR_Kermesse_Database')) {
            $this->database = QR_Kermesse_Database::get_instance();
        }
        if (class_exists('QR_Kermesse_Logger')) {
            $this->logger = QR_Kermesse_Logger::get_instance();
        }
        
        // Charger la configuration SMTP
        $this->load_smtp_config();
        
        // Programmer le nettoyage automatique des QR codes (une fois par semaine)
        if (!wp_next_scheduled('qr_kermesse_cleanup_qr_codes')) {
            wp_schedule_event(time(), 'weekly', 'qr_kermesse_cleanup_qr_codes');
        }
        add_action('qr_kermesse_cleanup_qr_codes', [$this, 'cleanup_old_qr_codes']);
        
        // Configurer les hooks WordPress pour le mail
        $this->setup_mail_hooks();
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Charger la configuration SMTP depuis les options WordPress
     */
    private function load_smtp_config() {
        $config = get_option('qr_kermesse_smtp_config', []);
        $this->smtp_config = array_merge($this->smtp_config, $config);
        // Nom expéditeur non personnalisé (défaut) → titre du site
        if (empty($config['from_name']) || $this->smtp_config['from_name'] === 'QR Kermesse') {
            $this->smtp_config['from_name'] = get_bloginfo('name');
        }
    }
    
    /**
     * Sauvegarder la configuration SMTP
     */
    public function save_smtp_config($config) {
        $this->smtp_config = array_merge($this->smtp_config, $config);
        update_option('qr_kermesse_smtp_config', $this->smtp_config);
        return true;
    }
    
    /**
     * Obtenir la configuration SMTP actuelle
     */
    public function get_smtp_config() {
        return $this->smtp_config;
    }
    
    /**
     * Configurer les hooks WordPress pour personnaliser wp_mail
     */
    private function setup_mail_hooks() {
        if ($this->smtp_config['enabled']) {
            add_action('phpmailer_init', [$this, 'configure_smtp']);
        }
        
        // Hook pour personnaliser l'expéditeur par défaut
        add_filter('wp_mail_from', [$this, 'set_mail_from']);
        add_filter('wp_mail_from_name', [$this, 'set_mail_from_name']);
    }
    
    /**
     * Configurer SMTP pour PHPMailer
     */
    public function configure_smtp($phpmailer) {
        $phpmailer->isSMTP();
        $phpmailer->Host = $this->smtp_config['host'];
        $phpmailer->Port = $this->smtp_config['port'];
        $phpmailer->Timeout = $this->smtp_config['timeout'];
        
        // Authentification
        if ($this->smtp_config['auth']) {
            $phpmailer->SMTPAuth = true;
            $phpmailer->Username = $this->smtp_config['username'];
            $phpmailer->Password = $this->smtp_config['password'];
        }
        
        // Chiffrement
        if ($this->smtp_config['encryption'] === 'ssl') {
            $phpmailer->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($this->smtp_config['encryption'] === 'tls') {
            $phpmailer->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }
        
        // Debug en mode développement
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $phpmailer->SMTPDebug = 1;
        }
    }
    
    /**
     * Définir l'adresse email de l'expéditeur
     */
    public function set_mail_from($email) {
        if (!empty($this->smtp_config['from_email'])) {
            return $this->smtp_config['from_email'];
        }
        return $email;
    }
    
    /**
     * Définir le nom de l'expéditeur
     */
    public function set_mail_from_name($name) {
        return $this->smtp_config['from_name'];
    }
    
    /**
     * Tester la configuration SMTP
     */
    public function test_smtp_config($test_email = null) {
        if (empty($test_email)) {
            $test_email = get_option('admin_email');
        }
        
        // Validation de l'email
        if (!is_email($test_email)) {
            return [
                'success' => false,
                'message' => 'Adresse email invalide : ' . $test_email,
                'details' => ['error' => 'Invalid email address']
            ];
        }
        
        $subject = 'Test de configuration Email - QR Kermesse';
        $message = $this->get_test_email_template();
        
        try {
            $result = $this->send_email($test_email, $subject, $message, [], ['test' => true]);
            
            return [
                'success' => $result['success'],
                'message' => $result['success'] 
                    ? 'Email de test envoyé avec succès à ' . $test_email . ' !' 
                    : 'Échec de l\'envoi : ' . ($result['error'] ?? 'Erreur inconnue'),
                'details' => $result
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Erreur lors du test : ' . $e->getMessage(),
                'details' => ['exception' => $e->getMessage()]
            ];
        }
    }
    
    /**
     * Template pour email de test
     */
    private function get_test_email_template() {
        $host = $this->smtp_config['enabled'] ? $this->smtp_config['host'] : 'WordPress (défaut)';
        $port = $this->smtp_config['enabled'] ? $this->smtp_config['port'] : 'N/A';
        $encryption = $this->smtp_config['enabled'] ? $this->smtp_config['encryption'] : 'Défaut WordPress';
        
        return "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: #f8f9fa; padding: 20px; text-align: center;'>
                <h2 style='color: #333; margin: 0;'>✅ Test de Configuration Email</h2>
                <p style='margin: 10px 0 0; color: #666;'>QR Kermesse v3.0</p>
            </div>
            <div style='padding: 30px 20px; background: white;'>
                <p>Félicitations ! Votre configuration email fonctionne correctement.</p>
                <p><strong>Détails du test :</strong></p>
                <ul>
                    <li>Date : " . date('d/m/Y H:i:s') . "</li>
                    <li>Serveur : " . $host . "</li>
                    <li>Port : " . $port . "</li>
                    <li>Chiffrement : " . $encryption . "</li>
                    <li>Mode : " . ($this->smtp_config['enabled'] ? 'SMTP Personnalisé' : 'WordPress Mail') . "</li>
                </ul>
                <p style='margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; color: #666; font-size: 14px;'>
                    Ce message a été envoyé par le plugin QR Kermesse v3.0<br>
                    Si vous recevez cet email, la configuration fonctionne parfaitement !
                </p>
            </div>
        </div>";
    }
    
    /**
     * Méthode principale d'envoi d'email avec système de retry
     */
    public function send_email($to, $subject, $message, $headers = [], $options = []) {
        $attempts = 0;
        $max_attempts = $options['test'] ?? false ? 1 : ($options['max_attempts'] ?? $this->smtp_config['retry_attempts']);
        $last_error = '';
        
        // Préparer les headers
        if (empty($headers)) {
            $headers = ['Content-Type: text/html; charset=UTF-8'];
        }
        
        while ($attempts < $max_attempts) {
            $attempts++;
            
            try {
                // Tentative d'envoi
                $sent = wp_mail($to, $subject, $message, $headers);
                
                if ($sent) {
                    // Succès - logger et retourner
                    $this->log_email_attempt($to, $subject, 'success', $attempts, '');
                    
                    if ($this->logger) {
                        $this->logger->log('Email envoyé avec succès', [
                            'to' => $to,
                            'subject' => $subject,
                            'attempt' => $attempts
                        ]);
                    }
                    
                    return [
                        'success' => true,
                        'attempts' => $attempts,
                        'message' => 'Email envoyé avec succès'
                    ];
                }
                
                // Échec sans exception
                $last_error = 'wp_mail returned false';
                
            } catch (Exception $e) {
                $last_error = $e->getMessage();
            }
            
            // Logger la tentative échouée
            $this->log_email_attempt($to, $subject, 'failed', $attempts, $last_error);
            
            // Attendre avant la prochaine tentative (sauf pour le dernier essai)
            if ($attempts < $max_attempts) {
                sleep($this->smtp_config['retry_delay']);
            }
        }
        
        // Toutes les tentatives ont échoué
        if ($this->logger) {
            $this->logger->log('Échec envoi email après ' . $max_attempts . ' tentatives', [
                'to' => $to,
                'subject' => $subject,
                'error' => $last_error
            ], 'error');
        }
        
        return [
            'success' => false,
            'attempts' => $attempts,
            'error' => $last_error,
            'message' => "Échec de l'envoi après {$attempts} tentatives"
        ];
    }
    
    /**
     * Logger les tentatives d'envoi
     */
    private function log_email_attempt($to, $subject, $status, $attempt, $error) {
        if (!$this->database) {
            return;
        }
        
        $this->database->insert('email_logs', [
            'recipient' => $to,
            'subject' => $subject,
            'status' => $status,
            'attempt_number' => $attempt,
            'error_message' => $error,
            'sent_at' => current_time('mysql'),
            'smtp_config' => json_encode([
                'enabled' => $this->smtp_config['enabled'],
                'host' => $this->smtp_config['host'],
                'port' => $this->smtp_config['port']
            ])
        ]);
    }
    
    
    /**
     * Envoyer un email avec QR code - Version améliorée
     */
    public function send_qr_code_email($participant_id, $options = []) {
        if (!$this->database) {
            return ['success' => false, 'error' => 'Database not available'];
        }
        
        // Récupérer les données du participant
        $participant = $this->database->get_row(
            "SELECT p.*, e.name as event_name, e.date_start, e.date_end, e.location, e.description 
             FROM {$this->database->get_table_name('participants')} p
             JOIN {$this->database->get_table_name('events')} e ON p.event_id = e.id
             WHERE p.id = %d",
            [$participant_id]
        );
        
        if (!$participant) {
            return ['success' => false, 'error' => 'Participant not found'];
        }
        
        // Générer le QR code en image (base64)
        $qr_image = $this->generate_qr_code_image($participant->qr_code);
        
        // Générer le contenu de l'email
        $subject = $this->get_email_subject($participant, $options);
        $message = $this->get_email_template($participant, $qr_image, $options);
        
        // Envoyer l'email
        $result = $this->send_email($participant->email, $subject, $message);
        
        // Mettre à jour le statut d'envoi du participant
        if ($result['success']) {
            $this->database->update(
                'participants',
                [
                    'email_sent' => 1,
                    'email_sent_at' => current_time('mysql')
                ],
                ['id' => $participant_id]
            );
        }
        
        return $result;
    }
    
    /**
     * Alias pour send_qr_code_email - Compatible avec l'AJAX
     * @param object $participant Objet participant complet
     * @param array $options Options d'envoi
     */
    public function send_qr_email($participant, $options = []) {
        return $this->send_qr_code_email($participant->id, $options);
    }
    
    /**
     * Générer une image QR code compatible Gmail
     * ⚠️ MÉTHODE CRITIQUE - Génération d'image QR code ⚠️
     * 
     * Génère une image QR code encodée en base64 pour les emails HTML.
     * OBLIGATOIRE : Cette méthode DOIT être PUBLIC car utilisée par class-qr-kermesse-admin.php
     * 
     * ⚠️ NE PAS CHANGER LA VISIBILITÉ (PUBLIC) ⚠️
     * ⚠️ NE PAS MODIFIER SANS TESTS D'EMAILS ⚠️
     * 
     * @param string $qr_text Le texte/code à encoder
     * @return string Image base64 prête pour HTML
     */
    public function generate_qr_code_image($qr_text) {
        // Créer le dossier uploads/qr-codes s'il n'existe pas
        $upload_dir = wp_upload_dir();
        $qr_dir = $upload_dir['basedir'] . '/qr-codes/';
        $qr_url_dir = $upload_dir['baseurl'] . '/qr-codes/';
        
        if (!file_exists($qr_dir)) {
            wp_mkdir_p($qr_dir);
            
            // Créer un fichier .htaccess pour sécuriser le dossier
            $htaccess_content = "# QR Codes Security
<Files *.png>
    Order Allow,Deny
    Allow from all
</Files>

# Empêcher l'exécution de scripts
<Files *.php>
    Order Allow,Deny 
    Deny from all
</Files>

# Cache des images QR pour de meilleures performances
<IfModule mod_expires.c>
    ExpiresActive On
    ExpiresByType image/png \"access plus 1 month\"
</IfModule>

# Protection contre l'indexation
<IfModule mod_headers.c>
    Header set X-Robots-Tag \"noindex, nofollow\"
</IfModule>";
            
            file_put_contents($qr_dir . '.htaccess', $htaccess_content);
        }
        
        // Nom de fichier unique basé sur le hash du QR code
        $filename = 'qr_' . md5($qr_text) . '.png';
        $file_path = $qr_dir . $filename;
        $file_url = $qr_url_dir . $filename;
        
        // Si le fichier existe déjà, retourner l'URL
        if (file_exists($file_path)) {
            return [
                'type' => 'url',
                'url' => $file_url,
                'alt' => 'QR Code: ' . $qr_text
            ];
        }
        
        // Générer le QR code via API
        $qr_api_url = 'https://api.qrserver.com/v1/create-qr-code/?' . http_build_query([
            'size' => '300x300',
            'data' => $qr_text,
            'format' => 'png',
            'margin' => 10,
            'qzone' => 1,
            'color' => '000000',
            'bgcolor' => 'ffffff'
        ]);
        
        // Récupérer l'image
        $qr_data = wp_remote_get($qr_api_url, [
            'timeout' => 15,
            'headers' => [
                'User-Agent' => 'QR Kermesse WordPress Plugin'
            ]
        ]);
        
        if (is_wp_error($qr_data) || wp_remote_retrieve_response_code($qr_data) !== 200) {
            // Fallback : utiliser un QR code via URL directe (sans téléchargement)
            return [
                'type' => 'external_url',
                'url' => $qr_api_url,
                'alt' => 'QR Code: ' . $qr_text
            ];
        }
        
        // Sauvegarder l'image localement
        $image_data = wp_remote_retrieve_body($qr_data);
        $saved = file_put_contents($file_path, $image_data);
        
        if ($saved === false) {
            // Fallback : utiliser l'URL externe
            return [
                'type' => 'external_url', 
                'url' => $qr_api_url,
                'alt' => 'QR Code: ' . $qr_text
            ];
        }
        
        // Retourner l'URL locale
        return [
            'type' => 'url',
            'url' => $file_url,
            'alt' => 'QR Code: ' . $qr_text
        ];
    }
    
    /**
     * Nettoyer les anciens fichiers QR codes (appelé périodiquement)
     */
    public function cleanup_old_qr_codes($days_old = 30) {
        $upload_dir = wp_upload_dir();
        $qr_dir = $upload_dir['basedir'] . '/qr-codes/';
        
        if (!file_exists($qr_dir)) {
            return;
        }
        
        $files = glob($qr_dir . 'qr_*.png');
        $cutoff_time = time() - ($days_old * 24 * 60 * 60);
        
        foreach ($files as $file) {
            if (filemtime($file) < $cutoff_time) {
                unlink($file);
            }
        }
    }
    
    /**
     * Générer le sujet de l'email
     */
    private function get_email_subject($participant, $options = []) {
        $template = $options['subject_template'] ?? "🎫 Votre QR Code pour {event_name}";
        
        return str_replace([
            '{event_name}',
            '{participant_name}',
            '{date}'
        ], [
            $participant->event_name,
            $participant->name,
            date('d/m/Y', strtotime($participant->date_start))
        ], $template);
    }
    
    /**
     * Template d'email moderne et responsive
     */
    public function get_email_template(
        $participant, $qr_image = null, $options = []
    ) {
        $modification_link = home_url("/qr-modify?token=" . $this->generate_modification_token($participant->id));
        
        // Template personnalisable
        $custom_template = $options['template'] ?? null;
        if ($custom_template) {
            return $this->process_email_variables($custom_template, $participant, $qr_image, $modification_link);
        }
        
        // Template par défaut moderne
        $template = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Votre QR Code - {event_name}</title>
            <style>
                body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; padding: 0; background-color: #f5f5f5; }
                .container { max-width: 600px; margin: 0 auto; background-color: white; }
                .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px 20px; text-align: center; }
                .header h1 { margin: 0; font-size: 28px; font-weight: 300; }
                .header p { margin: 10px 0 0; opacity: 0.9; }
                .content { padding: 30px 20px; }
                .qr-section { background: #f8f9fa; border-radius: 10px; padding: 30px; text-align: center; margin: 30px 0; }
                .qr-code { background: white; border-radius: 10px; padding: 20px; display: inline-block; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
                .info-box { background: #e8f4fd; border-left: 4px solid #2196F3; padding: 20px; margin: 20px 0; border-radius: 5px; }
                .button { display: inline-block; background: #4CAF50; color: white; padding: 12px 30px; text-decoration: none; border-radius: 25px; margin: 20px 0; font-weight: bold; }
                .footer { background: #f8f9fa; padding: 20px; text-align: center; color: #666; font-size: 14px; }
                @media (max-width: 600px) {
                    .container { width: 100% !important; }
                    .content { padding: 20px 15px; }
                    .header { padding: 20px 15px; }
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🎊 {event_name}</h1>
                    <p>Votre invitation est prête !</p>
                </div>
                
                <div class='content'>
                    <h2>Bonjour {participant_name},</h2>
                    
                    <p>Nous avons le plaisir de vous confirmer votre participation à <strong>{event_name}</strong>.</p>
                    
                    <div class='info-box'>
                        <h3>📅 Détails de l'événement</h3>
                        <p><strong>📍 Lieu :</strong> {location}</p>
                        <p><strong>🗓️ Date :</strong> {date_formatted}</p>
                        <p><strong>👥 Quota d'invités :</strong> {guest_quota} personne(s)</p>
                    </div>
                    
                    <div class='qr-section'>
                        <h3>🎫 Votre QR Code d'accès</h3>
                        <div class='qr-code'>
                            {qr_code_content}
                        </div>
                        <p style='margin-top: 15px; color: #666; font-size: 14px;'>
                            Présentez ce code à l'entrée de l'événement
                        </p>
                    </div>
                    
                    <div style='text-align: center;'>
                        <a href='{modification_link}' class='button'>✏️ Modifier mes informations</a>
                    </div>
                    
                    <div style='margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee;'>
                        <h4>💡 Conseils pratiques :</h4>
                        <ul>
                            <li>Arrivez 15 minutes avant l'heure de début</li>
                            <li>Gardez ce QR code sur votre téléphone ou imprimez-le</li>
                            <li>En cas de problème, contactez l'organisation</li>
                        </ul>
                    </div>
                </div>
                
                <div class='footer'>
                    <p>Email généré automatiquement par QR Kermesse v3.0</p>
                    <p>Si vous avez des questions, n'hésitez pas à nous contacter.</p>
                </div>
            </div>
        </body>
        </html>";
        
        return $this->process_email_variables($template, $participant, $qr_image, $modification_link);
    }
    
    /**
     * Traiter les variables dans le template d'email
     */
    /**
     * ⚠️ MÉTHODE CRITIQUE CORRIGÉE - 23/06/2025 ⚠️
     * 
     * Cette méthode a été corrigée pour :
     * 1. Supprimer les antislashs d'échappement (stripslashes)
     * 2. Créer une variable {{qr_image}} pour l'image QR seule
     * 3. Transformer {{lien_modification}} en bouton HTML stylé
     * 
     * NE PAS MODIFIER sans tests approfondis des emails d'accueil
     * 
     * @param string $template Le template d'email
     * @param object $participant Les données du participant
     * @param array|string|null $qr_image Les données du QR code
     * @param string $modification_link Le lien de modification
     * @return string Le template avec variables remplacées
     */
    public function process_email_variables(
        $template, $participant, $qr_image, $modification_link
    ) {
        // ⚠️ CORRECTION CRITIQUE - Supprimer les antislashs d'échappement ⚠️
        $template = stripslashes($template);
        
        // Contenu du QR code optimisé pour Gmail
        if ($qr_image && is_array($qr_image)) {
            // Nouveau format avec URL
            $qr_content = "
            <div style='text-align: center;'>
                <img src='{$qr_image['url']}' alt='{$qr_image['alt']}' 
                     style='max-width: 250px; height: auto; border: 2px solid #ddd; border-radius: 8px; background: white; padding: 10px; display: block; margin: 0 auto;' />
                <div style='margin-top: 15px; padding: 10px; background: #f8f9fa; border-radius: 5px; font-family: monospace; font-size: 12px; color: #666; word-break: break-all;'>
                    Code: {$participant->qr_code}
                </div>
                <div style='margin-top: 10px; font-size: 11px; color: #999;'>
                    💡 Si l'image ne s'affiche pas, utilisez le code texte ci-dessus
                </div>
            </div>";
            
            // ⚠️ CORRECTION QR IMAGE - Variable spéciale pour affichage HTML dans emails ⚠️
            $qr_image_html = "<img src='{$qr_image['url']}' alt='{$qr_image['alt']}' style='max-width: 250px; height: auto; border: 2px solid #ddd; border-radius: 8px; background: white; padding: 10px; display: block; margin: 0 auto;' />";
        } elseif ($qr_image && is_string($qr_image)) {
            // Ancien format base64 (fallback)
            $qr_content = "
            <div style='text-align: center;'>
                <img src='{$qr_image}' alt='QR Code' 
                     style='max-width: 250px; height: auto; border: 2px solid #ddd; border-radius: 8px; background: white; padding: 10px; display: block; margin: 0 auto;' />
                <div style='margin-top: 15px; padding: 10px; background: #f8f9fa; border-radius: 5px; font-family: monospace; font-size: 12px; color: #666; word-break: break-all;'>
                    Code: {$participant->qr_code}
                </div>
            </div>";
            
            // ⚠️ CORRECTION QR IMAGE - Variable spéciale pour affichage HTML dans emails ⚠️
            $qr_image_html = "<img src='{$qr_image}' alt='QR Code' style='max-width: 250px; height: auto; border: 2px solid #ddd; border-radius: 8px; background: white; padding: 10px; display: block; margin: 0 auto;' />";
        } else {
            // Fallback texte seul (compatible Gmail)
            $qr_content = "
            <div style='text-align: center;'>
                <div style='background: white; border: 3px solid #333; border-radius: 10px; padding: 20px; display: inline-block; margin: 10px;'>
                    <div style='font-family: \"Courier New\", monospace; font-size: 18px; font-weight: bold; color: #333; letter-spacing: 2px; word-break: break-all;'>
                        {$participant->qr_code}
                    </div>
                </div>
                <div style='margin-top: 10px; font-size: 13px; color: #666;'>
                    📱 Scannez ce code ou présentez-le à l'entrée
                </div>
            </div>";
            
            // ⚠️ CORRECTION QR IMAGE - Fallback texte pour variable spéciale ⚠️
            $qr_image_html = "<div style='background: white; border: 3px solid #333; border-radius: 10px; padding: 20px; display: inline-block; margin: 10px;'><div style='font-family: \"Courier New\", monospace; font-size: 18px; font-weight: bold; color: #333; letter-spacing: 2px; word-break: break-all;'>{$participant->qr_code}</div></div>";
        }
        
        // Date formatée
        $date_start = date('d/m/Y à H:i', strtotime($participant->date_start));
        if (!empty($participant->date_end)) {
            $date_end = date('H:i', strtotime($participant->date_end));
            $date_formatted = $date_start . ' - ' . $date_end;
        } else {
            $date_formatted = $date_start;
        }

        // ⚠️ CORRECTION BOUTON LIEN MODIFICATION - Bouton HTML stylé ⚠️
        $modification_button = $modification_link 
            ? "<a href='{$modification_link}' target='_blank' style='display: inline-block; padding: 12px 24px; background: #0073aa; color: #ffffff; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 16px; margin: 10px 0;'>🔧 Voir/Modifier mon accès</a>"
            : '';

        // Mapping variables FR (double accolades) => propriétés participant ou valeurs
        $fr_vars = [
            'prenom' => $participant->first_name ?? '',
            'nom' => $participant->last_name ?? $participant->name ?? '',
            'nom_complet' => trim(($participant->first_name ?? '') . ' ' . ($participant->last_name ?? $participant->name ?? '')),
            'email' => $participant->email ?? '',
            'telephone' => $participant->phone ?? '',
            'adresse' => $participant->address ?? '',
            'code_postal' => $participant->postal_code ?? '',
            'ville' => $participant->city ?? '',
            'evenement' => $participant->event_name ?? '',
            'lieu' => $participant->location ?? '',
            'date' => $date_formatted ?? '',
            'heure' => isset($participant->date_start) ? date('H:i', strtotime($participant->date_start)) : '',
            'date_courte' => isset($participant->date_start) ? date('d/m/Y', strtotime($participant->date_start)) : '',
            'annee' => isset($participant->date_start) ? date('Y', strtotime($participant->date_start)) : date('Y'),
            'quota' => isset($participant->guest_quota) ? $participant->guest_quota : '0',
            'quota_invites' => $participant->guest_quota ?? '0',
            'qr_code' => $participant->qr_code ?? '',
            'qr_code_content' => $qr_content ?? '',
            'qr_image' => $qr_image_html ?? '', // ⚠️ CORRECTION - Variable pour image QR seule ⚠️
            'lien_modification' => $modification_button ?? '', // ⚠️ CORRECTION - Bouton stylé ⚠️
            'site_web' => site_url(),
            'site_nom' => get_bloginfo('name'),
            'telephone_contact' => '01 23 45 67 89',
            'email_contact' => get_option('admin_email', 'contact@ecole.fr'),
        ];

        // ⚠️ FIX - Lien de modification dans un href (AVANT tout remplacement) ⚠️
        // Si {{lien_modification}} (ou {modification_link}) est utilisé DANS un href,
        // on y met l'URL brute et non le bouton HTML (un <a> imbriqué dans un href
        // casse le HTML du mail : bouton non cliquable, "class='button'" visible).
        $fr_vars['lien_modification_url'] = $modification_link; // URL brute, toujours disponible
        $template = str_replace(
            [
                "href=\"{{lien_modification}}\"",
                "href='{{lien_modification}}'",
                'href=&quot;{{lien_modification}}&quot;',
                "href=\"{modification_link}\"",
                "href='{modification_link}'"
            ],
            'href="' . $modification_link . '"',
            $template
        );

        // Remplacement {variable} (anglais, simple accolade)
        $template = str_replace([
            '{event_name}',
            '{participant_name}',
            '{first_name}',
            '{last_name}',
            '{email}',
            '{phone}',
            '{address}',
            '{postal_code}',
            '{city}',
            '{location}',
            '{date_formatted}',
            '{guest_quota}',
            '{qr_code_content}',
            '{qr_image}', // ⚠️ CORRECTION - Variable pour image QR seule ⚠️
            '{modification_link}',
            '{qr_code}',
            '{site_nom}'
        ], [
            $participant->event_name ?? '',
            $participant->name ?? '',
            $participant->first_name ?? '',
            $participant->last_name ?? '',
            $participant->email ?? '',
            $participant->phone ?? '',
            $participant->address ?? '',
            $participant->postal_code ?? '',
            $participant->city ?? '',
            $participant->location ?? '',
            $date_formatted ?? '',
            $participant->guest_quota ?? '',
            $qr_content ?? '',
            $qr_image_html ?? '', // ⚠️ CORRECTION - Variable pour image QR seule ⚠️
            $modification_button ?? '', // ⚠️ CORRECTION - Bouton stylé ⚠️
            $participant->qr_code ?? '',
            get_bloginfo('name')
        ], $template);

        // Remplacement {{variable}} (français, double accolade)
        foreach ($fr_vars as $key => $value) {
            $template = str_replace('{{' . $key . '}}', $value, $template);
        }

        // Si le template ne contient pas de balises HTML, on applique nl2br pour la lisibilité
        if (!preg_match('/<\s*(p|div|table|tr|td|br|h[1-6]|ul|ol|li|span|img|a)[^>]*>/i', $template)) {
            $template = nl2br($template);
        }

        return $template;
    }
    
    /**
     * Générer un token de modification sécurisé
     * ⚠️ CORRECTION : Ne pas régénérer si token valide existe
     */
    public function generate_modification_token(
        $participant_id
    ) {
        if ($this->database) {
            // Vérifier si un token valide existe déjà
            $existing_token = $this->database->get_row(
                "SELECT modification_token, token_expires_at FROM " . $this->database->get_table_name('participants') . " 
                 WHERE id = %d AND modification_token IS NOT NULL AND token_expires_at > %s",
                [$participant_id, current_time('mysql')]
            );
            
            // Si un token valide existe, le retourner
            if ($existing_token && !empty($existing_token->modification_token)) {
                error_log('QR Kermesse: Token existant réutilisé pour participant ' . $participant_id);
                return $existing_token->modification_token;
            }
        }
        
        // Générer un nouveau token uniquement si nécessaire
        $token = wp_generate_password(32, false);
        
        if ($this->database) {
            // Sauvegarder le token avec expiration
            $this->database->update(
                'participants',
                [
                    'modification_token' => $token,
                    'token_expires_at' => date('Y-m-d H:i:s', strtotime('+7 days'))
                ],
                ['id' => $participant_id]
            );
            
            error_log('QR Kermesse: Nouveau token généré pour participant ' . $participant_id);
        }
        
        return $token;
    }
    
    /**
     * Envoyer des emails en masse avec gestion de file d'attente
     */
    public function send_bulk_emails($participant_ids, $options = []) {
        $results = [
            'sent' => 0,
            'failed' => 0,
            'errors' => []
        ];
        
        $batch_size = $options['batch_size'] ?? 10;
        $delay_between_emails = $options['delay'] ?? 2; // secondes
        
        foreach (array_chunk($participant_ids, $batch_size) as $batch) {
            foreach ($batch as $participant_id) {
                $result = $this->send_qr_code_email($participant_id, $options);
                
                if ($result['success']) {
                    $results['sent']++;
                } else {
                    $results['failed']++;
                    $results['errors'][$participant_id] = $result['error'];
                }
                
                // Pause entre les envois pour éviter la surcharge
                if ($delay_between_emails > 0) {
                    sleep($delay_between_emails);
                }
            }
            
            // Pause plus longue entre les lots
            if (count($participant_ids) > $batch_size) {
                sleep(5);
            }
        }
        
        return $results;
    }
    
    /**
     * Obtenir les templates d'email disponibles
     */
    public function get_email_templates() {
        return [
            'default' => [
                'name' => 'Template par défaut',
                'description' => 'Template moderne et responsive',
                'preview' => 'Template avec design gradient et sections organisées'
            ],
            'gmail_optimized' => [
                'name' => 'Gmail Optimisé',
                'description' => 'Template spécialement optimisé pour Gmail',
                'preview' => 'QR codes en URL + fallback texte pour Gmail',
                'template' => $this->get_gmail_optimized_template()
            ],
            'simple' => [
                'name' => 'Template simple',
                'description' => 'Version minimaliste et claire',
                'template' => $this->get_simple_template()
            ],
            'corporate' => [
                'name' => 'Template corporate',
                'description' => 'Design professionnel et sobre',
                'template' => $this->get_corporate_template()
            ]
        ];
    }
    
    /**
     * Template simple
     */
    private function get_simple_template() {
        return "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;'>
            <h2>Bonjour {participant_name},</h2>
            
            <p>Voici votre QR Code pour <strong>{event_name}</strong> :</p>
            
            <div style='text-align: center; margin: 30px 0;'>
                {qr_code_content}
            </div>
            
            <p><strong>Détails :</strong></p>
            <ul>
                <li>Date : {date_formatted}</li>
                <li>Lieu : {location}</li>
                <li>Invités autorisés : {guest_quota}</li>
            </ul>
            
            <p><a href='{modification_link}'>Modifier mes informations</a></p>
            
            <p>À bientôt !</p>
        </div>";
    }
    
    /**
     * Template corporate
     */
    private function get_corporate_template() {
        return "
        <div style='font-family: Georgia, serif; max-width: 600px; margin: 0 auto; background: white;'>
            <div style='background: #2c3e50; color: white; padding: 20px; text-align: center;'>
                <h1 style='margin: 0; font-weight: normal;'>{event_name}</h1>
            </div>
            
            <div style='padding: 30px;'>
                <p>Cher/Chère {participant_name},</p>
                
                <p>Nous avons l'honneur de vous confirmer votre participation à notre événement.</p>
                
                <table style='width: 100%; border-collapse: collapse; margin: 20px 0;'>
                    <tr style='background: #ecf0f1;'>
                        <td style='padding: 10px; border: 1px solid #bdc3c7;'><strong>Événement</strong></td>
                        <td style='padding: 10px; border: 1px solid #bdc3c7;'>{event_name}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px; border: 1px solid #bdc3c7;'><strong>Date</strong></td>
                        <td style='padding: 10px; border: 1px solid #bdc3c7;'>{date_formatted}</td>
                    </tr>
                    <tr style='background: #ecf0f1;'>
                        <td style='padding: 10px; border: 1px solid #bdc3c7;'><strong>Lieu</strong></td>
                        <td style='padding: 10px; border: 1px solid #bdc3c7;'>{location}</td>
                    </tr>
                </table>
                
                <div style='text-align: center; margin: 30px 0; padding: 20px; border: 2px solid #3498db;'>
                    <h3 style='color: #2c3e50; margin-top: 0;'>Code d'accès</h3>
                    {qr_code_content}
                </div>
                
                <p style='text-align: center;'>
                    <a href='{modification_link}' style='background: #3498db; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Gérer ma participation</a>
                </p>
                
                <p style='margin-top: 30px; font-style: italic;'>Cordialement,<br>L'équipe {site_nom}</p>
            </div>
        </div>";
    }
    
    /**
     * Obtenir les statistiques d'envoi
     */
    public function get_email_stats($event_id = null) {
        if (!$this->database) {
            return null;
        }
        
        $where_clause = $event_id ? "WHERE participant_id IN (SELECT id FROM {$this->database->get_table_name('participants')} WHERE event_id = %d)" : "";
        $params = $event_id ? [$event_id] : [];
        
        $stats = $this->database->get_row(
            "SELECT 
                COUNT(*) as total_emails,
                SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) as sent,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                AVG(attempt_number) as avg_attempts
             FROM {$this->database->get_table_name('email_logs')} 
             {$where_clause}",
            $params
        );
        
        return $stats;
    }
    
    /**
     * Générer un aperçu d'email (méthode publique pour l'admin)
     */
    public function generate_preview_email($participant, $qr_image = null, $options = []) {
        return $this->get_email_template($participant, $qr_image, $options);
    }
    
    /**
     * Template optimisé pour Gmail
     */
    private function get_gmail_optimized_template() {
        return "<!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Votre QR Code - {event_name}</title>
            <!--[if mso]>
            <noscript>
                <xml>
                    <o:OfficeDocumentSettings>
                        <o:PixelsPerInch>96</o:PixelsPerInch>
                    </o:OfficeDocumentSettings>
                </xml>
            </noscript>
            <![endif]-->
            <style>
                /* Styles optimisés Gmail */
                body { font-family: Arial, Helvetica, sans-serif; margin: 0; padding: 0; background-color: #f5f7fa; }
                .email-container { max-width: 600px; margin: 0 auto; background-color: #ffffff; }
                .header { background-color: #4285f4; color: #ffffff; padding: 30px 20px; text-align: center; }
                .header h1 { margin: 0; font-size: 24px; font-weight: normal; }
                .content { padding: 30px 20px; line-height: 1.6; }
                .qr-section { background-color: #f8f9fa; padding: 25px; text-align: center; margin: 25px 0; border-radius: 8px; border: 1px solid #e1e5e9; }
                .qr-code-container { background-color: #ffffff; padding: 15px; border-radius: 8px; display: inline-block; border: 2px solid #dee2e6; }
                .code-text { font-family: \"Courier New\", monospace; font-size: 14px; background-color: #f8f9fa; padding: 10px; border-radius: 4px; margin-top: 15px; word-break: break-all; }
                .info-box { background-color: #e3f2fd; border-left: 4px solid #2196f3; padding: 15px; margin: 20px 0; border-radius: 4px; }
                .button { display: inline-block; background-color: #34a853; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 4px; margin: 15px 0; font-weight: bold; }
                .footer { background-color: #f8f9fa; padding: 20px; text-align: center; font-size: 12px; color: #6c757d; }
                
                /* Gmail Mobile Optimizations */
                @media only screen and (max-width: 600px) {
                    .email-container { width: 100% !important; }
                    .content { padding: 20px 15px !important; }
                    .qr-section { padding: 20px 15px !important; }
                    .header { padding: 25px 15px !important; }
                }
            </style>
        </head>
        <body>
            <div class='email-container'>
                <!-- Header -->
                <div class='header'>
                    <h1>🎫 {event_name}</h1>
                    <p>Votre invitation est confirmée</p>
                </div>
                
                <!-- Main Content -->
                <div class='content'>
                    <h2>Bonjour {participant_name},</h2>
                    
                    <p>Nous confirmons votre participation à <strong>{event_name}</strong>.</p>
                    
                    <!-- Event Info -->
                    <div class='info-box'>
                        <h3>📋 Informations</h3>
                        <p><strong>📍 Lieu :</strong> {location}</p>
                        <p><strong>📅 Date :</strong> {date_formatted}</p>
                        <p><strong>👥 Invités autorisés :</strong> {guest_quota}</p>
                    </div>
                    
                    <!-- QR Code Section -->
                    <div class='qr-section'>
                        <h3>🎫 Votre QR Code d'accès</h3>
                        <p>Présentez ce code à l'entrée :</p>
                        
                        <div class='qr-code-container'>
                            {qr_code_content}
                        </div>
                        
                        <p style='font-size: 12px; color: #6c757d; margin-top: 15px;'>
                            💡 Sauvegardez cette image ou imprimez cet email
                        </p>
                    </div>
                    
                    <!-- Action Button -->
                    <div style='text-align: center;'>
                        <a href='{modification_link}' class='button'>✏️ Modifier mes informations</a>
                    </div>
                    
                    <p style='margin-top: 30px; font-size: 14px; color: #6c757d;'>
                        <strong>Important :</strong> Gardez cet email accessible le jour de l'événement. 
                        Si vous ne pouvez pas venir, merci de nous prévenir.
                    </p>
                </div>
                
                <!-- Footer -->
                <div class='footer'>
                    <p>📧 Email automatique - QR Kermesse v3.0</p>
                    <p>Optimisé pour Gmail et tous les clients email</p>
                </div>
            </div>
        </body>
        </html>";
    }
}
?>

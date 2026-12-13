<?php
/**
 * Classe modèle pour les templates d'emails QR Kermesse
 * 
 * ⚠️ ATTENTION - CODE VALIDÉ ET FONCTIONNEL ⚠️
 * Cette classe a été validée le 23/06/2025 et fonctionne correctement.
 * NE PAS MODIFIER sans accord préalable avec l'utilisateur.
 * 
 * Fonctionnalités implémentées :
 * - CRUD complet pour les templates d'emails
 * - Intégration avec admin-emails-tab.php
 * - Support des types : welcome, reminder, quota_approved, quota_refused
 * - Utilisée par ajax_approve_request pour les emails de quota
 * 
 * @version 1.0 - Stable
 * @last_validated 2025-06-23
 * @used_by admin-emails-tab.php, ajax_approve_request
 */
if (!defined('ABSPATH')) exit;

/**
 * ⚠️ CLASSE CRITIQUE - NE PAS MODIFIER ⚠️
 * Cette classe est utilisée par le système de templates d'emails
 * et par les fonctions AJAX de gestion des quotas
 */
class QR_Kermesse_Email_Template {
    // ⚠️ Defaults unifiés avec l'éditeur (admin-emails-tab) et les chemins d'envoi
    public static $default_subjects = [
        'welcome' => 'Bienvenue à {{evenement}}',
        'reminder' => 'Rappel : {{evenement}}',
        'quota_approved' => 'Votre quota a été approuvé',
        'quota_refused' => 'Votre demande de quota n\'a pas été acceptée',
        'family_approved' => 'Bienvenue à {{evenement}} — votre dossier famille est validé'
    ];
    
    public static $default_templates = [
        'welcome' => "
        <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0,0,0,0.1);'>
            <div style='background: rgba(255,255,255,0.95); margin: 2px; border-radius: 10px; overflow: hidden;'>
                <div style='background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 30px 20px; text-align: center; color: white;'>
                    <h1 style='margin: 0; font-size: 28px; font-weight: bold;'>🎉 Bienvenue à {{evenement}} !</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>{{date}} • {{lieu}}</p>
                </div>
                <div style='padding: 30px 20px;'>
                    <p style='font-size: 18px; color: #333; margin: 0 0 20px 0;'>Bonjour <strong>{{prenom}}</strong>,</p>
                    <p style='font-size: 16px; color: #555; line-height: 1.6; margin: 0 0 25px 0;'>
                        Nous sommes ravis de vous accueillir à notre événement ! Votre inscription a été confirmée avec succès.
                    </p>
                    <div style='background: #f8f9fa; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center; border-left: 4px solid #667eea;'>
                        <h3 style='margin: 0 0 15px 0; color: #333; font-size: 18px;'>📱 Votre QR Code d'accès</h3>
                        {{qr_image}}
                        <p style='margin: 15px 0 5px 0; font-size: 14px; color: #666;'>Présentez ce code à l'entrée</p>
                        <p style='margin: 0; font-size: 12px; color: #999;'>Code : {{qr_code}}</p>
                    </div>
                    {{lien_modification}}
                    <div style='background: #e3f2fd; border-radius: 8px; padding: 15px; margin: 20px 0;'>
                        <p style='margin: 0; font-size: 14px; color: #1565c0;'><strong>💡 Conseil :</strong> Sauvegardez ce QR code sur votre téléphone ou imprimez cet email !</p>
                    </div>
                </div>
                <div style='background: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #eee;'>
                    <p style='margin: 0; font-size: 14px; color: #666;'>À très bientôt ! 🌟</p>
                    <p style='margin: 5px 0 0 0; font-size: 12px; color: #999;'>{{site_web}} • {{email_contact}}</p>
                </div>
            </div>
        </div>",
        
        'reminder' => "
        <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background: linear-gradient(135deg, #ff9a56 0%, #ff6b6b 100%); padding: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0,0,0,0.1);'>
            <div style='background: rgba(255,255,255,0.95); margin: 2px; border-radius: 10px; overflow: hidden;'>
                <div style='background: linear-gradient(135deg, #ff9a56 0%, #ff6b6b 100%); padding: 30px 20px; text-align: center; color: white;'>
                    <h1 style='margin: 0; font-size: 28px; font-weight: bold;'>⏰ Rappel : {{evenement}}</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>C'est bientôt !</p>
                </div>
                <div style='padding: 30px 20px;'>
                    <p style='font-size: 18px; color: #333; margin: 0 0 20px 0;'>Bonjour <strong>{{prenom}}</strong>,</p>
                    <p style='font-size: 16px; color: #555; line-height: 1.6; margin: 0 0 25px 0;'>
                        Nous avons hâte de vous retrouver <strong>{{date_courte}}</strong> à <strong>{{lieu}}</strong> !
                    </p>
                    <div style='background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center;'>
                        <h3 style='margin: 0 0 10px 0; color: #856404; font-size: 18px;'>📅 Détails de l'événement</h3>
                        <p style='margin: 5px 0; font-size: 16px; color: #856404;'><strong>Date :</strong> {{date}}</p>
                        <p style='margin: 5px 0; font-size: 16px; color: #856404;'><strong>Lieu :</strong> {{lieu}}</p>
                    </div>
                    <div style='background: #f8f9fa; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center; border-left: 4px solid #ff6b6b;'>
                        <h3 style='margin: 0 0 15px 0; color: #333; font-size: 18px;'>📱 Votre QR Code d'accès</h3>
                        {{qr_image}}
                        <p style='margin: 15px 0 0 0; font-size: 14px; color: #666;'>N'oubliez pas de l'apporter !</p>
                    </div>
                    {{lien_modification}}
                </div>
                <div style='background: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #eee;'>
                    <p style='margin: 0; font-size: 14px; color: #666;'>Nous avons hâte de vous voir ! 🎊</p>
                    <p style='margin: 5px 0 0 0; font-size: 12px; color: #999;'>{{site_web}} • {{telephone_contact}}</p>
                </div>
            </div>
        </div>",
        
        'quota_approved' => "
        <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background: linear-gradient(135deg, #56ab2f 0%, #a8e6cf 100%); padding: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0,0,0,0.1);'>
            <div style='background: rgba(255,255,255,0.95); margin: 2px; border-radius: 10px; overflow: hidden;'>
                <div style='background: linear-gradient(135deg, #56ab2f 0%, #a8e6cf 100%); padding: 30px 20px; text-align: center; color: white;'>
                    <h1 style='margin: 0; font-size: 28px; font-weight: bold;'>✅ Quota Approuvé !</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>Excellente nouvelle</p>
                </div>
                <div style='padding: 30px 20px;'>
                    <p style='font-size: 18px; color: #333; margin: 0 0 20px 0;'>Bonjour <strong>{{prenom}}</strong>,</p>
                    <div style='background: #d4edda; border: 1px solid #c3e6cb; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center;'>
                        <h3 style='margin: 0 0 15px 0; color: #155724; font-size: 20px;'>🎉 Demande acceptée !</h3>
                        <p style='margin: 0; font-size: 16px; color: #155724; line-height: 1.6;'>
                            Votre demande de quota pour <strong>{{evenement}}</strong> a été <strong>approuvée</strong> !<br>
                            <strong>Quota accordé :</strong> {{quota}} personnes
                        </p>
                    </div>
                    <div style='background: #f8f9fa; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center; border-left: 4px solid #56ab2f;'>
                        <h3 style='margin: 0 0 15px 0; color: #333; font-size: 18px;'>📱 Votre QR Code d'accès</h3>
                        {{qr_image}}
                        <p style='margin: 15px 0 5px 0; font-size: 14px; color: #666;'>Présentez ce code le {{date_courte}}</p>
                        <p style='margin: 0; font-size: 12px; color: #999;'>à {{lieu}}</p>
                    </div>
                    {{lien_modification}}
                    <div style='background: #e8f5e8; border-radius: 8px; padding: 15px; margin: 20px 0;'>
                        <p style='margin: 0; font-size: 14px; color: #2d5016;'><strong>📝 Rappel :</strong> Votre quota est valable pour {{quota}} personnes (vous inclus).</p>
                    </div>
                </div>
                <div style='background: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #eee;'>
                    <p style='margin: 0; font-size: 14px; color: #666;'>Merci de votre participation ! 🌈</p>
                    <p style='margin: 5px 0 0 0; font-size: 12px; color: #999;'>{{email_contact}} • {{telephone_contact}}</p>
                </div>
            </div>
        </div>",
        
        'quota_refused' => "
        <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background: linear-gradient(135deg, #ff7675 0%, #fd79a8 100%); padding: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0,0,0,0.1);'>
            <div style='background: rgba(255,255,255,0.95); margin: 2px; border-radius: 10px; overflow: hidden;'>
                <div style='background: linear-gradient(135deg, #ff7675 0%, #fd79a8 100%); padding: 30px 20px; text-align: center; color: white;'>
                    <h1 style='margin: 0; font-size: 28px; font-weight: bold;'>📋 Quota non approuvé</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>Information importante</p>
                </div>
                <div style='padding: 30px 20px;'>
                    <p style='font-size: 18px; color: #333; margin: 0 0 20px 0;'>Bonjour <strong>{{prenom}}</strong>,</p>
                    <div style='background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center;'>
                        <h3 style='margin: 0 0 15px 0; color: #721c24; font-size: 20px;'>❌ Demande non acceptée</h3>
                        <p style='margin: 0; font-size: 16px; color: #721c24; line-height: 1.6;'>
                            Nous regrettons de vous informer que votre demande de quota pour <strong>{{evenement}}</strong> n'a pas pu être approuvée.
                        </p>
                    </div>
                    <div style='background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 8px; padding: 20px; margin: 25px 0;'>
                        <h3 style='margin: 0 0 15px 0; color: #856404; font-size: 18px;'>💡 Que faire maintenant ?</h3>
                        <ul style='margin: 0; padding-left: 20px; color: #856404; font-size: 14px; line-height: 1.6;'>
                            <li>Contactez-nous pour plus d'informations</li>
                            <li>Restez en liste d'attente (places limitées)</li>
                            <li>Surveillez vos emails pour d'éventuelles places libérées</li>
                        </ul>
                    </div>
                    <div style='background: #e3f2fd; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center;'>
                        <h3 style='margin: 0 0 15px 0; color: #1565c0; font-size: 18px;'>📞 Nous contacter</h3>
                        <p style='margin: 5px 0; font-size: 16px; color: #1565c0;'><strong>Email :</strong> {{email_contact}}</p>
                        <p style='margin: 5px 0; font-size: 16px; color: #1565c0;'><strong>Téléphone :</strong> {{telephone_contact}}</p>
                    </div>
                </div>
                <div style='background: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #eee;'>
                    <p style='margin: 0; font-size: 14px; color: #666;'>Merci de votre compréhension 🙏</p>
                    <p style='margin: 5px 0 0 0; font-size: 12px; color: #999;'>{{site_web}} • Année {{annee}}</p>
                </div>
            </div>
        </div>",

        'family_approved' => "
        <div style='max-width: 600px; margin: 0 auto; font-family: Arial, sans-serif; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 0; border-radius: 12px; overflow: hidden; box-shadow: 0 8px 32px rgba(0,0,0,0.1);'>
            <div style='background: rgba(255,255,255,0.95); margin: 2px; border-radius: 10px; overflow: hidden;'>
                <div style='background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 30px 20px; text-align: center; color: white;'>
                    <h1 style='margin: 0; font-size: 28px; font-weight: bold;'>🎉 Votre dossier famille est validé !</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px; opacity: 0.9;'>{{date}} • {{lieu}}</p>
                </div>
                <div style='padding: 30px 20px;'>
                    <p style='font-size: 18px; color: #333; margin: 0 0 20px 0;'>Bonjour <strong>{{prenom}}</strong>,</p>
                    <p style='font-size: 16px; color: #555; line-height: 1.6; margin: 0 0 25px 0;'>
                        Votre dossier famille pour <strong>{{evenement}}</strong> a été validé par l'organisateur.
                        Votre QR code famille unique vous permet d'entrer avec toute votre famille.
                    </p>
                    <div style='background: #f8f9fa; border-radius: 8px; padding: 20px; margin: 25px 0; text-align: center; border-left: 4px solid #667eea;'>
                        <h3 style='margin: 0 0 15px 0; color: #333; font-size: 18px;'>📱 Votre QR Code famille</h3>
                        {{qr_image}}
                        <p style='margin: 15px 0 5px 0; font-size: 14px; color: #666;'>Présentez ce code unique à l'entrée pour toute la famille</p>
                        <p style='margin: 0; font-size: 12px; color: #999;'>Code : {{qr_code}}</p>
                    </div>
                    {{lien_modification}}
                    <div style='background: #e3f2fd; border-radius: 8px; padding: 15px; margin: 20px 0;'>
                        <p style='margin: 0; font-size: 14px; color: #1565c0;'><strong>💡 Conseil :</strong> Sauvegardez ce QR code sur votre téléphone ou imprimez cet email !</p>
                    </div>
                </div>
                <div style='background: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #eee;'>
                    <p style='margin: 0; font-size: 14px; color: #666;'>À très bientôt ! 🌟</p>
                    <p style='margin: 5px 0 0 0; font-size: 12px; color: #999;'>{{site_web}} • {{email_contact}}</p>
                </div>
            </div>
        </div>"
    ];
    public static function default_subject($type) { return self::$default_subjects[$type] ?? ''; }
    public static function default_body($type) { return self::$default_templates[$type] ?? ''; }

    private $table;
    private $wpdb;    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table = $wpdb->prefix . 'qr_kermesse_email_templates';
    }

    /**
     * ⚠️ MÉTHODES CRITIQUES - VALIDÉES ET UTILISÉES ⚠️
     * Ces méthodes sont utilisées par admin-emails-tab.php et ajax_approve_request
     * NE PAS MODIFIER la structure ou les noms de méthodes
     */

    public function get($id) {
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id));
    }    public function get_by_event_type($event_id, $type) {
        // ⚠️ MÉTHODE CRITIQUE utilisée par ajax_approve_request
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$this->table} WHERE event_id = %d AND type = %s", $event_id, $type));
    }    public function insert($data) {
        // ⚠️ MÉTHODE CRITIQUE utilisée par admin-emails-tab.php
        $this->wpdb->insert($this->table, $data);
        return $this->wpdb->insert_id;
    }

    public function update($id, $data) {
        // ⚠️ MÉTHODE CRITIQUE utilisée par admin-emails-tab.php
        return $this->wpdb->update($this->table, $data, ['id' => $id]);
    }

    public function delete($id) {
        return $this->wpdb->delete($this->table, ['id' => $id]);
    }    public function all($event_id = null) {
        if ($event_id) {
            return $this->wpdb->get_results($this->wpdb->prepare("SELECT * FROM {$this->table} WHERE event_id = %d", $event_id));
        }
        return $this->wpdb->get_results("SELECT * FROM {$this->table}");
    }
}

/*
 * ⚠️ FIN DE CLASSE VALIDÉE ⚠️
 * Cette classe est intégrée et fonctionnelle
 * Validée le 23/06/2025 pour le système de templates d'emails
 * Utilisée par : admin-emails-tab.php, ajax_approve_request, create-quota-templates.php
 */

<?php
/**
 * Classe pour la génération de PDF QR Kermesse
 * Utilise TCPDF pour une meilleure qualité de PDF
 */

if (!defined('ABSPATH')) {
    exit;
}

class QR_Kermesse_PDF_Generator {    /**
     * Générer un PDF avec ou sans TCPDF
     */
    public static function generate_participants_pdf($participants, $filename = null) {
        if (empty($participants)) {
            wp_die(__('Aucun participant à exporter', 'qr-kermesse'));
        }
        
        // Debug - vérifier la structure des données
        error_log('QR Kermesse Debug: Nombre de participants = ' . count($participants));
        if (!empty($participants)) {
            $first_participant = $participants[0];
            error_log('QR Kermesse Debug: Structure du premier participant = ' . print_r($first_participant, true));
        }
        
        // Créer le fichier avec un nom unique si non fourni
        if (!$filename) {
            $filename = 'participants_qr_' . date('Y-m-d_H-i-s') . '.pdf';
        }
        
        // Essayer d'utiliser une bibliothèque PDF si disponible
        if (self::is_tcpdf_available()) {
            self::generate_tcpdf($participants, $filename);
        }
        elseif (self::is_mpdf_available()) {
            self::generate_mpdf($participants, $filename);
        }
        elseif (self::is_fpdf_available()) {
            self::generate_fpdf($participants, $filename);
        }
        // Créer un PDF simple avec du PHP natif
        else {
            self::generate_simple_pdf($participants, $filename);
        }
    }/**
     * Vérifier si TCPDF est disponible
     */
    private static function is_tcpdf_available() {
        return class_exists('TCPDF');
    }
    
    /**
     * Vérifier si mPDF est disponible
     */
    private static function is_mpdf_available() {
        return class_exists('Mpdf\\Mpdf');
    }
    
    /**
     * Vérifier si FPDF est disponible
     */
    private static function is_fpdf_available() {
        return class_exists('FPDF');
    }    /**
     * Générer un PDF avec TCPDF
     */
    private static function generate_tcpdf($participants, $filename) {
        if (!class_exists('TCPDF')) {
            return false;
        }
        
        /** @var TCPDF $tcpdf */
        $tcpdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Configuration du document
        $tcpdf->SetCreator('QR Kermesse Plugin');
        $tcpdf->SetAuthor('WordPress');
        $tcpdf->SetTitle('Participants QR Kermesse');
        $tcpdf->SetSubject('Export des participants');
        
        // Configuration de la page
        $tcpdf->SetDefaultMonospacedFont('courier');
        $tcpdf->SetMargins(15, 15, 15);
        $tcpdf->SetHeaderMargin(5);
        $tcpdf->SetFooterMargin(10);
        $tcpdf->SetAutoPageBreak(true, 25);
        
        // Ajouter une page
        $tcpdf->AddPage();
        
        // Titre
        $tcpdf->SetFont('helvetica', 'B', 16);
        $tcpdf->Cell(0, 15, 'Participants QR Kermesse', 0, 1, 'C');
        $tcpdf->Ln(5);
        
        // Contenu
        $tcpdf->SetFont('helvetica', '', 10);
        foreach ($participants as $participant) {
            $content = self::format_participant_content($participant);
            $tcpdf->writeHTML($content, true, false, true, false, '');
            $tcpdf->Ln(10);
        }
        
        // Sortie du PDF
        $tcpdf->Output($filename, 'D');
        exit;
    }
      /**
     * Générer un PDF avec mPDF
     */
    private static function generate_mpdf($participants, $filename) {
        if (!class_exists('Mpdf\\Mpdf')) {
            return false;
        }
        
        /** @var \Mpdf\Mpdf $mpdf */
        $mpdf = new \Mpdf\Mpdf();
        
        $html = self::generate_pdf_html_content($participants);
        $mpdf->WriteHTML($html);
        
        $mpdf->Output($filename, 'D');
        exit;
    }
      /**
     * Générer un PDF avec FPDF
     */
    private static function generate_fpdf($participants, $filename) {
        if (!class_exists('FPDF')) {
            return false;
        }
        
        /** @var FPDF $pdf */
        $pdf = new FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        
        // Titre
        $pdf->Cell(0, 10, 'Participants QR Kermesse', 0, 1, 'C');
        $pdf->Ln(10);
        
        $pdf->SetFont('Arial', '', 10);        foreach ($participants as $participant) {
            // Nom
            $pdf->SetFont('Arial', 'B', 12);
            $name = (isset($participant->name) ? $participant->name : '') . ' ' . (isset($participant->first_name) ? $participant->first_name : '');
            $pdf->Cell(0, 8, self::convert_encoding($name), 0, 1);
            
            // Informations
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(0, 6, 'Email: ' . self::convert_encoding(isset($participant->email) ? $participant->email : 'N/A'), 0, 1);
            $pdf->Cell(0, 6, 'Telephone: ' . self::convert_encoding(isset($participant->phone) ? $participant->phone : 'N/A'), 0, 1);
            $pdf->Cell(0, 6, 'Statut: ' . self::convert_encoding(isset($participant->status) ? $participant->status : 'N/A'), 0, 1);
            $pdf->Cell(0, 6, 'Code QR: ' . (isset($participant->qr_code) ? $participant->qr_code : 'N/A'), 0, 1);
            
            $pdf->Ln(5);
        }
        
        $pdf->Output('D', $filename);
        exit;
    }
    
    /**
     * Formater le contenu d'un participant pour PDF
     */    private static function format_participant_content($participant) {
        $qr_image = self::get_qr_code_image($participant->qr_code);
        
        $name = (isset($participant->name) ? $participant->name : '') . ' ' . (isset($participant->first_name) ? $participant->first_name : '');
        
        $content = '
        <div style="border: 1px solid #ddd; padding: 15px; margin-bottom: 20px; page-break-inside: avoid;">
            <table style="width: 100%;">
                <tr>
                    <td style="width: 70%;">
                        <h3 style="margin: 0; color: #667eea;">' . esc_html($name) . '</h3>
                        <p><strong>Email:</strong> ' . esc_html(isset($participant->email) ? $participant->email : 'N/A') . '</p>
                        <p><strong>Téléphone:</strong> ' . esc_html(isset($participant->phone) ? $participant->phone : 'N/A') . '</p>
                        <p><strong>Statut:</strong> ' . esc_html(isset($participant->status) ? $participant->status : 'N/A') . '</p>
                        <p><strong>Code QR:</strong> ' . esc_html(isset($participant->qr_code) ? $participant->qr_code : 'N/A') . '</p>
                    </td>
                    <td style="width: 30%; text-align: center;">
                        ' . $qr_image . '
                    </td>
                </tr>
            </table>
        </div>';
        
        return $content;
    }    /**
     * Générer un PDF simple sans bibliothèque externe
     */
    private static function generate_simple_pdf($participants, $filename) {
        // Au lieu de créer un PDF complexe, générons un HTML optimisé pour conversion PDF
        $html_content = self::generate_printable_html($participants);
        
        // Headers pour affichage HTML avec suggestion de sauvegarde PDF
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: inline; filename="' . str_replace('.pdf', '.html', $filename) . '"');
        
        echo $html_content;
        exit;
    }    /**
     * Générer un HTML optimisé pour impression/conversion PDF
     */
    private static function generate_printable_html($participants) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html lang="fr">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Participants QR Kermesse</title>
            <style>
                @page {
                    margin: 1.5cm;
                    size: A4;
                }
                
                * {
                    box-sizing: border-box;
                }
                
                body {
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                    font-size: 12px;
                    line-height: 1.4;
                    margin: 0;
                    padding: 20px;
                    color: #333;
                    background: white;
                }
                
                .header {
                    text-align: center;
                    margin-bottom: 30px;
                    border-bottom: 3px solid #667eea;
                    padding-bottom: 15px;
                }
                
                .header h1 {
                    color: #667eea;
                    font-size: 24px;
                    margin: 0 0 10px 0;
                    font-weight: 700;
                }
                
                .header .date {
                    color: #666;
                    font-size: 14px;
                    margin: 0;
                }
                
                .participant {
                    border: 2px solid #e1e5e9;
                    border-radius: 8px;
                    padding: 20px;
                    margin-bottom: 20px;
                    page-break-inside: avoid;
                    background: #fafbfc;
                    display: flex;
                    align-items: flex-start;
                    gap: 20px;
                }
                
                .participant-info {
                    flex: 1;
                }
                
                .participant-name {
                    font-size: 18px;
                    font-weight: 700;
                    color: #2c3e50;
                    margin: 0 0 15px 0;
                }
                
                .participant-details {
                    display: grid;
                    grid-template-columns: 1fr 1fr;
                    gap: 10px;
                }
                
                .detail-item {
                    display: flex;
                    flex-direction: column;
                }
                
                .detail-label {
                    font-weight: 600;
                    color: #555;
                    font-size: 11px;
                    margin-bottom: 2px;
                    text-transform: uppercase;
                    letter-spacing: 0.5px;
                }
                
                .detail-value {
                    color: #333;
                    font-size: 13px;
                }
                  .qr-section {
                    text-align: center;
                    min-width: 120px;
                }
                
                .qr-container {
                    margin-bottom: 8px;
                }
                  .qr-code {
                    width: 100px;
                    height: 100px;
                    border: 1px solid #ddd;
                    border-radius: 4px;
                    margin-bottom: 8px;
                    display: block;
                    background: #f9f9f9;
                    object-fit: contain;
                }
                
                .qr-code:not([src]), .qr-code[src=""] {
                    background: #f0f0f0 url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect x="10" y="10" width="10" height="10" fill="%23666"/><rect x="30" y="10" width="10" height="10" fill="%23666"/><rect x="50" y="10" width="10" height="10" fill="%23666"/><rect x="70" y="10" width="10" height="10" fill="%23666"/><rect x="10" y="30" width="10" height="10" fill="%23666"/><rect x="70" y="30" width="10" height="10" fill="%23666"/><rect x="10" y="50" width="10" height="10" fill="%23666"/><rect x="30" y="50" width="10" height="10" fill="%23666"/><rect x="50" y="50" width="10" height="10" fill="%23666"/><rect x="70" y="50" width="10" height="10" fill="%23666"/><rect x="10" y="70" width="10" height="10" fill="%23666"/><rect x="70" y="70" width="10" height="10" fill="%23666"/></svg>') center center no-repeat;
                    background-size: 80%;
                }
                
                .qr-fallback {
                    width: 100px;
                    height: 100px;
                    border: 2px dashed #ccc;
                    border-radius: 4px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 10px;
                    color: #666;
                    text-align: center;
                    background: #f9f9f9;
                    padding: 5px;
                    box-sizing: border-box;
                }
                
                .qr-text {
                    font-family: 'Courier New', monospace;
                    font-size: 11px;
                    color: #666;
                    font-weight: 600;
                    word-break: break-all;
                }
                
                .footer {
                    margin-top: 40px;
                    text-align: center;
                    font-size: 11px;
                    color: #888;
                    border-top: 1px solid #eee;
                    padding-top: 15px;
                }
                
                @media print {
                    body {
                        padding: 0;
                    }
                    
                    .no-print {
                        display: none !important;
                    }
                    
                    .participant {
                        border: 1px solid #ccc;
                        box-shadow: none;
                    }
                }
                
                .print-instructions {
                    background: #e3f2fd;
                    border: 1px solid #2196f3;
                    border-radius: 6px;
                    padding: 15px;
                    margin-bottom: 20px;
                    text-align: center;
                    font-size: 14px;
                    color: #1565c0;
                }
                
                .print-button {
                    background: #667eea;
                    color: white;
                    border: none;
                    padding: 10px 20px;
                    border-radius: 6px;
                    font-size: 14px;
                    cursor: pointer;
                    margin: 10px;
                }
                
                .print-button:hover {
                    background: #5a6fd8;
                }
            </style>
        </head>
        <body>
            <div class="print-instructions no-print">
                <strong>📄 Export PDF Participants</strong><br>
                Utilisez <kbd>Ctrl+P</kbd> puis sélectionnez "Enregistrer en PDF" comme destination pour sauvegarder ce document.
                <br>
                <button class="print-button" onclick="window.print()">🖨️ Imprimer / Sauvegarder en PDF</button>
            </div>
            
            <div class="header">
                <h1>Participants QR Kermesse</h1>
                <p class="date">Export généré le <?php echo date('d/m/Y à H:i'); ?></p>
            </div>
            
            <?php foreach ($participants as $participant): ?>
                <div class="participant">
                    <div class="participant-info">                        <h3 class="participant-name">
                            <?php 
                            $nom = isset($participant->name) ? $participant->name : '';
                            $prenom = isset($participant->first_name) ? $participant->first_name : '';
                            echo esc_html(trim($nom . ' ' . $prenom)) ?: 'Nom non défini'; 
                            ?>
                        </h3>
                        
                        <div class="participant-details">
                            <div class="detail-item">
                                <span class="detail-label">Email</span>
                                <span class="detail-value"><?php echo esc_html(isset($participant->email) ? $participant->email : 'N/A'); ?></span>
                            </div>
                            
                            <div class="detail-item">
                                <span class="detail-label">Téléphone</span>
                                <span class="detail-value"><?php echo esc_html(isset($participant->phone) ? $participant->phone : 'N/A'); ?></span>
                            </div>                            
                            <div class="detail-item">
                                <span class="detail-label">Statut</span>
                                <span class="detail-value"><?php echo esc_html(isset($participant->status) ? ucfirst($participant->status) : 'N/A'); ?></span>
                            </div>
                            
                            <div class="detail-item">
                                <span class="detail-label">Code QR</span>
                                <span class="detail-value qr-text"><?php echo esc_html(isset($participant->qr_code) ? $participant->qr_code : 'N/A'); ?></span>
                            </div>
                        </div>
                    </div>
                      <div class="qr-section">
                        <div class="qr-container">
                            <?php 
                            $qr_image = self::get_qr_code_image($participant->qr_code);
                            if ($qr_image): 
                                echo $qr_image;
                            else: 
                            ?>
                                <div class="qr-fallback">
                                    <span>QR Code<br><?php echo esc_html(substr($participant->qr_code, 0, 8)); ?>...</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="qr-text"><?php echo esc_html($participant->qr_code); ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
            
            <div class="footer">
                Document généré par QR Kermesse Plugin - <?php echo count($participants); ?> participant(s) exporté(s)
            </div>
              <script>
                // Auto-focus pour impression si demandé
                document.addEventListener('DOMContentLoaded', function() {
                    // Gérer les erreurs de chargement des QR codes
                    const qrImages = document.querySelectorAll('.qr-code');
                    qrImages.forEach(function(img) {
                        img.addEventListener('error', function() {
                            console.log('Erreur chargement QR code, création fallback');
                            
                            // Créer un fallback visuel
                            const fallback = document.createElement('div');
                            fallback.className = 'qr-fallback';
                            fallback.innerHTML = '<span>QR Code<br>' + 
                                (img.alt ? img.alt.replace('QR Code: ', '').substring(0, 8) + '...' : 'N/A') + 
                                '</span>';
                            
                            // Remplacer l'image par le fallback
                            img.parentNode.replaceChild(fallback, img);
                        });
                        
                        // Timeout pour forcer le fallback si le chargement est trop long
                        setTimeout(function() {
                            if (!img.complete || img.naturalHeight === 0) {
                                img.dispatchEvent(new Event('error'));
                            }
                        }, 3000);
                    });
                      // Si l'URL contient un paramètre d'auto-impression
                      if (window.location.search.includes('autoprint=1')) {
                        setTimeout(function() {
                            window.print();
                        }, 1000);
                    }
                });
            </script>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }
      /**
     * Formater les participants pour PDF
     */
    private static function format_participants_for_pdf($participants) {
        $content = "BT\n";
        $content .= "/F1 16 Tf\n";
        $content .= "50 750 Td\n";
        $content .= "(Participants QR Kermesse) Tj\n";
        $content .= "0 -30 Td\n";
        
        $y_offset = 0;
        
        foreach ($participants as $participant) {
            // Vérifier si on a assez de place sur la page
            if ($y_offset > 600) {
                // Nouvelle page nécessaire - pour l'instant on continue sur la même page
                $y_offset = 0;
                $content .= "0 -50 Td\n";
            }
            
            // Nom et prénom (taille 12)
            $content .= "/F1 12 Tf\n";
            $name = self::clean_text_for_pdf($participant->nom . ' ' . $participant->prenom);
            $content .= "($name) Tj\n";
            $content .= "0 -20 Td\n";
            $y_offset += 20;
            
            // Informations (taille 10)
            $content .= "/F1 10 Tf\n";
            
            // Email
            $email = self::clean_text_for_pdf('Email: ' . $participant->email);
            $content .= "($email) Tj\n";
            $content .= "0 -15 Td\n";
            $y_offset += 15;
            
            // Téléphone
            $phone = self::clean_text_for_pdf('Tel: ' . $participant->telephone);
            $content .= "($phone) Tj\n";
            $content .= "0 -15 Td\n";
            $y_offset += 15;
            
            // Classe
            $class = self::clean_text_for_pdf('Classe: ' . $participant->classe);
            $content .= "($class) Tj\n";
            $content .= "0 -15 Td\n";
            $y_offset += 15;
            
            // Code QR
            $qr = self::clean_text_for_pdf('Code QR: ' . $participant->qr_code);
            $content .= "($qr) Tj\n";
            $content .= "0 -25 Td\n";
            $y_offset += 25;
            
            // Ligne de séparation
            $content .= "(-------------------------------------------) Tj\n";
            $content .= "0 -20 Td\n";
            $y_offset += 20;
        }
        
        $content .= "ET\n";
        return $content;
    }
    
    /**
     * Nettoyer le texte pour PDF
     */
    private static function clean_text_for_pdf($text) {
        // Supprimer les caractères spéciaux et accents
        $text = remove_accents($text);
        $text = preg_replace('/[^\x20-\x7E]/', '', $text);
        $text = str_replace(['(', ')', '\\'], ['\\(', '\\)', '\\\\'], $text);
        return $text;
    }    /**
     * Obtenir l'image QR code en base64 - approche simple et directe
     */
    private static function get_qr_code_image($qr_code) {
        if (empty($qr_code)) {
            error_log('PDF Generator: QR code vide');
            return self::get_fallback_qr_html('Code QR vide');
        }
        
        error_log('PDF Generator: Génération QR en base64 pour: ' . $qr_code);
        
        // 1. Essayer de télécharger l'image QR depuis l'API
        $qr_api_url = 'https://api.qrserver.com/v1/create-qr-code/?' . http_build_query([
            'size' => '150x150',
            'data' => $qr_code,
            'format' => 'png',
            'margin' => 5
        ]);
        
        $qr_data = wp_remote_get($qr_api_url, [
            'timeout' => 15,
            'headers' => [
                'User-Agent' => 'QR Kermesse WordPress Plugin'
            ]
        ]);
        
        if (!is_wp_error($qr_data) && wp_remote_retrieve_response_code($qr_data) === 200) {
            $image_data = wp_remote_retrieve_body($qr_data);
            if (!empty($image_data)) {
                $base64_image = 'data:image/png;base64,' . base64_encode($image_data);
                error_log('PDF Generator: QR code généré en base64 avec succès');
                return '<img class="qr-code" src="' . $base64_image . '" 
                         alt="QR Code: ' . esc_attr($qr_code) . '" 
                         style="width: 100px; height: 100px; border: 1px solid #ddd; background: #f9f9f9; object-fit: contain;">';
            }
        }
        
        error_log('PDF Generator: Échec API principale, essai API alternative');
        
        // 2. Essayer une API alternative
        $qr_api_url_alt = 'https://chart.googleapis.com/chart?' . http_build_query([
            'chs' => '150x150',
            'cht' => 'qr',
            'chl' => $qr_code,
            'choe' => 'UTF-8'
        ]);
        
        $qr_data_alt = wp_remote_get($qr_api_url_alt, ['timeout' => 15]);
        
        if (!is_wp_error($qr_data_alt) && wp_remote_retrieve_response_code($qr_data_alt) === 200) {
            $image_data = wp_remote_retrieve_body($qr_data_alt);
            if (!empty($image_data)) {
                $base64_image = 'data:image/png;base64,' . base64_encode($image_data);
                error_log('PDF Generator: QR code généré en base64 via API alternative');
                return '<img class="qr-code" src="' . $base64_image . '" 
                         alt="QR Code: ' . esc_attr($qr_code) . '" 
                         style="width: 100px; height: 100px; border: 1px solid #ddd; background: #f9f9f9; object-fit: contain;">';
            }
        }
        
        // 3. Fallback : générer un QR simple avec GD si disponible
        error_log('PDF Generator: Échec APIs, tentative génération locale avec GD');
        $base64_qr = self::generate_simple_qr_base64($qr_code);
        if ($base64_qr) {
            return '<img class="qr-code" src="' . $base64_qr . '" 
                     alt="QR Code: ' . esc_attr($qr_code) . '" 
                     style="width: 100px; height: 100px; border: 1px solid #ddd; object-fit: contain;">';
        }
        
        // 4. Dernier fallback : placeholder textuel
        error_log('PDF Generator: Toutes les méthodes ont échoué, utilisation fallback');
        return self::get_fallback_qr_html($qr_code);
    }
    
    /**
     * Générer le HTML de fallback pour QR code
     */
    private static function get_fallback_qr_html($qr_code) {
        $short_code = substr($qr_code, 0, 8) . '...';
        return '<div class="qr-fallback" style="width: 100px; height: 100px; border: 2px dashed #ccc; border-radius: 4px; display: flex; align-items: center; justify-content: center; font-size: 10px; color: #666; text-align: center; background: #f9f9f9; padding: 5px; box-sizing: border-box;">
                    <span>QR Code<br>' . esc_html($short_code) . '</span>
                </div>';
    }
      /**
     * Générer un QR code simple en base64 avec GD (fallback local)
     */
    private static function generate_simple_qr_base64($qr_code) {
        if (!extension_loaded('gd')) {
            return false;
        }
        
        try {
            // Créer une image simple avec le texte du QR code
            $size = 150;
            $image = imagecreate($size, $size);
            
            if (!$image) {
                return false;
            }
            
            // Couleurs
            $white = imagecolorallocate($image, 255, 255, 255);
            $black = imagecolorallocate($image, 0, 0, 0);
            $gray = imagecolorallocate($image, 200, 200, 200);
            
            // Fond blanc
            imagefill($image, 0, 0, $white);
            
            // Bordure
            imagerectangle($image, 0, 0, $size-1, $size-1, $gray);
            imagerectangle($image, 5, 5, $size-6, $size-6, $black);
            
            // Simuler un pattern QR basique avec des carrés
            $block_size = 8;
            $margin = 20;
            for ($x = $margin; $x < $size - $margin; $x += $block_size * 2) {
                for ($y = $margin; $y < $size - $margin; $y += $block_size * 2) {
                    // Créer un pattern pseudo-aléatoire basé sur le QR code
                    $hash = crc32($qr_code . $x . $y);
                    if ($hash % 3 === 0) {
                        imagefilledrectangle($image, $x, $y, $x + $block_size, $y + $block_size, $black);
                    }
                }
            }
            
            // Ajouter des marqueurs aux coins (style QR code)
            $marker_size = 25;
            // Coin haut-gauche
            imagefilledrectangle($image, 10, 10, 10 + $marker_size, 10 + $marker_size, $black);
            imagefilledrectangle($image, 15, 15, 15 + $marker_size - 10, 15 + $marker_size - 10, $white);
            imagefilledrectangle($image, 20, 20, 20 + $marker_size - 20, 20 + $marker_size - 20, $black);
            
            // Coin haut-droit
            $right_x = $size - 35;
            imagefilledrectangle($image, $right_x, 10, $right_x + $marker_size, 10 + $marker_size, $black);
            imagefilledrectangle($image, $right_x + 5, 15, $right_x + $marker_size - 5, 15 + $marker_size - 10, $white);
            imagefilledrectangle($image, $right_x + 10, 20, $right_x + $marker_size - 10, 20 + $marker_size - 20, $black);
            
            // Coin bas-gauche
            $bottom_y = $size - 35;
            imagefilledrectangle($image, 10, $bottom_y, 10 + $marker_size, $bottom_y + $marker_size, $black);
            imagefilledrectangle($image, 15, $bottom_y + 5, 15 + $marker_size - 10, $bottom_y + $marker_size - 5, $white);
            imagefilledrectangle($image, 20, $bottom_y + 10, 20 + $marker_size - 20, $bottom_y + $marker_size - 10, $black);
            
            // Ajouter le texte du code en bas
            $font_size = 2;
            $text = substr($qr_code, 0, 15) . '...';
            $text_width = imagefontwidth($font_size) * strlen($text);
            $text_x = ($size - $text_width) / 2;
            $text_y = $size - 20;
            imagestring($image, $font_size, $text_x, $text_y, $text, $black);
            
            // Convertir en base64
            ob_start();
            imagepng($image);
            $image_data = ob_get_contents();
            ob_end_clean();
            imagedestroy($image);
            
            return 'data:image/png;base64,' . base64_encode($image_data);
            
        } catch (Exception $e) {
            error_log('QR Kermesse: Erreur génération QR base64: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Générer un QR code en base64 (fallback PHP)
     */
    private static function generate_qr_base64($qr_code) {
        // Cette méthode existe déjà plus bas, la garder pour compatibilité
        return self::generate_simple_qr_base64($qr_code);
    }
    
    /**
     * Génère le contenu HTML optimisé pour PDF
     */
    private static function generate_pdf_html_content($participants) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Participants QR Kermesse</title>
            <style>
                @page {
                    margin: 1cm;
                    size: A4;
                }
                
                body {
                    font-family: Arial, sans-serif;
                    font-size: 11px;
                    line-height: 1.3;
                    margin: 0;
                    padding: 0;
                    color: #333;
                }
                
                .header {
                    text-align: center;
                    margin-bottom: 20px;
                    border-bottom: 2px solid #667eea;
                    padding-bottom: 10px;
                }
                
                .header h1 {
                    color: #667eea;
                    font-size: 20px;
                    margin: 0 0 5px 0;
                }
                
                .header p {
                    color: #666;
                    margin: 0;
                    font-size: 10px;
                }
                
                .participant {
                    border: 1px solid #ddd;
                    margin-bottom: 15px;
                    padding: 10px;
                    background: #f9f9f9;
                    page-break-inside: avoid;
                    overflow: hidden;
                }
                
                .participant-row {
                    display: table;
                    width: 100%;
                    table-layout: fixed;
                }
                
                .participant-info {
                    display: table-cell;
                    width: 70%;
                    vertical-align: top;
                    padding-right: 10px;
                }
                
                .participant-qr {
                    display: table-cell;
                    width: 30%;
                    text-align: center;
                    vertical-align: middle;
                }
                
                .participant h3 {
                    margin: 0 0 8px 0;
                    color: #333;
                    font-size: 14px;
                    font-weight: bold;
                }
                
                .info-table {
                    width: 100%;
                    border-collapse: collapse;
                }
                
                .info-table td {
                    padding: 2px 5px 2px 0;
                    font-size: 10px;
                    vertical-align: top;
                }
                
                .info-label {
                    font-weight: bold;
                    color: #555;
                    width: 80px;
                }
                
                .info-value {
                    color: #333;
                }
                
                .qr-image {
                    border: 1px solid #667eea;
                    padding: 5px;
                    background: white;
                    max-width: 80px;
                    max-height: 80px;
                }
                
                .qr-fallback {
                    width: 80px;
                    height: 80px;
                    background: #f0f0f0;
                    border: 1px solid #ccc;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 8px;
                    color: #999;
                    text-align: center;
                }
                
                .footer {
                    text-align: center;
                    font-size: 8px;
                    color: #666;
                    margin-top: 20px;
                    border-top: 1px solid #ddd;
                    padding-top: 10px;
                }
            </style>
        </head>
        <body>
            <div class="header">
                <h1>🎪 QR Kermesse - Liste des Participants</h1>
                <p>Généré le <?php echo date('d/m/Y à H:i'); ?> | Total: <?php echo count($participants); ?> participant(s)</p>
            </div>
            
            <?php foreach ($participants as $participant): ?>
            <div class="participant">
                <div class="participant-row">
                    <div class="participant-info">
                        <h3><?php echo esc_html($participant['prenom'] . ' ' . $participant['nom']); ?></h3>
                        
                        <table class="info-table">
                            <tr>
                                <td class="info-label">Email:</td>
                                <td class="info-value"><?php echo esc_html($participant['email']); ?></td>
                            </tr>
                            <tr>
                                <td class="info-label">Téléphone:</td>
                                <td class="info-value"><?php echo esc_html($participant['telephone'] ?: 'Non renseigné'); ?></td>
                            </tr>
                            <tr>
                                <td class="info-label">Classe:</td>
                                <td class="info-value"><?php echo esc_html($participant['classe'] ?: 'Non renseignée'); ?></td>
                            </tr>
                            <tr>
                                <td class="info-label">Quota:</td>
                                <td class="info-value"><?php echo esc_html($participant['quota'] ?: '0'); ?> €</td>
                            </tr>
                            <tr>
                                <td class="info-label">Utilisé:</td>
                                <td class="info-value"><?php echo esc_html($participant['quota_utilise'] ?: '0'); ?> €</td>
                            </tr>
                            <tr>
                                <td class="info-label">ID:</td>
                                <td class="info-value">#<?php echo esc_html($participant['id']); ?></td>
                            </tr>
                        </table>
                    </div>
                    
                    <div class="participant-qr">
                        <?php 
                        $qr_data = self::get_qr_code_base64($participant['id']);
                        if ($qr_data): 
                        ?>
                            <img src="data:image/png;base64,<?php echo $qr_data; ?>" 
                                 alt="QR Code #<?php echo $participant['id']; ?>"
                                 class="qr-image">
                        <?php else: ?>
                            <div class="qr-fallback">
                                QR Code<br>#<?php echo $participant['id']; ?>
                            </div>
                        <?php endif; ?>
                        <div style="font-size: 8px; color: #666; margin-top: 5px;">
                            ID: <?php echo $participant['id']; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            
            <div class="footer">
                QR Kermesse V3 - Document généré automatiquement le <?php echo date('d/m/Y à H:i:s'); ?>
            </div>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }
      /**
     * Essaie de convertir HTML en PDF avec différentes méthodes
     */
    private static function try_html_to_pdf_conversion($html_content, $filename) {
        // Méthode 1: Utiliser wkhtmltopdf si disponible
        if (self::try_wkhtmltopdf($html_content, $filename)) {
            return true;
        }
        
        return false; // Aucune méthode n'a fonctionné
    }
    
    /**
     * Essaie wkhtmltopdf
     */
    private static function try_wkhtmltopdf($html_content, $filename) {
        // Vérifier si wkhtmltopdf est installé
        $command = 'wkhtmltopdf --version 2>&1';
        $output = @shell_exec($command);
        
        if ($output && strpos($output, 'wkhtmltopdf') !== false) {
            // Créer un fichier temporaire
            $temp_html = tempnam(sys_get_temp_dir(), 'qr_kermesse_') . '.html';
            $temp_pdf = tempnam(sys_get_temp_dir(), 'qr_kermesse_') . '.pdf';
            
            file_put_contents($temp_html, $html_content);
            
            // Exécuter wkhtmltopdf
            $command = "wkhtmltopdf --page-size A4 --margin-top 10mm --margin-right 10mm --margin-bottom 10mm --margin-left 10mm '$temp_html' '$temp_pdf' 2>&1";
            $result = @shell_exec($command);
            
            if (file_exists($temp_pdf) && filesize($temp_pdf) > 0) {
                // Envoyer le PDF
                header('Content-Length: ' . filesize($temp_pdf));
                readfile($temp_pdf);
                
                // Nettoyer
                unlink($temp_html);
                unlink($temp_pdf);
                
                return true;
            }
            
            // Nettoyer en cas d'échec
            if (file_exists($temp_html)) unlink($temp_html);
            if (file_exists($temp_pdf)) unlink($temp_pdf);
        }
        
        return false;
    }
    
    /**
     * Générer le HTML pour un participant
     */
    private static function generate_participant_html($participant) {
        $qr_code_base64 = self::get_qr_code_base64($participant['id']);
        
        $html = '<table border="1" cellpadding="10" cellspacing="0" style="width: 100%; margin-bottom: 15px;">
                    <tr>
                        <td style="width: 70%; vertical-align: top;">
                            <h3 style="color: #333; margin: 0 0 10px 0;">' . 
                                esc_html($participant['prenom'] . ' ' . $participant['nom']) . 
                            '</h3>
                            <table cellpadding="3" cellspacing="0">
                                <tr>
                                    <td style="font-weight: bold; color: #555;">Email:</td>
                                    <td>' . esc_html($participant['email']) . '</td>
                                </tr>
                                <tr>
                                    <td style="font-weight: bold; color: #555;">Téléphone:</td>
                                    <td>' . esc_html($participant['telephone'] ?: 'Non renseigné') . '</td>
                                </tr>
                                <tr>
                                    <td style="font-weight: bold; color: #555;">Classe:</td>
                                    <td>' . esc_html($participant['classe'] ?: 'Non renseignée') . '</td>
                                </tr>
                                <tr>
                                    <td style="font-weight: bold; color: #555;">Quota:</td>
                                    <td>' . esc_html($participant['quota'] ?: '0') . ' €</td>
                                </tr>
                                <tr>
                                    <td style="font-weight: bold; color: #555;">Utilisé:</td>
                                    <td>' . esc_html($participant['quota_utilise'] ?: '0') . ' €</td>
                                </tr>
                                <tr>
                                    <td style="font-weight: bold; color: #555;">ID:</td>
                                    <td>#' . esc_html($participant['id']) . '</td>
                                </tr>
                            </table>
                        </td>
                        <td style="width: 30%; text-align: center; vertical-align: middle;">';
        
        if ($qr_code_base64) {
            $html .= '<img src="data:image/png;base64,' . $qr_code_base64 . '" 
                          alt="QR Code #' . $participant['id'] . '" 
                          style="width: 80px; height: 80px; border: 2px solid #667eea; padding: 5px; background: white;">';
            $html .= '<br><small style="color: #666;">ID: ' . $participant['id'] . '</small>';
        } else {
            $html .= '<div style="width: 80px; height: 80px; background: #f0f0f0; 
                             border: 2px solid #ccc; display: flex; align-items: center; 
                             justify-content: center; font-size: 10px; color: #999;">
                          QR indisponible
                      </div>';
        }
        
        $html .= '      </td>
                    </tr>
                 </table>';
        
        return $html;
    }
    
    /**
     * Version simple HTML pour navigateurs
     */
    public static function generate_simple_html_pdf($participants, $filename = null) {
        if (!$filename) {
            $filename = 'participants_qr_' . date('Y-m-d_H-i-s') . '.html';
        }
        
        // En-têtes pour forcer le téléchargement
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Participants QR Kermesse</title>
            <style>
                @media print {
                    @page { 
                        margin: 1cm; 
                        size: A4;
                    }
                    body { margin: 0; }
                    .no-print { display: none; }
                }
                
                body {
                    font-family: Arial, sans-serif;
                    font-size: 12px;
                    line-height: 1.4;
                    margin: 0;
                    padding: 20px;
                }
                
                .header {
                    text-align: center;
                    margin-bottom: 30px;
                    border-bottom: 3px solid #667eea;
                    padding-bottom: 15px;
                }
                
                .header h1 {
                    color: #667eea;
                    font-size: 24px;
                    margin: 0;
                }
                
                .participant {
                    border: 1px solid #ddd;
                    border-radius: 8px;
                    margin-bottom: 20px;
                    padding: 15px;
                    background: #f9f9f9;
                    page-break-inside: avoid;
                    display: flex;
                    align-items: center;
                    gap: 20px;
                }
                
                .participant-info {
                    flex: 1;
                }
                
                .participant-qr {
                    flex-shrink: 0;
                    text-align: center;
                }
                
                .participant h3 {
                    margin: 0 0 10px 0;
                    color: #333;
                    font-size: 16px;
                }
                
                .participant-details {
                    display: grid;
                    grid-template-columns: auto 1fr;
                    gap: 5px 15px;
                    margin-bottom: 10px;
                }
                
                .label {
                    font-weight: bold;
                    color: #555;
                }
                
                .value {
                    color: #333;
                }
                
                .qr-code {
                    border: 2px solid #667eea;
                    border-radius: 8px;
                    padding: 10px;
                    background: white;
                }
                
                .print-info {
                    background: #e3f2fd;
                    border: 1px solid #2196f3;
                    border-radius: 4px;
                    padding: 15px;
                    margin-bottom: 20px;
                    text-align: center;
                }
            </style>
        </head>
        <body>
            <div class="print-info no-print">
                <strong>📄 Instructions :</strong> Utilisez Ctrl+P puis "Enregistrer en PDF" pour créer le fichier PDF final
            </div>
            
            <div class="header">
                <h1>🎪 QR Kermesse - Liste des Participants</h1>
                <p>Généré le <?php echo date('d/m/Y à H:i'); ?> | Total: <?php echo count($participants); ?> participant(s)</p>
            </div>
            
            <?php foreach ($participants as $participant): ?>
            <div class="participant">
                <div class="participant-info">
                    <h3><?php echo esc_html($participant['prenom'] . ' ' . $participant['nom']); ?></h3>
                    
                    <div class="participant-details">
                        <span class="label">Email:</span>
                        <span class="value"><?php echo esc_html($participant['email']); ?></span>
                        
                        <span class="label">Téléphone:</span>
                        <span class="value"><?php echo esc_html($participant['telephone'] ?: 'Non renseigné'); ?></span>
                        
                        <span class="label">Classe:</span>
                        <span class="value"><?php echo esc_html($participant['classe'] ?: 'Non renseignée'); ?></span>
                        
                        <span class="label">Quota:</span>
                        <span class="value"><?php echo esc_html($participant['quota'] ?: '0'); ?> €</span>
                        
                        <span class="label">Utilisé:</span>
                        <span class="value"><?php echo esc_html($participant['quota_utilise'] ?: '0'); ?> €</span>
                        
                        <span class="label">ID:</span>
                        <span class="value">#<?php echo esc_html($participant['id']); ?></span>
                    </div>
                </div>
                
                <div class="participant-qr">
                    <div class="qr-code">
                        <?php 
                        $qr_data = self::get_qr_code_base64($participant['id']);
                        if ($qr_data): 
                        ?>
                            <img src="data:image/png;base64,<?php echo $qr_data; ?>" 
                                 alt="QR Code #<?php echo $participant['id']; ?>"
                                 style="width: 100px; height: 100px;">
                        <?php else: ?>
                            <div style="width: 100px; height: 100px; background: #f0f0f0; display: flex; align-items: center; justify-content: center; font-size: 10px; color: #999;">
                                QR indisponible
                            </div>
                        <?php endif; ?>
                    </div>
                    <div style="margin-top: 8px; font-size: 10px; color: #666;">
                        ID: <?php echo $participant['id']; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            
            <script>
                // Auto-print si demandé
                if (window.location.search.includes('auto_print=1')) {
                    window.onload = function() {
                        setTimeout(function() {
                            window.print();
                        }, 1000);
                    };
                }
            </script>
        </body>
        </html>
        <?php
        exit;
    }
    
    /**
     * Générer un QR code en base64
     */
    private static function get_qr_code_base64($participant_id) {
        if (!$participant_id) return false;
        
        try {
            // URL du QR code
            $qr_url = home_url("/qr-scanner/?id=" . $participant_id);
            
            // API externe pour générer le QR code
            $qr_api_url = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($qr_url);
            
            // Récupérer l'image QR avec timeout
            $context = stream_context_create([
                'http' => [
                    'timeout' => 5,
                    'method' => 'GET'
                ]
            ]);
            
            $qr_image = @file_get_contents($qr_api_url, false, $context);
            
            if ($qr_image) {
                return base64_encode($qr_image);
            }
            
            return false;
            
        } catch (Exception $e) {
            error_log("Erreur génération QR code: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Convertir l'encodage pour les bibliothèques PDF (remplacement de utf8_decode déprécié)
     */
    private static function convert_encoding($text) {
        if (empty($text)) {
            return '';
        }
        
        // Utiliser mb_convert_encoding si disponible (plus moderne)
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');
        }
        
        // Fallback : utiliser iconv si disponible
        if (function_exists('iconv')) {
            $converted = iconv('UTF-8', 'ISO-8859-1//IGNORE', $text);
            return $converted !== false ? $converted : $text;
        }
        
        // Dernière option : supprimer les caractères non-ASCII
        return preg_replace('/[^\x20-\x7E]/', '?', $text);
    }
}
?>

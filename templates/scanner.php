<?php
/**
 * Template pour le scanner QR
 */

if (!defined('ABSPATH')) {
    exit;
}

// Charger les helpers
require_once QR_KERMESSE_PATH . 'templates/admin-helpers.php';

// Les données peuvent être préparées par la classe Admin
$events = [];
$selected_event = null;
$recent_scans = [];

// Récupérer les événements actifs
if (isset($this) && $this->database) {
    $events = $this->database->get_results(
        "SELECT * FROM {$this->database->get_table_name('events')} 
         WHERE status = 'active' ORDER BY date_start ASC"
    );
    
    // Si un événement est sélectionné
    $event_id = $_GET['event_id'] ?? '';
    if ($event_id) {
        $selected_event = $this->database->get_row(
            "SELECT * FROM {$this->database->get_table_name('events')} WHERE id = %d",
            [$event_id]
        );
        
        // Récupérer les scans récents pour cet événement
        if (class_exists('QR_Kermesse_Scanner')) {
            $scanner = QR_Kermesse_Scanner::get_instance();
            $recent_scans = $this->database->get_results(
                "SELECT s.*, p.name, p.email, p.guest_quota, p.status as participant_status
                 FROM {$this->database->get_table_name('scans')} s
                 JOIN {$this->database->get_table_name('participants')} p ON s.participant_id = p.id
                 WHERE p.event_id = %d
                 ORDER BY s.scanned_at DESC
                 LIMIT 20",
                [$event_id]
            );
        }
    }
}

qr_kermesse_admin_header('Scanner QR', 'dashicons-visibility', [
    ['url' => admin_url('admin.php?page=qr-kermesse-events'), 'text' => '← Retour aux événements']
]);
?>

<?php if (empty($events)): ?>
    <div class="qr-kermesse-card">
        <div class="qr-empty-state">
            <span class="dashicons dashicons-calendar-alt"></span>
            <h3>Aucun événement actif</h3>
            <p>Vous devez d'abord créer et activer un événement pour utiliser le scanner.</p>
            <a href="<?php echo admin_url('admin.php?page=qr-kermesse-events&action=add'); ?>" class="qr-btn qr-btn-primary">
                Créer un événement
            </a>
        </div>
    </div>
<?php else: ?>

    <?php if (!$selected_event): ?>
        <!-- Sélection d'événement -->
        <div class="qr-kermesse-card">
            <h2>Sélectionner un événement</h2>
            <p>Choisissez l'événement pour lequel scanner les QR codes :</p>
            
            <div class="qr-kermesse-events-grid">
                <?php foreach ($events as $event): ?>
                    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-scanner&event_id=' . $event->id); ?>" class="qr-kermesse-event-card">
                        <h3><?php echo esc_html($event->name); ?></h3>
                        <p><?php echo esc_html($event->location); ?></p>
                        <small>
                            <?php echo date('d/m/Y H:i', strtotime($event->date_start)); ?> - 
                            <?php echo date('d/m/Y H:i', strtotime($event->date_end)); ?>
                        </small>
                        <span class="status status-<?php echo esc_attr($event->status); ?>">
                            Scanner cet événement →
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        
    <?php else: ?>
        <!-- Interface de scanner pour l'événement sélectionné -->
        <div class="qr-scanner-container">
            
            <!-- En-tête de l'événement -->
            <div class="qr-kermesse-card qr-event-header">
                <div class="qr-event-info">
                    <h2><?php echo esc_html($selected_event->name); ?></h2>
                    <p><?php echo esc_html($selected_event->location); ?></p>
                    <small>
                        <?php echo date('d/m/Y H:i', strtotime($selected_event->date_start)); ?> - 
                        <?php echo date('d/m/Y H:i', strtotime($selected_event->date_end)); ?>
                    </small>
                </div>
                <div class="qr-event-actions">
                    <a href="<?php echo admin_url('admin.php?page=qr-kermesse-participants&event_id=' . $selected_event->id); ?>" class="qr-btn qr-btn-secondary">
                        Voir les participants
                    </a>
                </div>
            </div>
            
            <!-- Scanner principal -->
            <div class="qr-kermesse-card qr-scanner-main">
                <div class="qr-scanner-modes">
                    <button id="camera-mode-btn" class="qr-mode-btn active">
                        <span class="dashicons dashicons-camera"></span>
                        Scanner avec caméra
                    </button>
                    <button id="manual-mode-btn" class="qr-mode-btn">
                        <span class="dashicons dashicons-edit"></span>
                        Saisie manuelle
                    </button>
                </div>
                
                <!-- Mode caméra -->
                <div id="camera-scanner" class="qr-scanner-mode">
                    <div id="qr-camera-container">
                        <video id="qr-video" autoplay playsinline></video>
                        <canvas id="qr-canvas" style="display: none;"></canvas>
                        <div id="qr-overlay">
                            <div class="qr-viewfinder"></div>
                        </div>
                    </div>
                    <div class="qr-camera-controls">
                        <button id="start-camera" class="qr-btn qr-btn-primary">
                            <span class="dashicons dashicons-video-alt3"></span>
                            Démarrer la caméra
                        </button>
                        <button id="stop-camera" class="qr-btn qr-btn-secondary" style="display: none;">
                            <span class="dashicons dashicons-no"></span>
                            Arrêter la caméra
                        </button>
                    </div>
                </div>
                
                <!-- Mode manuel -->
                <div id="manual-scanner" class="qr-scanner-mode" style="display: none;">
                    <form id="manual-scan-form">
                        <div class="qr-form-group">
                            <label for="manual-qr-code">Code QR</label>
                            <input type="text" id="manual-qr-code" name="qr_code" placeholder="Saisissez ou collez le code QR..." autofocus>
                        </div>
                        <button type="submit" class="qr-btn qr-btn-primary">
                            <span class="dashicons dashicons-search"></span>
                            Scanner
                        </button>
                    </form>
                </div>
                
                <!-- Résultat du scan -->
                <div id="scan-result" class="qr-scan-result" style="display: none;">
                    <!-- Le contenu sera rempli par JavaScript -->
                </div>
            </div>
            
            <!-- Statistiques rapides -->
            <div class="qr-kermesse-stats-row">
                <div class="qr-kermesse-stat-card">
                    <h3>Total participants</h3>
                    <div class="stat-number" id="total-participants">-</div>
                </div>
                <div class="qr-kermesse-stat-card">
                    <h3>Présents</h3>
                    <div class="stat-number" id="checked-in-count">-</div>
                </div>
                <div class="qr-kermesse-stat-card">
                    <h3>Taux de présence</h3>
                    <div class="stat-number" id="attendance-rate">-</div>
                </div>
                <div class="qr-kermesse-stat-card">
                    <h3>Scans aujourd'hui</h3>
                    <div class="stat-number" id="scans-today">-</div>
                </div>
            </div>
            
            <!-- Historique des scans récents -->
            <div class="qr-kermesse-card">
                <div class="qr-kermesse-card-header">
                    <h3>Scans récents</h3>
                    <button id="refresh-scans" class="qr-btn qr-btn-secondary qr-btn-small">
                        <span class="dashicons dashicons-update"></span>
                        Actualiser
                    </button>
                </div>
                
                <div id="recent-scans-list">
                    <?php if (empty($recent_scans)): ?>
                        <div class="qr-empty-state qr-empty-small">
                            <span class="dashicons dashicons-visibility"></span>
                            <p>Aucun scan effectué pour le moment</p>
                        </div>
                    <?php else: ?>
                        <div class="qr-scans-list">
                            <?php foreach ($recent_scans as $scan): ?>
                                <div class="qr-scan-item">
                                    <div class="scan-participant">
                                        <strong><?php echo esc_html($scan->name); ?></strong>
                                        <small><?php echo esc_html($scan->email); ?></small>
                                    </div>
                                    <div class="scan-details">
                                        <span class="scan-time"><?php echo date('H:i:s', strtotime($scan->scanned_at)); ?></span>
                                        <span class="scan-guests"><?php echo $scan->guest_quota; ?> invité(s)</span>
                                        <span class="status-badge status-<?php echo esc_attr($scan->participant_status); ?>">
                                            <?php echo ucfirst($scan->participant_status); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
    <?php endif; ?>
    
<?php endif; ?>

<!-- Sons pour les notifications -->
<audio id="scan-success-sound" preload="auto">
    <source src="data:audio/wav;base64,UklGRnoGAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQoGAACBhYqFbF1fdJivrJBhNjVgodDbq2EcBj+a2/LDciUFLIHO8tiJNwgZaLvt559NEAxQp+PwtmMcBjiR1/LFeSUILYDM9NuLOQgZZ7zv7Z9NEAxPqODwt2McBjiS1/LGePgHLYDM9NuLOQgZZ7zv7Z9NEAxPqODwt2McBjiS1/LGeFUILYHO8tiINwgZabvs6Z9OEgxRqePvtmEcBjmT2O/HdSMEMIHO8tiIOQgZaL" type="audio/wav">
</audio>
<audio id="scan-error-sound" preload="auto">
    <source src="data:audio/wav;base64,UklGRpQGAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YRAGAACBhYqFbF1fdJivrJBhNjVgodDbq2EcBj+a2/LDciUFLIHO8tiJNwgZaLvt559NEAxQp+PwtmMcBjiS1/LGeSUILYDM9NuLOQgZZ7zv7Z9NEAxPqODwt2McBjiS1/LGeSUILYDM9NuLOQgZZ7zv7Z9NEAxPqODwt2McBjiS1/LGeSUILYDM9NuLOQgZZ7zv7Z9NEAxPqODwt2McBjiS1/LGeSUILYDM9NuLOQgZZ7zv7Z9NEAw" type="audio/wav">
</audio>

<script>
jQuery(document).ready(function($) {
    const eventId = <?php echo $selected_event ? $selected_event->id : 'null'; ?>;
    
    if (!eventId) return; // Pas d'événement sélectionné
    
    let camera = null;
    let scanning = false;
    
    // Changement de mode de scanner
    $('.qr-mode-btn').on('click', function() {
        $('.qr-mode-btn').removeClass('active');
        $(this).addClass('active');
        
        $('.qr-scanner-mode').hide();
        
        if ($(this).attr('id') === 'camera-mode-btn') {
            $('#camera-scanner').show();
        } else {
            $('#manual-scanner').show();
            $('#manual-qr-code').focus();
        }
    });
    
    // Démarrer la caméra
    $('#start-camera').on('click', function() {
        startCamera();
    });
    
    // Arrêter la caméra
    $('#stop-camera').on('click', function() {
        stopCamera();
    });
    
    // Scanner manuel
    $('#manual-scan-form').on('submit', function(e) {
        e.preventDefault();
        const qrCode = $('#manual-qr-code').val().trim();
        if (qrCode) {
            processScan(qrCode);
        }
    });
    
    // Actualiser les scans
    $('#refresh-scans').on('click', function() {
        loadRecentScans();
    });
    
    // Fonction pour démarrer la caméra
    function startCamera() {
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
            .then(function(stream) {
                const video = document.getElementById('qr-video');
                video.srcObject = stream;
                camera = stream;
                
                $('#start-camera').hide();
                $('#stop-camera').show();
                
                // Démarrer la détection
                startScanning();
            })
            .catch(function(err) {
                console.error('Erreur caméra:', err);
                alert('Impossible d\'accéder à la caméra. Utilisez le mode manuel.');
            });
    }
    
    // Fonction pour arrêter la caméra
    function stopCamera() {
        if (camera) {
            camera.getTracks().forEach(track => track.stop());
            camera = null;
        }
        
        scanning = false;
        $('#start-camera').show();
        $('#stop-camera').hide();
    }
    
    // Fonction pour scanner en continu
    function startScanning() {
        scanning = true;
        scanFrame();
    }
    
    function scanFrame() {
        if (!scanning || !camera) return;
        
        const video = document.getElementById('qr-video');
        const canvas = document.getElementById('qr-canvas');
        const context = canvas.getContext('2d');
        
        if (video.readyState === video.HAVE_ENOUGH_DATA) {
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            context.drawImage(video, 0, 0, canvas.width, canvas.height);
            
            // Ici vous pourriez intégrer une bibliothèque de lecture QR
            // comme jsQR ou qr-scanner
        }
        
        setTimeout(scanFrame, 250); // Scanner toutes les 250ms
    }
    
    // Fonction pour traiter un scan
    function processScan(qrCode) {
        if (!qrCode) return;
        
        $('#scan-result').hide();
        
        // Afficher un loader
        showScanLoader();
        
        // Envoyer la requête AJAX
        const ajaxUrl = (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.ajaxurl : '/wp-admin/admin-ajax.php';
        const nonce = (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.nonce : '';
        
        $.post(ajaxUrl, {
            action: 'qr_kermesse_scan_qr',
            qr_code: qrCode,
            event_id: eventId,
            nonce: nonce
        })
        .done(function(response) {
            hideScanLoader();
            
            if (response.success) {
                showScanSuccess(response.data);
                playSound('success');
                loadStats();
                loadRecentScans();
                
                // Effacer le champ manuel
                $('#manual-qr-code').val('');
            } else {
                showScanError(response.data);
                playSound('error');
            }
        })
        .fail(function() {
            hideScanLoader();
            showScanError('Erreur de connexion');
            playSound('error');
        });
    }
    
    // Afficher le résultat d'un scan réussi
    function showScanSuccess(data) {
        const participant = data.participant;
        
        $('#scan-result').html(`
            <div class="scan-success">
                <div class="scan-icon">
                    <span class="dashicons dashicons-yes-alt"></span>
                </div>
                <div class="scan-info">
                    <h3>${participant.name}</h3>
                    <p>${participant.email}</p>
                    <div class="scan-details">
                        <span class="guest-quota">${participant.guest_quota} invité(s)</span>
                        <span class="scan-time">Scanné à ${new Date().toLocaleTimeString()}</span>
                    </div>
                </div>
            </div>
        `).show();
        
        // Cacher après 5 secondes
        setTimeout(() => $('#scan-result').fadeOut(), 5000);
    }
    
    // Afficher une erreur de scan
    function showScanError(message) {
        $('#scan-result').html(`
            <div class="scan-error">
                <div class="scan-icon">
                    <span class="dashicons dashicons-dismiss"></span>
                </div>
                <div class="scan-info">
                    <h3>Erreur de scan</h3>
                    <p>${message}</p>
                </div>
            </div>
        `).show();
        
        // Cacher après 5 secondes
        setTimeout(() => $('#scan-result').fadeOut(), 5000);
    }
    
    // Fonctions utilitaires
    function showScanLoader() {
        $('#scan-result').html(`
            <div class="scan-loading">
                <div class="scan-spinner"></div>
                <p>Vérification en cours...</p>
            </div>
        `).show();
    }
    
    function hideScanLoader() {
        // Le loader sera remplacé par le résultat
    }
    
    function playSound(type) {
        const sound = document.getElementById('scan-' + type + '-sound');
        if (sound) {
            sound.currentTime = 0;
            sound.play().catch(() => {}); // Ignorer les erreurs de lecture
        }
    }
    
    function loadStats() {
        // Charger les statistiques via AJAX
        // Implementation similaire à processScan
    }
    
    function loadRecentScans() {
        // Charger les scans récents via AJAX
        // Implementation similaire à processScan
    }
    
    // Charger les statistiques au démarrage
    loadStats();
    
    // Auto-refresh toutes les 30 secondes
    setInterval(() => {
        loadStats();
        loadRecentScans();
    }, 30000);
});
</script>

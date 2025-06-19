// QR Kermesse V3 - JavaScript Admin

jQuery(document).ready(function($) {
    console.log('QR Kermesse V3 - Admin JS chargé');
    
    // Configuration globale avec vérification de sécurité
    const QRK = {
        ajaxUrl: (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.ajaxurl : '/wp-admin/admin-ajax.php',
        nonce: (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.nonce : '',
        strings: (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.strings : {}
    };
    
    // Gestion des boutons et actions
    $('.qr-kermesse-button, .qr-kermesse-action-card').on('click', function(e) {
        console.log('Action QR Kermesse:', $(this).text().trim());
    });
    
    // Scanner QR Code manuel
    $('#qr-manual-form').on('submit', function(e) {
        e.preventDefault();
        
        const qrCode = $('#qr-manual-input').val().trim();
        if (!qrCode) {
            showMessage('Veuillez saisir un code QR', 'error');
            return;
        }
        
        scanQRCode(qrCode);
    });
    
    // Fonction pour scanner un QR code
    function scanQRCode(qrCode) {
        const $result = $('#qr-scanner-result');
        $result.html('<div class="qr-kermesse-loading">Scan en cours...</div>');
        
        $.post(QRK.ajaxUrl, {
            action: 'qr_kermesse_scan',
            nonce: QRK.nonce,
            qr_code: qrCode
        })
        .done(function(response) {
            if (response.success) {
                $result.html('<div class="qr-kermesse-success">✅ ' + response.data.message + '</div>');
                $('#qr-manual-input').val('');
            } else {
                $result.html('<div class="qr-kermesse-error">❌ ' + response.data + '</div>');
            }
        })
        .fail(function() {
            $result.html('<div class="qr-kermesse-error">❌ Erreur de connexion</div>');
        });
    }
    
    // Actualisation automatique des statistiques
    function refreshDashboardStats() {
        if ($('.qr-kermesse-stats-cards').length > 0) {
            $.post(QRK.ajaxUrl, {
                action: 'qr_kermesse_dashboard_stats',
                nonce: QRK.nonce,
                type: 'refresh'
            })
            .done(function(response) {
                if (response.success) {
                    updateStatsCards(response.data);
                }
            });
        }
    }
    
    // Mettre à jour les cartes de statistiques
    function updateStatsCards(stats) {
        $('.qr-kermesse-stat-number').each(function() {
            const $card = $(this).closest('.qr-kermesse-card');
            const cardType = $card.find('h3').text().toLowerCase();
            
            if (stats[cardType]) {
                $(this).text(stats[cardType].total || 0);
            }
        });
    }
    
    // Fonction d'affichage des messages
    function showMessage(message, type = 'info') {
        const $notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
        $('.qr-kermesse-admin').prepend($notice);
        
        // Auto-dismiss après 5 secondes
        setTimeout(function() {
            $notice.fadeOut(function() {
                $(this).remove();
            });
        }, 5000);
    }
    
    // Gestion des onglets (si nécessaire)
    $('.qr-kermesse-tabs .nav-tab').on('click', function(e) {
        e.preventDefault();
        
        const $tab = $(this);
        const targetId = $tab.attr('href');
        
        // Activer l'onglet
        $('.qr-kermesse-tabs .nav-tab').removeClass('nav-tab-active');
        $tab.addClass('nav-tab-active');
        
        // Afficher le contenu
        $('.qr-kermesse-tab-content').hide();
        $(targetId).show();
    });
    
    // Gestion des modales (pour les formulaires)
    $(document).on('click', '[data-qr-modal]', function(e) {
        e.preventDefault();
        
        const modalId = $(this).data('qr-modal');
        const $modal = $('#' + modalId);
        
        if ($modal.length) {
            $modal.show();
            $('body').addClass('qr-kermesse-modal-open');
        }
    });
    
    $(document).on('click', '.qr-kermesse-modal-close, .qr-kermesse-modal-backdrop', function() {
        $('.qr-kermesse-modal').hide();
        $('body').removeClass('qr-kermesse-modal-open');
    });
    
    // Escape pour fermer les modales
    $(document).on('keydown', function(e) {
        if (e.keyCode === 27) { // Escape
            $('.qr-kermesse-modal').hide();
            $('body').removeClass('qr-kermesse-modal-open');
        }
    });
    
    // Gestion des formulaires AJAX
    $(document).on('submit', '.qr-kermesse-ajax-form', function(e) {
        e.preventDefault();
        
        const $form = $(this);
        const $submit = $form.find('[type="submit"]');
        const originalText = $submit.text();
        
        // Désactiver le bouton et afficher le loading
        $submit.prop('disabled', true).text('Chargement...');
        
        $.post(QRK.ajaxUrl, $form.serialize())
            .done(function(response) {
                if (response.success) {
                    showMessage(response.data.message || 'Opération réussie', 'success');
                    
                    // Fermer la modale si dans une modale
                    $form.closest('.qr-kermesse-modal').hide();
                    
                    // Recharger la page si demandé
                    if (response.data.reload) {
                        location.reload();
                    }
                } else {
                    showMessage(response.data || 'Une erreur est survenue', 'error');
                }
            })
            .fail(function() {
                showMessage('Erreur de connexion', 'error');
            })
            .always(function() {
                $submit.prop('disabled', false).text(originalText);
            });
    });
    
    // Initialisation du scanner webcam (si disponible)
    function initWebcamScanner() {
        if ($('#qr-scanner-video').length && navigator.mediaDevices) {
            navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
                .then(function(stream) {
                    const video = document.getElementById('qr-scanner-video');
                    video.srcObject = stream;
                    
                    // Ici on pourrait intégrer une bibliothèque de scan QR
                    console.log('Scanner webcam initialisé');
                })
                .catch(function(err) {
                    console.log('Erreur webcam:', err);
                    $('#qr-scanner-video').hide();
                    showMessage('Impossible d\'accéder à la caméra', 'warning');
                });
        }
    }
    
    // Actualisation périodique des stats (toutes les 30 secondes)
    if ($('.qr-kermesse-stats-cards').length) {
        setInterval(refreshDashboardStats, 30000);
    }
    
    // Recherche en temps réel
    $(document).on('input', '.qr-kermesse-search', function() {
        const query = $(this).val().toLowerCase();
        const $table = $(this).closest('.qr-kermesse-admin').find('table tbody tr');
        
        $table.each(function() {
            const text = $(this).text().toLowerCase();
            $(this).toggle(text.indexOf(query) !== -1);
        });
    });
    
    // Copy to clipboard
    $(document).on('click', '[data-copy]', function() {
        const text = $(this).data('copy');
        
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text).then(function() {
                showMessage('Copié dans le presse-papier', 'success');
            });
        } else {
            // Fallback pour les navigateurs plus anciens
            const $temp = $('<input>');
            $('body').append($temp);
            $temp.val(text).select();
            document.execCommand('copy');
            $temp.remove();
            showMessage('Copié dans le presse-papier', 'success');
        }
    });
    
    // Initialisation
    if ($('#qr-scanner-video').length) {
        initWebcamScanner();
    }
    
    // Debug info
    console.log('QR Kermesse Admin initialisé', {
        version: '3.0.0',
        features: ['dashboard', 'scanner', 'ajax-forms', 'real-time-stats']
    });
});

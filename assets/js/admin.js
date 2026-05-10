// QR Kermesse V3 - JavaScript Admin

// === FONCTIONS GLOBALES (accessibles depuis onclick) ===

// Configuration globale
const QRK = {
    ajaxUrl: (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.ajaxurl : window.location.protocol + '//' + window.location.host + '/wp-admin/admin-ajax.php',
    nonce: (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.nonce : '',
    strings: (typeof qr_kermesse_admin !== 'undefined') ? qr_kermesse_admin.strings : {}
};

// Debug initial
console.log('QR Kermesse V3 - Admin JS chargé');

// Fonction globale pour fermer les modals avec animation
window.closeModal = function(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('show');
        setTimeout(() => {
            modal.style.display = 'none';
        }, 300);
    }
};

// Fonction globale pour ouvrir les modals avec animation  
window.openModal = function(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = 'flex';
        setTimeout(() => {
            modal.classList.add('show');
        }, 10);
    }
};

// S'assurer que les fonctions sont disponibles immédiatement
if (typeof window.showAddParticipantModal !== 'function') {
    window.showAddParticipantModal = function() {
        window.openModal('add-participant-modal');
    };
}

if (typeof window.showImportModal !== 'function') {
    window.showImportModal = function() {
        window.openModal('import-csv-modal');
    };
}

// Fonction globale pour afficher des messages
window.showMessage = function(message, type = 'info') {
    // Supprimer les anciens messages
    jQuery('.qr-message').remove();
    
    const messageClass = type === 'success' ? 'notice-success' : 
                        type === 'error' ? 'notice-error' : 
                        type === 'warning' ? 'notice-warning' : 'notice-info';
    
    const messageHtml = `
    <div class="notice ${messageClass} is-dismissible qr-message" style="margin: 15px 0;">
        <p>${message}</p>
        <button type="button" class="notice-dismiss" onclick="jQuery(this).parent().fadeOut()">
            <span class="screen-reader-text">Dismiss this notice.</span>
        </button>
    </div>`;
    
    // Insérer le message en haut de la page
    jQuery('.wrap h1').after(messageHtml);
    
    // Auto-dismiss après 5 secondes pour les succès
    if (type === 'success') {
        setTimeout(() => {
            jQuery('.qr-message').fadeOut();
        }, 5000);
    }
};

// === FONCTIONS POUR LES ACTIONS DES PARTICIPANTS (GLOBALES) ===

// Éditer un participant
window.editParticipant = function(participantId) {
    console.log('Édition participant:', participantId);
    
    // Récupérer les données du participant
    jQuery.post(QRK.ajaxUrl, {
        action: 'qr_kermesse_get_participant',
        nonce: QRK.nonce,
        participant_id: participantId
    })
    .done(function(response) {
        if (response.success) {
            const participant = response.data;
            
            // Supprimer l'ancien modal s'il existe pour prendre en compte les changements de configuration
            const existingModal = document.getElementById('edit-participant-modal');
            if (existingModal) {
                existingModal.remove();
            }
            
            // Créer le modal avec la configuration actuelle
            createEditParticipantModal();
            
            // Attendre que le modal soit dans le DOM avant de le remplir
            setTimeout(() => {
                fillEditForm(participant);
                showEditParticipantModal();
            }, 100);
        } else {
            showMessage('Erreur lors du chargement du participant: ' + response.data, 'error');
        }
    })
    .fail(function() {
        showMessage('Erreur de connexion lors du chargement du participant', 'error');
    });
};

// Envoyer un email à un participant
window.sendEmail = function(participantId) {
    console.log('Envoi email participant:', participantId);
    
    if (!confirm('Envoyer un email avec le QR code à ce participant ?')) {
        return;
    }
    
    const button = document.querySelector(`button[onclick="sendEmail(${participantId})"]`);
    const originalContent = button.innerHTML;
    button.innerHTML = '<span class="spinner is-active" style="float: none; margin: 0;"></span>';
    button.disabled = true;
    
    jQuery.post(QRK.ajaxUrl, {
        action: 'qr_kermesse_send_participant_email',
        nonce: QRK.nonce,
        participant_id: participantId
    })
    .done(function(response) {
        if (response.success) {
            showMessage('✅ Email envoyé avec succès !', 'success');
            // Mettre à jour l'indicateur d'envoi si nécessaire
            updateEmailStatus(participantId, true);
        } else {
            showMessage('❌ Erreur lors de l\'envoi : ' + response.data, 'error');
        }
    })
    .fail(function() {
        showMessage('❌ Erreur de connexion lors de l\'envoi d\'email', 'error');
    })
    .always(function() {
        button.innerHTML = originalContent;
        button.disabled = false;
    });
};

// Supprimer un participant
window.deleteParticipant = function(participantId) {
    console.log('Suppression participant:', participantId);
    
    if (!confirm('Êtes-vous sûr de vouloir supprimer ce participant ?\nCette action est irréversible.')) {
        return;
    }
    
    const row = document.querySelector(`tr[data-participant-id="${participantId}"]`);
    const participantName = row.querySelector('td:nth-child(2)').textContent.trim();
    
    if (!confirm(`Confirmer la suppression de : ${participantName} ?`)) {
        return;
    }
    
    // Animation de suppression
    row.classList.add('deleting');
    
    jQuery.post(QRK.ajaxUrl, {
        action: 'qr_kermesse_delete_participant',
        nonce: QRK.nonce,
        participant_id: participantId
    })
    .done(function(response) {
        if (response.success) {
            showMessage('✅ Participant supprimé avec succès', 'success');
            
            // Supprimer la ligne avec animation
            jQuery(row).fadeOut(400, function() {
                jQuery(this).remove();
                updateParticipantStats();
            });
        } else {
            showMessage('❌ Erreur lors de la suppression : ' + response.data, 'error');
            row.classList.remove('deleting');
        }
    })
    .fail(function() {
        showMessage('❌ Erreur de connexion lors de la suppression', 'error');
        row.classList.remove('deleting');
    });
};

// Fonctions helper pour les participants
function showEditParticipantModal() {
    openModal('edit-participant-modal');
}

function fillEditForm(participant) {
    console.log('Remplissage du formulaire avec:', participant);
    
    // S'assurer que le modal d'édition existe avant de le remplir
    if (!document.getElementById('edit-participant-modal')) {
        console.warn('Modal d\'édition introuvable !');
        createEditParticipantModal();
    }
    
    // Vérifier que tous les champs existent avant de les remplir
    const fields = [
        'edit-participant-id',
        'edit-participant-name', 
        'edit-participant-first-name',
        'edit-participant-email',
        'edit-participant-phone',
        'edit-participant-address',
        'edit-participant-postal-code',
        'edit-participant-city',
        'edit-participant-quota',
        'edit-participant-status'
    ];
    
    fields.forEach(fieldId => {
        const field = document.getElementById(fieldId);
        if (field) {
            try {
                switch(fieldId) {
                    case 'edit-participant-id':
                        field.value = participant.id;
                        break;
                    case 'edit-participant-name':
                        field.value = participant.name || '';
                        break;
                    case 'edit-participant-first-name':
                        field.value = participant.first_name || '';
                        break;
                    case 'edit-participant-email':
                        field.value = participant.email || '';
                        break;
                    case 'edit-participant-phone':
                        field.value = participant.phone || '';
                        break;
                    case 'edit-participant-address':
                        field.value = participant.address || '';
                        break;
                    case 'edit-participant-postal-code':
                        field.value = participant.postal_code || '';
                        break;
                    case 'edit-participant-city':
                        field.value = participant.city || '';
                        break;
                    case 'edit-participant-quota':
                        field.value = participant.guest_quota || 0;
                        break;
                    case 'edit-participant-status':
                        field.value = participant.status || 'registered';
                        break;
                }
                console.log(`✅ ${fieldId} rempli avec:`, field.value);
            } catch (error) {
                console.error('QR Kermesse - Erreur lors du remplissage du champ:', fieldId, error);
            }
        } else {
            console.warn(`❌ Champ introuvable: ${fieldId}`);
        }
    });
    
    console.log('Remplissage terminé');
}

function createEditParticipantModal() {
    // Récupérer la configuration des champs obligatoires depuis la variable globale
    const requiredFields = window.QR_KERMESSE_REQUIRED_FIELDS || ['email'];
    
    // Fonction helper pour vérifier si un champ est obligatoire
    const isRequired = (field) => requiredFields.includes(field);
    
    // Fonction helper pour générer le label avec * si obligatoire
    const getLabel = (text, field) => isRequired(field) ? `${text} *` : text;
    
    // Fonction helper pour l'attribut required
    const getRequiredAttr = (field) => isRequired(field) ? ' required' : '';
    
    const modal = `
    <div id="edit-participant-modal" class="qr-modal" style="display: none;">
        <div class="qr-modal-content">
            <div class="qr-modal-header">
                <h3>Modifier le participant</h3>
                <button class="qr-modal-close" onclick="closeModal('edit-participant-modal')">&times;</button>
            </div>
            <form id="edit-participant-form">
                <input type="hidden" id="edit-participant-id" name="participant_id">
                
                <div class="qr-form-group">
                    <label for="edit-participant-name">${getLabel('Nom', 'name')}</label>
                    <input type="text" id="edit-participant-name" name="name"${getRequiredAttr('name')}>
                </div>
                
                <div class="qr-form-group">
                    <label for="edit-participant-first-name">${getLabel('Prénom', 'first_name')}</label>
                    <input type="text" id="edit-participant-first-name" name="first_name"${getRequiredAttr('first_name')}>
                </div>
                
                <div class="qr-form-group">
                    <label for="edit-participant-email">${getLabel('Email', 'email')}</label>
                    <input type="email" id="edit-participant-email" name="email"${getRequiredAttr('email')}>
                </div>
                
                <div class="qr-form-group">
                    <label for="edit-participant-phone">${getLabel('Téléphone', 'phone')}</label>
                    <input type="tel" id="edit-participant-phone" name="phone"${getRequiredAttr('phone')}>
                </div>
                
                <div class="qr-form-group">
                    <label for="edit-participant-address">${getLabel('Adresse', 'address')}</label>
                    <textarea id="edit-participant-address" name="address" rows="2"${getRequiredAttr('address')}></textarea>
                </div>
                
                <div class="qr-form-row">
                    <div class="qr-form-group">
                        <label for="edit-participant-postal-code">${getLabel('Code postal', 'postal_code')}</label>
                        <input type="text" id="edit-participant-postal-code" name="postal_code"${getRequiredAttr('postal_code')}>
                    </div>
                    <div class="qr-form-group">
                        <label for="edit-participant-city">${getLabel('Ville', 'city')}</label>
                        <input type="text" id="edit-participant-city" name="city"${getRequiredAttr('city')}>
                    </div>
                </div>
                
                <div class="qr-form-row">
                    <div class="qr-form-group">
                        <label for="edit-participant-quota">Quota d'invités</label>
                        <input type="number" id="edit-participant-quota" name="guest_quota" min="0" max="10">
                    </div>
                    <div class="qr-form-group">
                        <label for="edit-participant-status">Statut</label>
                        <select id="edit-participant-status" name="status">
                            <option value="registered">Inscrit</option>
                            <option value="checked_in">Présent</option>
                            <option value="cancelled">Annulé</option>
                        </select>
                    </div>
                </div>
                
                <div class="qr-modal-footer">
                    <button type="button" class="qr-btn qr-btn-secondary" onclick="closeModal('edit-participant-modal')">Annuler</button>
                    <button type="submit" class="qr-btn qr-btn-primary">Sauvegarder</button>
                </div>
            </form>
        </div>
    </div>`;
    
    document.body.insertAdjacentHTML('beforeend', modal);
    
    // Gérer la soumission du formulaire d'édition
    document.getElementById('edit-participant-form').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        const submitBtn = this.querySelector('button[type="submit"]');
        const originalText = submitBtn.textContent;
        
        submitBtn.textContent = 'Sauvegarde...';
        submitBtn.disabled = true;
        
        const data = {
            action: 'qr_kermesse_update_participant',
            nonce: QRK.nonce
        };
        
        // Ajouter tous les champs du formulaire
        for (let [key, value] of formData.entries()) {
            data[key] = value;
        }
        
        jQuery.post(QRK.ajaxUrl, data)
        .done(function(response) {
            if (response.success) {
                showMessage('✅ Participant modifié avec succès', 'success');
                closeModal('edit-participant-modal');
                
                // Recharger la page pour voir les modifications
                setTimeout(() => {
                    location.reload();
                }, 1000);
            } else {
                showMessage('❌ Erreur lors de la modification : ' + response.data, 'error');
            }
        })
        .fail(function() {
            showMessage('❌ Erreur de connexion lors de la modification', 'error');
        })
        .always(function() {
            submitBtn.textContent = originalText;
            submitBtn.disabled = false;
        });
    });
}

function updateEmailStatus(participantId, sent) {
    const row = document.querySelector(`tr[data-participant-id="${participantId}"]`);
    if (row && sent) {
        row.classList.add('email-sent');
        // Ajouter un indicateur visuel
        const emailBtn = row.querySelector(`button[onclick="sendEmail(${participantId})"]`);
        if (emailBtn) {
            emailBtn.classList.add('email-sent');
            emailBtn.setAttribute('title', 'Email envoyé ✅');
        }
    }
}

function updateParticipantStats() {
    // Mettre à jour les statistiques après suppression
    const totalRows = document.querySelectorAll('.qr-table tbody tr').length;
    const checkedInRows = document.querySelectorAll('.qr-table .status-checked_in').length;
    
    const statCards = document.querySelectorAll('.qr-kermesse-stat-card .stat-number');
    if (statCards.length >= 3) {
        statCards[0].textContent = totalRows;
        statCards[1].textContent = checkedInRows;
        statCards[2].textContent = totalRows - checkedInRows;
    }
}

jQuery(document).ready(function($) {
    console.log('QR Kermesse V3 - jQuery Ready exécuté');
    
    // S'assurer que les fonctions globales sont bien définies
    console.log('QR Kermesse - État des fonctions:', {
        openModal: typeof window.openModal,
        closeModal: typeof window.closeModal,
        showAddParticipantModal: typeof window.showAddParticipantModal,
        showImportModal: typeof window.showImportModal
    });
    
    // Redéfinir les fonctions pour être sûr qu'elles sont accessibles
    window.openModal = function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.style.display = 'flex';
            setTimeout(() => {
                modal.classList.add('show');
            }, 10);
        }
    };
    
    window.closeModal = function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('show');
            setTimeout(() => {
                modal.style.display = 'none';
            }, 300);
        }
    };
    
    window.showAddParticipantModal = function() {
        window.openModal('add-participant-modal');
    };
    
    window.showImportModal = function() {
        window.openModal('import-csv-modal');
    };
    
    console.log('QR Kermesse - Fonctions redéfinies avec succès');
    
    // Configuration globale avec vérification de sécurité - Mise à jour du nonce si nécessaire
    if (typeof qr_kermesse_admin !== 'undefined') {
        QRK.ajaxUrl = qr_kermesse_admin.ajaxurl;
        QRK.nonce = qr_kermesse_admin.nonce;
        QRK.strings = qr_kermesse_admin.strings;
    }
    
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
    
    // === GESTION DU FORMULAIRE D'AJOUT ===
    
    // Améliorer la gestion du formulaire d'ajout existant
    $(document).on('submit', '#add-participant-form', function(e) {
        e.preventDefault();
        
        const $form = $(this);
        const $submitBtn = $form.find('button[type="submit"]');
        const originalText = $submitBtn.html();
        
        // Validation côté client basée sur la configuration de l'événement
        const requiredFields = window.QR_KERMESSE_REQUIRED_FIELDS || ['email']; // Fallback par défaut
        const name = $form.find('[name="name"]').val().trim();
        const email = $form.find('[name="email"]').val().trim();
        
        // Vérifier le nom seulement s'il est obligatoire
        if (requiredFields.includes('name') && !name) {
            showMessage('❌ Le nom est obligatoire pour cet événement', 'error');
            return;
        }
        
        // Email toujours obligatoire (ou selon config)
        if (requiredFields.includes('email') && (!email || !isValidEmail(email))) {
            showMessage('❌ Une adresse email valide est obligatoire', 'error');
            return;
        }
        
        // Vérifier les autres champs obligatoires
        let missingFields = [];
        
        requiredFields.forEach(field => {
            const value = $form.find(`[name="${field}"]`).val();
            if (!value || value.trim() === '') {
                const labels = {
                    'name': 'Nom',
                    'first_name': 'Prénom', 
                    'email': 'Email',
                    'phone': 'Téléphone',
                    'address': 'Adresse',
                    'postal_code': 'Code postal',
                    'city': 'Ville'
                };
                missingFields.push(labels[field] || field);
            }
        });
        
        if (missingFields.length > 0) {
            showMessage('❌ Champs obligatoires manquants : ' + missingFields.join(', '), 'error');
            return;
        }
        
        // Afficher le loading
        $submitBtn.html('⏳ Ajout en cours...').addClass('loading').prop('disabled', true);
        
        // Préparer les données
        const formData = {
            action: 'qr_kermesse_add_participant',
            nonce: QRK.nonce,
            event_id: $form.find('[name="event_id"]').val(),
            name: name,
            first_name: $form.find('[name="first_name"]').val().trim(),
            email: email,
            phone: $form.find('[name="phone"]').val().trim(),
            address: $form.find('[name="address"]').val().trim(),
            postal_code: $form.find('[name="postal_code"]').val().trim(),
            city: $form.find('[name="city"]').val().trim(),
            guest_quota: parseInt($form.find('[name="guest_quota"]').val()) || 0
        };
        
        // Envoyer la requête AJAX
        jQuery.post(QRK.ajaxUrl, formData)
        .done(function(response) {
            if (response.success) {
                showMessage('✅ Participant ajouté avec succès !', 'success');
                closeModal('add-participant-modal');
                
                // Réinitialiser le formulaire
                $form[0].reset();
                
                // Recharger la page pour voir le nouveau participant
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                showMessage('❌ Erreur : ' + (response.data || 'Erreur inconnue'), 'error');
            }
        })
        .fail(function(xhr, status, error) {
            console.error('Erreur AJAX:', error, xhr.responseText);
            showMessage('❌ Erreur de connexion : ' + error, 'error');
        })
        .always(function() {
            $submitBtn.html(originalText).removeClass('loading').prop('disabled', false);
        });
    });
    
    // Fonction de validation email
    function isValidEmail(email) {
        const regex = /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;
        return regex.test(email);
    }
    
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

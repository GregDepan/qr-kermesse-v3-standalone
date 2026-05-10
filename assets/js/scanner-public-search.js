jQuery(document).ready(function($) {
    // Afficher le scanner caméra au clic sur le bouton
    $('#scan-btn').on('click', function() {
        $('#scanner-container').show();
        $(this).hide();
    });

    // Recherche participant
    $('#participant-search').on('input', function() {
        var search = $(this).val();
        var event_id = $('#event-selector').val();
        if (search.length < 2 || !event_id) {
            $('#search-results').html('');
            return;
        }
        $.post(qrScannerSearchAjax.ajaxurl, {
            action: 'qr_kermesse_search_participant',
            nonce: qrScannerSearchAjax.nonce,
            search: search,
            event_id: event_id
        }, function(response) {
            if (response.success && response.data.results.length) {
                var html = '<ul style="list-style:none;padding:0;">';
                response.data.results.forEach(function(p) {
                    html += '<li style="padding:8px 0;border-bottom:1px solid #eee;">' +
                        '<strong>' + p.name + '</strong> (' + p.email + ') ' +
                        '<span style="background:#eafaf1;color:#16a34a;padding:2px 8px;border-radius:6px;font-size:0.95em;">Quota: ' + p.guest_quota + '</span>' +
                        '</li>';
                });
                html += '</ul>';
                $('#search-results').html(html);
            } else {
                $('#search-results').html('<div style="color:#888;">Aucun participant trouvé</div>');
            }
        });
    });

    // TODO: Ajout du scan caméra et scan manuel (reprendre logique scanner-public.js)
});

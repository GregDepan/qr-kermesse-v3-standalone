<?php
/**
 * Script temporaire pour vider les règles de réécriture
 * À exécuter une seule fois pour activer la route /scanner
 */

// Inclure WordPress
require_once '../../../wp-load.php';

// Ajouter les règles de réécriture pour le scanner
add_rewrite_rule('^scanner/?$', 'index.php?qr_scanner=1', 'top');
add_rewrite_tag('%qr_scanner%', '([^&]+)');

// Vider les règles de réécriture
flush_rewrite_rules();

echo "Règles de réécriture vidées avec succès!\n";
echo "La route /scanner devrait maintenant fonctionner.\n";
echo "Ce fichier peut être supprimé après utilisation.\n";
?>

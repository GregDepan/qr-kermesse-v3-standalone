<?php
/**
 * Template de base pour les pages d'administration
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Afficher l'en-tête d'une page admin
 */
function qr_kermesse_admin_header($title, $icon = 'dashicons-tickets-alt', $actions = []) {
    echo '<div class="wrap qr-kermesse-admin">';
    echo '<h1>';
    echo '<span class="dashicons ' . esc_attr($icon) . '"></span>';
    echo esc_html($title);
    
    foreach ($actions as $action) {
        echo '<a href="' . esc_url($action['url']) . '" class="page-title-action">' . esc_html($action['text']) . '</a>';
    }
    
    echo '</h1>';
}

/**
 * Afficher le pied de page d'une page admin
 */
function qr_kermesse_admin_footer() {
    echo '</div>';
}

/**
 * Créer une carte d'information
 */
function qr_kermesse_info_card($title, $content, $icon = null) {
    echo '<div class="qr-kermesse-card">';
    if ($title) {
        echo '<h2>';
        if ($icon) {
            echo '<span class="dashicons ' . esc_attr($icon) . '"></span> ';
        }
        echo esc_html($title);
        echo '</h2>';
    }
    echo $content;
    echo '</div>';
}

/**
 * Créer un bouton
 */
function qr_kermesse_button($text, $url = '#', $type = 'primary', $icon = null) {
    $class = 'qr-kermesse-button';
    if ($type === 'secondary') {
        $class .= ' secondary';
    }
    
    echo '<a href="' . esc_url($url) . '" class="' . $class . '">';
    if ($icon) {
        echo '<span class="dashicons ' . esc_attr($icon) . '"></span> ';
    }
    echo esc_html($text);
    echo '</a>';
}

/**
 * Créer un tableau simple
 */
function qr_kermesse_table($headers, $rows, $class = '') {
    echo '<table class="wp-list-table widefat fixed striped ' . esc_attr($class) . '">';
    
    if (!empty($headers)) {
        echo '<thead><tr>';
        foreach ($headers as $header) {
            echo '<th>' . esc_html($header) . '</th>';
        }
        echo '</tr></thead>';
    }
    
    echo '<tbody>';
    if (empty($rows)) {
        echo '<tr><td colspan="' . count($headers) . '">Aucune donnée trouvée</td></tr>';
    } else {
        foreach ($rows as $row) {
            echo '<tr>';
            foreach ($row as $cell) {
                echo '<td>' . $cell . '</td>';
            }
            echo '</tr>';
        }
    }
    echo '</tbody>';
    
    echo '</table>';
}

/**
 * Afficher un message
 */
function qr_kermesse_message($message, $type = 'info') {
    $class = 'qr-kermesse-' . $type;
    echo '<div class="' . $class . '">' . esc_html($message) . '</div>';
}
?>

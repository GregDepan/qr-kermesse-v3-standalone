<?php
/**
 * Classe QR_Kermesse_Stats
 * Statistiques avancées             echo '<div class="wrap qr-kermesse-admin">';
            echo '<div class="qr-kermesse-page-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; border-radius: 12px; margin-bottom: 30px;">';
            echo '<h1 style="margin: 0; font-size: 28px; display: flex; align-items: center; gap: 12px;"><span class="dashicons dashicons-chart-bar" style="font-size: 32px;"></span> Statistiques avancées</h1>';
            echo '<p style="margin: 8px 0 0 0; opacity: 0.9; font-size: 16px;">Analyse des quotas scannés par événement, créneau de 10 minutes et scanneur</p>';
            echo '</div>';
            echo '<div class="qr-kermesse-card" style="background: #fff; border: 1px solid #e3e6ea; border-radius: 12px; padding: 25px; margin-bottom: 30px; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">';
            echo '<div style="display: flex; align-items: center; gap: 15px; margin-bottom: 20px;">';
            echo '<span class="dashicons dashicons-info" style="color: #667eea; font-size: 24px;"></span>';
            echo '<div>';
            echo '<h3 style="margin: 0; color: #1d2327;">Guide de lecture</h3>';
            echo '<p style="margin: 5px 0 0 0; color: #646970;">Chaque graphique représente un événement. Les barres colorées montrent les scans par scanneur par créneau, la courbe noire représente le total cumulé de participants scannés depuis le début.</p>';
            echo '</div>';
            echo '</div>';
            echo '</div>';
            echo '<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>';rmesse (quotas scannés par événement, demi-heure, scanneur)
 */
if (!class_exists('QR_Kermesse_Stats')) {
    class QR_Kermesse_Stats {
        private static $instance = null;
        private $database;

        private function __construct() {
            if (class_exists('QR_Kermesse_Database')) {
                $this->database = QR_Kermesse_Database::get_instance();
            }
        }

        public static function get_instance() {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        /**
         * Affiche la page de statistiques avancées (graphique)
         */
        public function show_stats_page() {
            if (!$this->database) {
                echo '<div class="wrap"><h1>Erreur</h1><p>Base de données non disponible.</p></div>';
                return;
            }
            global $wpdb;
            $scans_table = $this->database->get_table_name('scans');
            $events_table = $this->database->get_table_name('events');
            $participants_table = $this->database->get_table_name('participants');
            $users_table = $wpdb->users;

            // Récupérer tous les scans validés (quotas scannés)
            $results = $this->database->get_results(
                "SELECT p.event_id, e.name as event_name, s.scanned_by, u.display_name as scanner_name, s.scanned_at
                 FROM $scans_table s
                 JOIN $participants_table p ON s.participant_id = p.id
                 JOIN $events_table e ON p.event_id = e.id
                 LEFT JOIN $users_table u ON s.scanned_by = u.ID
                 WHERE s.scanned_by IS NOT NULL
                 ORDER BY s.scanned_at ASC"
            );

            // Préparer les données pour le graphique (événement > scanneur > 10 minutes)
            $data = [];
            $events = [];
            $scanners = [];
            $time_slots = [];
            $total_by_event_slot = []; // Nouveau : total par événement et créneau

            foreach ($results as $row) {
                $event = $row->event_name;
                $scanner = $row->scanner_name ?: 'Inconnu';
                $datetime = strtotime($row->scanned_at);
                $slot = date('d/m H:i', floor($datetime / 600) * 600); // Arrondi à 10 minutes (600 secondes)
                if (!in_array($event, $events)) $events[] = $event;
                if (!in_array($scanner, $scanners)) $scanners[] = $scanner;
                if (!in_array($slot, $time_slots)) $time_slots[] = $slot;
                $data[$event][$scanner][$slot] = ($data[$event][$scanner][$slot] ?? 0) + 1;
                
                // Calculer le total par événement et créneau
                $total_by_event_slot[$event][$slot] = ($total_by_event_slot[$event][$slot] ?? 0) + 1;
            }
            sort($time_slots);

            // Trier les événements : le plus récent en haut, le plus ancien en bas
            $event_dates = [];
            $events_rows = $this->database->get_results(
                "SELECT id, name, date_start FROM $events_table"
            );
            foreach ($events_rows as $er) {
                $event_dates[$er->name] = $er->date_start;
            }
            usort($events, function($a, $b) use ($event_dates) {
                $da = strtotime($event_dates[$a] ?? '1970-01-01');
                $db = strtotime($event_dates[$b] ?? '1970-01-01');
                return $db <=> $da; // DESC : plus récent d'abord
            });

            echo '<div class="wrap qr-kermesse-admin">';
            echo '<h1><span class="dashicons dashicons-chart-bar"></span> Statistiques avancées (quotas scannés par événement, demi-heure, scanneur)</h1>';
            echo '<p>Nombre de quotas scannés par événement, par demi-heure et par utilisateur scanneur.</p>';
            echo '<div style="margin-bottom:24px;color:#888;font-size:0.98em;">Chaque graphique représente un événement. L’axe X = créneaux de 30 min, l’axe Y = nombre de quotas scannés. Couleurs = scanneurs.</div>';
            echo '<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>';
            
            if (empty($events) || empty($scanners) || empty($time_slots)) {
                echo '<div class="qr-kermesse-card" style="background: #fff; border: 1px solid #e3e6ea; border-radius: 12px; padding: 30px; text-align: center;">';
                echo '<span class="dashicons dashicons-chart-bar" style="font-size: 64px; color: #c3c4c7; margin-bottom: 20px; display: block;"></span>';
                echo '<h3 style="color: #1d2327; margin-bottom: 12px;">Aucune donnée disponible</h3>';
                echo '<p style="color: #646970;">Aucune donnée de scan trouvée pour afficher les graphiques. Les statistiques apparaîtront dès que des participants seront scannés.</p>';
                echo '</div>';
            } else {
                
                foreach ($events as $event) {
                    $chart_id = 'qr_stats_chart_' . md5($event);
                    echo '<div class="qr-kermesse-card" style="background: #fff; border: 1px solid #e3e6ea; border-radius: 12px; padding: 30px; margin-bottom: 30px; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">';
                    echo '<h2 style="margin: 0 0 20px 0; color: #1d2327; font-size: 20px; display: flex; align-items: center; gap: 10px;"><span class="dashicons dashicons-calendar-alt" style="color: #667eea;"></span>' . esc_html($event) . '</h2>';
                    echo '<div style="background: #f8f9fa; border-radius: 8px; padding: 15px; margin-bottom: 20px; border-left: 4px solid #667eea;">';
                    echo '<div style="display: flex; align-items: center; gap: 20px; font-size: 13px; color: #646970;">';
                    echo '<div style="display: flex; align-items: center; gap: 8px;"><div style="width: 16px; height: 16px; background: #667eea; border-radius: 2px;"></div> Barres = Scans par scanneur</div>';
                    echo '<div style="display: flex; align-items: center; gap: 8px;"><div style="width: 16px; height: 3px; background: #212529; border-radius: 2px;"></div> Courbe = Total cumulé depuis le début</div>';
                    echo '</div>';
                    echo '</div>';
                    echo '<div style="position: relative; height: 400px;">';
                    echo '<canvas id="' . $chart_id . '"></canvas>';
                    echo '</div>';
                    
                    $datasets = [];
                    // Palette de couleurs pour les scanners
                    $scanner_colors = [
                        '#667eea', // Bleu principal
                        '#764ba2', // Violet
                        '#f093fb', // Rose
                        '#4ecdc4', // Turquoise
                        '#45b7d1', // Bleu clair
                        '#96ceb4', // Vert menthe
                        '#feca57', // Jaune
                        '#ff9ff3', // Rose clair
                        '#54a0ff', // Bleu vif
                        '#5f27cd', // Violet foncé
                        '#00d2d3', // Cyan
                        '#ff9f43', // Orange
                        '#3742fa', // Bleu indigo
                        '#2f3542', // Gris foncé
                        '#ff3838'  // Rouge
                    ];
                    
                    // Ajouter les datasets des scanners (barres)
                    $scanner_index = 0;
                    foreach ($scanners as $scanner) {
                        $values = [];
                        foreach ($time_slots as $slot) {
                            $values[] = isset($data[$event][$scanner][$slot]) ? $data[$event][$scanner][$slot] : 0;
                        }
                        $color = $scanner_colors[$scanner_index % count($scanner_colors)];
                        $datasets[] = [
                            'label' => $scanner,
                            'data' => $values,
                            'backgroundColor' => $color,
                            'borderColor' => $color,
                            'borderWidth' => 1,
                            'borderRadius' => 4,
                            'borderSkipped' => false,
                            'type' => 'bar'
                        ];
                        $scanner_index++;
                    }
                    
                    // Ajouter le dataset du quota total cumulé (courbe)
                    $total_values = [];
                    $cumulative_total = 0;
                    foreach ($time_slots as $slot) {
                        $slot_total = isset($total_by_event_slot[$event][$slot]) ? $total_by_event_slot[$event][$slot] : 0;
                        $cumulative_total += $slot_total;
                        $total_values[] = $cumulative_total;
                    }
                    
                    $datasets[] = [
                        'label' => 'Total Cumulé',
                        'data' => $total_values,
                        'type' => 'line',
                        'backgroundColor' => 'rgba(33, 37, 41, 0.1)',
                        'borderColor' => '#212529',
                        'borderWidth' => 3,
                        'fill' => false,
                        'tension' => 0.4,
                        'pointBackgroundColor' => '#212529',
                        'pointBorderColor' => '#ffffff',
                        'pointBorderWidth' => 2,
                        'pointRadius' => 5,
                        'pointHoverRadius' => 7,
                        'order' => 0, // Afficher en premier plan
                        'yAxisID' => 'y1' // Utiliser l'axe Y secondaire
                    ];
                    
                    echo '<script>
                    document.addEventListener("DOMContentLoaded", function() {
                        var ctx = document.getElementById("' . $chart_id . '");
                        if (ctx) {
                            new Chart(ctx, {
                                type: "bar",
                                data: {
                                    labels: ' . json_encode($time_slots) . ',
                                    datasets: ' . json_encode($datasets) . '
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    plugins: {
                                        legend: {
                                            position: "top",
                                            labels: {
                                                usePointStyle: true,
                                                padding: 20,
                                                font: {
                                                    size: 12,
                                                    weight: "500"
                                                }
                                            }
                                        },
                                        tooltip: {
                                            mode: "index",
                                            intersect: false,
                                            backgroundColor: "rgba(0,0,0,0.8)",
                                            titleColor: "#fff",
                                            bodyColor: "#fff",
                                            borderColor: "#667eea",
                                            borderWidth: 1,
                                            cornerRadius: 8,
                                            displayColors: true,
                                            callbacks: {
                                                title: function(context) {
                                                    return "Créneau: " + context[0].label;
                                                },
                                                label: function(context) {
                                                    if (context.dataset.label === "Total Cumulé") {
                                                        return "📈 " + context.dataset.label + ": " + context.parsed.y + " participant" + (context.parsed.y > 1 ? "s" : "") + " total";
                                                    } else {
                                                        return "👤 " + context.dataset.label + ": " + context.parsed.y + " scan" + (context.parsed.y > 1 ? "s" : "") + " ce créneau";
                                                    }
                                                }
                                            }
                                        }
                                    },
                                    scales: {
                                        x: {
                                            title: {
                                                display: true, 
                                                text: "Créneaux de 10 minutes",
                                                font: {size: 14, weight: "bold"},
                                                color: "#333"
                                            },
                                            grid: {
                                                display: false
                                            },
                                            ticks: {
                                                maxRotation: 45,
                                                minRotation: 0
                                            }
                                        },
                                        y: {
                                            type: "linear",
                                            display: true,
                                            position: "left",
                                            title: {
                                                display: true, 
                                                text: "Scans par créneau",
                                                font: {size: 14, weight: "bold"},
                                                color: "#333"
                                            },
                                            beginAtZero: true,
                                            grid: {
                                                color: "rgba(0,0,0,0.1)"
                                            },
                                            ticks: {
                                                precision: 0
                                            }
                                        },
                                        y1: {
                                            type: "linear",
                                            display: true,
                                            position: "right",
                                            title: {
                                                display: true, 
                                                text: "Total cumulé",
                                                font: {size: 14, weight: "bold"},
                                                color: "#212529"
                                            },
                                            beginAtZero: true,
                                            grid: {
                                                drawOnChartArea: false
                                            },
                                            ticks: {
                                                precision: 0,
                                                color: "#212529"
                                            }
                                        }
                                    },
                                    interaction: {
                                        mode: "index",
                                        intersect: false
                                    },
                                    animation: {
                                        duration: 1000,
                                        easing: "easeInOutQuart"
                                    },
                                    layout: {
                                        padding: {
                                            top: 10,
                                            bottom: 10
                                        }
                                    },
                                    elements: {
                                        line: {
                                            tension: 0.4
                                        },
                                        point: {
                                            radius: 4,
                                            hoverRadius: 6
                                        }
                                    }
                                }
                            });
                        }
                    });
                    </script>';
                    echo '</div>';
                }
            }
            echo '</div>';
        }
    }
}

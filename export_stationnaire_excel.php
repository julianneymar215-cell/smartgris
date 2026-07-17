<?php declare(strict_types=1);
ob_start();

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/excel_helper.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';

requireRole(['stationnaire', 'admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$module = stationnaireResolveModule(get('module'), 'irrigation');
[$dateDebut, $dateFin] = stationnaireResolveDateRange(get('date_debut'), get('date_fin'));

if ($module === 'irrigation') {
    // Fetch all records for the selected period
    $stmt = $pdo->prepare('SELECT date_irrigation, serre, secteur, bassin, irrigation_numero, duree_minutes, ec_apport, ph_apport, ec_drainage, ph_drainage, apport, drainage, tensiometre, responsable, observation
        FROM stationnaire_irrigations
        WHERE societe_id = ? AND date_irrigation BETWEEN ? AND ?
        ORDER BY date_irrigation ASC, serre ASC, id ASC');
    $stmt->execute([$societeId, $dateDebut, $dateFin]);
    $rows = $stmt->fetchAll();

    // Group by Date first, then by Serre
    $groupedData = [];
    foreach ($rows as $row) {
        $date = $row['date_irrigation'];
        $serre = $row['serre'];
        
        if (!isset($groupedData[$date])) {
            $groupedData[$date] = [
                'date' => $date,
                'bassin' => $row['bassin'] ?: 'Bassin A',
                'serres' => []
            ];
        }
        
        if (!isset($groupedData[$date]['serres'][$serre])) {
            $groupedData[$date]['serres'][$serre] = [
                'serre' => $serre,
                'secteur' => $row['secteur'],
                'cycles' => [],
                'ec_app_sum' => 0, 'ec_app_count' => 0,
                'ph_app_sum' => 0, 'ph_app_count' => 0,
                'ec_dr_sum' => 0, 'ec_dr_count' => 0,
                'ph_dr_sum' => 0, 'ph_dr_count' => 0,
            ];
        }

        // Parse cycle number
        $cycleNum = 1;
        if (preg_match('/(\d+)/', $row['irrigation_numero'], $m)) {
            $cycleNum = (int) $m[1];
        }

        $groupedData[$date]['serres'][$serre]['cycles'][$cycleNum] = [
            'duree' => (int) $row['duree_minutes'],
            'apport' => (float) $row['apport'],
            'drainage' => (float) $row['drainage'],
            'tensiometre' => (float) ($row['tensiometre'] ?? 0.0)
        ];

        if ((float)$row['ec_apport'] > 0) {
            $groupedData[$date]['serres'][$serre]['ec_app_sum'] += (float)$row['ec_apport'];
            $groupedData[$date]['serres'][$serre]['ec_app_count']++;
        }
        if ((float)$row['ph_apport'] > 0) {
            $groupedData[$date]['serres'][$serre]['ph_app_sum'] += (float)$row['ph_apport'];
            $groupedData[$date]['serres'][$serre]['ph_app_count']++;
        }
        if ((float)$row['ec_drainage'] > 0) {
            $groupedData[$date]['serres'][$serre]['ec_dr_sum'] += (float)$row['ec_drainage'];
            $groupedData[$date]['serres'][$serre]['ec_dr_count']++;
        }
        if ((float)$row['ph_drainage'] > 0) {
            $groupedData[$date]['serres'][$serre]['ph_dr_sum'] += (float)$row['ph_drainage'];
            $groupedData[$date]['serres'][$serre]['ph_dr_count']++;
        }
    }

    $filename = 'Export_Suivi_Irrigation_' . date('Ymd_His') . '.xls';
    if (ob_get_length()) {
        ob_clean();
    }
    excelSendHeaders($filename);

    // Document Start
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
    echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
        . ' xmlns:o="urn:schemas-microsoft-com:office:office"'
        . ' xmlns:x="urn:schemas-microsoft-com:office:excel"'
        . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"'
        . ' xmlns:html="http://www.w3.org/TR/REC-html40">' . "\n";
    echo '<Styles>' . "\n";
    echo '<Style ss:ID="Default"><Alignment ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/></Borders></Style>' . "\n";
    echo '<Style ss:ID="title-bar"><Font ss:Bold="1" ss:Size="12"/><Alignment ss:Horizontal="Center" ss:Vertical="Center"/></Style>' . "\n";
    echo '<Style ss:ID="blue-hdr"><Interior ss:Color="#D9E1F2" ss:Pattern="Solid"/><Font ss:Bold="1" ss:Color="#1F4E78"/><Alignment ss:Horizontal="Center" ss:Vertical="Center"/></Style>' . "\n";
    echo '<Style ss:ID="green-hdr"><Interior ss:Color="#E2EFDA" ss:Pattern="Solid"/><Font ss:Bold="1" ss:Color="#375623"/><Alignment ss:Horizontal="Center" ss:Vertical="Center"/></Style>' . "\n";
    echo '<Style ss:ID="label-bold"><Font ss:Bold="1"/><Alignment ss:Horizontal="Left"/></Style>' . "\n";
    echo '<Style ss:ID="center-bold"><Font ss:Bold="1"/><Alignment ss:Horizontal="Center"/></Style>' . "\n";
    echo '<Style ss:ID="num-fmt"><Alignment ss:Horizontal="Right"/><NumberFormat ss:Format="0.00"/></Style>' . "\n";
    echo '<Style ss:ID="pct-fmt"><Font ss:Bold="1"/><Alignment ss:Horizontal="Right"/><NumberFormat ss:Format="0.0%"/></Style>' . "\n";
    echo '</Styles>' . "\n";

    echo '<Worksheet ss:Name="Suivi journalier"><Table>' . "\n";

    // Column widths
    echo '<Column ss:Width="80"/>'; // Serre label
    echo '<Column ss:Width="80"/>'; // Secteur label
    echo '<Column ss:Width="100"/>'; // Row type label
    for ($i = 1; $i <= 10; $i++) {
        echo '<Column ss:Width="60"/>'; // Cycles 1 to 10
    }
    echo '<Column ss:Width="40"/>'; // Gap
    echo '<Column ss:Width="60"/>'; // Param Label
    echo '<Column ss:Width="60"/>'; // EC
    echo '<Column ss:Width="60"/>'; // PH
    echo '<Column ss:Width="40"/>'; // Gap
    echo '<Column ss:Width="100"/>'; // Summary Label
    echo '<Column ss:Width="80"/>'; // Summary Value

    foreach ($groupedData as $dateVal => $dateGroup) {
        // Metadata header
        echo '<Row><Cell ss:StyleID="label-bold"><Data ss:Type="String">Ferme:</Data></Cell><Cell><Data ss:Type="String">Ferme Principale</Data></Cell></Row>';
        echo '<Row><Cell ss:StyleID="label-bold"><Data ss:Type="String">Date:</Data></Cell><Cell><Data ss:Type="String">' . date('d-m-Y', strtotime($dateVal)) . '</Data></Cell><Cell ss:Index="7" ss:StyleID="label-bold"><Data ss:Type="String">Bassin:</Data></Cell><Cell><Data ss:Type="String">' . excelEscape($dateGroup['bassin']) . '</Data></Cell></Row>';
        echo '<Row><Cell ss:StyleID="label-bold"><Data ss:Type="String">Source d\'eau:</Data></Cell><Cell><Data ss:Type="String">Forage/Dessalement</Data></Cell></Row>';
        echo '<Row ss:Height="20"></Row>';

        // Cycle headers row
        echo '<Row ss:Height="25">';
        echo '<Cell ss:StyleID="blue-hdr"><Data ss:Type="String">' . htmlspecialchars(_t('Serre')) . '</Data></Cell>';
        echo '<Cell ss:StyleID="blue-hdr"><Data ss:Type="String">' . htmlspecialchars(_t('Secteur')) . '</Data></Cell>';
        echo '<Cell ss:StyleID="blue-hdr"><Data ss:Type="String">' . htmlspecialchars(_t('Paramètres')) . '</Data></Cell>';
        for ($i = 1; $i <= 10; $i++) {
            echo '<Cell ss:StyleID="blue-hdr"><Data ss:Type="String">' . $i . '</Data></Cell>';
        }
        echo '<Cell ss:Index="15" ss:StyleID="green-hdr"><Data ss:Type="String">S-EC-PH</Data></Cell>';
        echo '<Cell ss:StyleID="green-hdr"><Data ss:Type="String">' . htmlspecialchars(_t('EC')) . '</Data></Cell>';
        echo '<Cell ss:StyleID="green-hdr"><Data ss:Type="String">' . htmlspecialchars(_t('PH')) . '</Data></Cell>';
        
        echo '<Cell ss:Index="19" ss:StyleID="blue-hdr"><Data ss:Type="String">Récapitulatif</Data></Cell>';
        echo '<Cell ss:StyleID="blue-hdr"><Data ss:Type="String">Valeur</Data></Cell>';
        echo '</Row>';

        for ($s = 1; $s <= 10; $s++) {
            $serreVal = _t('Serre') . $s;
            $serreData = $dateGroup['serres'][$serreVal] ?? null;
            $secteurVal = $serreData ? $serreData['secteur'] : 'Gen';
            
            // Calculate averages
            $avgEcApp = ($serreData && $serreData['ec_app_count'] > 0) ? $serreData['ec_app_sum'] / $serreData['ec_app_count'] : 0.0;
            $avgPhApp = ($serreData && $serreData['ph_app_count'] > 0) ? $serreData['ph_app_sum'] / $serreData['ph_app_count'] : 0.0;
            $avgEcDr = ($serreData && $serreData['ec_dr_count'] > 0) ? $serreData['ec_dr_sum'] / $serreData['ec_dr_count'] : 0.0;
            $avgPhDr = ($serreData && $serreData['ph_dr_count'] > 0) ? $serreData['ph_dr_sum'] / $serreData['ph_dr_count'] : 0.0;

            // Calculate totals for recap
            $totApp = 0.0;
            $totDr = 0.0;
            if ($serreData) {
                foreach ($serreData['cycles'] as $c) {
                    $totApp += $c['apport'];
                    $totDr += $c['drainage'];
                }
            }
            $totPct = $totApp > 0 ? $totDr / $totApp : 0.0;

            // Row 1: Valeur tensiomètre
            echo '<Row>';
            echo '<Cell ss:MergeDown="4" ss:StyleID="center-bold"><Data ss:Type="String">' . excelEscape($serreVal) . '</Data></Cell>';
            echo '<Cell ss:MergeDown="4" ss:StyleID="center-bold"><Data ss:Type="String">' . excelEscape($secteurVal) . '</Data></Cell>';
            echo '<Cell><Data ss:Type="String">Valeur tensiomètre</Data></Cell>';
            for ($i = 1; $i <= 10; $i++) {
                $tVal = ($serreData && isset($serreData['cycles'][$i])) ? $serreData['cycles'][$i]['tensiometre'] : 0.0;
                echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $tVal . '</Data></Cell>';
            }
            // S-EC-PH APP
            echo '<Cell ss:Index="15" ss:StyleID="label-bold"><Data ss:Type="String">APP</Data></Cell>';
            echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $avgEcApp . '</Data></Cell>';
            echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $avgPhApp . '</Data></Cell>';
            // Recap: Total Apport
            echo '<Cell ss:Index="19" ss:StyleID="label-bold"><Data ss:Type="String">' . excelEscape($serreVal) . ' TOTAL APPORT</Data></Cell>';
            echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $totApp . '</Data></Cell>';
            echo '</Row>';

            // Row 2: Durée
            echo '<Row>';
            echo '<Cell ss:Index="3"><Data ss:Type="String">Durée</Data></Cell>';
            for ($i = 1; $i <= 10; $i++) {
                $val = ($serreData && isset($serreData['cycles'][$i])) ? $serreData['cycles'][$i]['duree'] : 0;
                echo '<Cell><Data ss:Type="Number">' . $val . '</Data></Cell>';
            }
            // S-EC-PH DR
            echo '<Cell ss:Index="15" ss:StyleID="label-bold"><Data ss:Type="String">DR</Data></Cell>';
            echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $avgEcDr . '</Data></Cell>';
            echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $avgPhDr . '</Data></Cell>';
            // Recap: Total Drainage
            echo '<Cell ss:Index="19" ss:StyleID="label-bold"><Data ss:Type="String">' . excelEscape($serreVal) . ' TOTAL DRAINAGE</Data></Cell>';
            echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $totDr . '</Data></Cell>';
            echo '</Row>';

            // Row 3: Volume Apport
            echo '<Row>';
            echo '<Cell ss:Index="3"><Data ss:Type="String">Volume Apport</Data></Cell>';
            for ($i = 1; $i <= 10; $i++) {
                $val = ($serreData && isset($serreData['cycles'][$i])) ? $serreData['cycles'][$i]['apport'] : 0.0;
                echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $val . '</Data></Cell>';
            }
            // S-EC-PH DELTA
            $deltaEc = $avgEcDr - $avgEcApp;
            $deltaPh = ($avgPhApp > 0 && $avgPhDr > 0) ? $avgPhDr - $avgPhApp : 0.0;
            echo '<Cell ss:Index="15" ss:StyleID="label-bold"><Data ss:Type="String">DELTA</Data></Cell>';
            echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $deltaEc . '</Data></Cell>';
            if ($avgPhApp > 0 && $avgPhDr > 0) {
                echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $deltaPh . '</Data></Cell>';
            } else {
                echo '<Cell><Data ss:Type="String"></Data></Cell>';
            }
            // Recap: Total %
            echo '<Cell ss:Index="19" ss:StyleID="label-bold"><Data ss:Type="String">' . excelEscape($serreVal) . ' TOTAL %</Data></Cell>';
            echo '<Cell ss:StyleID="pct-fmt"><Data ss:Type="Number">' . $totPct . '</Data></Cell>';
            echo '</Row>';

            // Row 4: Volume Drainage
            echo '<Row>';
            echo '<Cell ss:Index="3"><Data ss:Type="String">Volume Drainage</Data></Cell>';
            for ($i = 1; $i <= 10; $i++) {
                $val = ($serreData && isset($serreData['cycles'][$i])) ? $serreData['cycles'][$i]['drainage'] : 0.0;
                echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . $val . '</Data></Cell>';
            }
            echo '</Row>';

            // Row 5: % Drainage
            echo '<Row>';
            echo '<Cell ss:Index="3" ss:StyleID="label-bold"><Data ss:Type="String">% Drainage</Data></Cell>';
            for ($i = 1; $i <= 10; $i++) {
                $app = ($serreData && isset($serreData['cycles'][$i])) ? $serreData['cycles'][$i]['apport'] : 0.0;
                $dr = ($serreData && isset($serreData['cycles'][$i])) ? $serreData['cycles'][$i]['drainage'] : 0.0;
                $pct = $app > 0 ? $dr / $app : 0.0;
                echo '<Cell ss:StyleID="pct-fmt"><Data ss:Type="Number">' . $pct . '</Data></Cell>';
            }
            echo '</Row>';
            
            // Row gap between greenhouses
            echo '<Row ss:Height="15"></Row>';
        }

        // Row gap between dates
        echo '<Row ss:Height="25"></Row>';
    }

    echo '</Table></Worksheet></Workbook>';
} else {
    // Fetch all records for the selected period
    $stmt = $pdo->prepare('SELECT date_melange, nom_produit, bag_a, bag_b, bag_acide, irrigation, puits, desalement, responsable, observation
        FROM stationnaire_melanges
        WHERE societe_id = ? AND date_melange BETWEEN ? AND ?
        ORDER BY date_melange ASC, id ASC');
    $stmt->execute([$societeId, $dateDebut, $dateFin]);
    $rows = $stmt->fetchAll();

    $filename = 'Export_Suivi_Melange_Conso_' . date('Ymd_His') . '.xls';
    if (ob_get_length()) {
        ob_clean();
    }
    excelSendHeaders($filename);

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
    echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
        . ' xmlns:o="urn:schemas-microsoft-com:office:office"'
        . ' xmlns:x="urn:schemas-microsoft-com:office:excel"'
        . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"'
        . ' xmlns:html="http://www.w3.org/TR/REC-html40">' . "\n";
    echo '<Styles>' . "\n";
    echo '<Style ss:ID="Default"><Alignment ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="10"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/></Borders></Style>' . "\n";
    echo '<Style ss:ID="green-title"><Interior ss:Color="#C6EFCE" ss:Pattern="Solid"/><Font ss:Bold="1" ss:Color="#006100" ss:Size="12"/><Alignment ss:Horizontal="Center" ss:Vertical="Center"/></Style>' . "\n";
    echo '<Style ss:ID="blue-title"><Interior ss:Color="#8EA9DB" ss:Pattern="Solid"/><Font ss:Bold="1" ss:Color="#1F4E78" ss:Size="12"/><Alignment ss:Horizontal="Center" ss:Vertical="Center"/></Style>' . "\n";
    echo '<Style ss:ID="green-hdr"><Interior ss:Color="#E2EFDA" ss:Pattern="Solid"/><Font ss:Bold="1" ss:Color="#375623" ss:Size="10"/><Alignment ss:Horizontal="Center" ss:Vertical="Center"/></Style>' . "\n";
    echo '<Style ss:ID="blue-hdr"><Interior ss:Color="#D9E1F2" ss:Pattern="Solid"/><Font ss:Bold="1" ss:Color="#1F4E78" ss:Size="10"/><Alignment ss:Horizontal="Center" ss:Vertical="Center"/></Style>' . "\n";
    echo '<Style ss:ID="num-fmt"><Alignment ss:Horizontal="Right"/><NumberFormat ss:Format="0.00"/></Style>' . "\n";
    echo '</Styles>' . "\n";

    echo '<Worksheet ss:Name="SUIVI COSOMATION"><Table>' . "\n";
    
    // Column widths
    echo '<Column ss:Width="80"/>'; // Date Melange
    echo '<Column ss:Width="120"/>'; // Nom de Produit
    echo '<Column ss:Width="70"/>'; // BAC A
    echo '<Column ss:Width="70"/>'; // BAC B
    echo '<Column ss:Width="70"/>'; // BAC ACIDE
    echo '<Column ss:Width="40"/>'; // Gap column
    echo '<Column ss:Width="80"/>'; // Date Conso
    echo '<Column ss:Width="85"/>'; // Irrigation
    echo '<Column ss:Width="85"/>'; // Puit
    echo '<Column ss:Width="85"/>'; // Desalement

    // Main headers (Row 2 in template)
    echo '<Row ss:Height="25">';
    echo '<Cell ss:Index="2" ss:MergeAcross="3" ss:StyleID="green-title"><Data ss:Type="String">SUIVI MILANGE ANGRIE</Data></Cell>';
    echo '<Cell ss:Index="8" ss:MergeAcross="2" ss:StyleID="blue-title"><Data ss:Type="String">SUIVI CONSOMATION D\'EAU</Data></Cell>';
    echo '</Row>';

    // Secondary headers (Row 4 in template)
    echo '<Row ss:Height="20">';
    echo '<Cell ss:StyleID="green-hdr"><Data ss:Type="String">date</Data></Cell>';
    echo '<Cell ss:StyleID="green-hdr"><Data ss:Type="String">Nom de Produit</Data></Cell>';
    echo '<Cell ss:StyleID="green-hdr"><Data ss:Type="String">BAC A</Data></Cell>';
    echo '<Cell ss:StyleID="green-hdr"><Data ss:Type="String">BAC B</Data></Cell>';
    echo '<Cell ss:StyleID="green-hdr"><Data ss:Type="String">BAC ACIDE</Data></Cell>';
    
    echo '<Cell ss:Index="7" ss:StyleID="blue-hdr"><Data ss:Type="String">DATE</Data></Cell>';
    echo '<Cell ss:StyleID="blue-hdr"><Data ss:Type="String">IRRIGATION</Data></Cell>';
    echo '<Cell ss:StyleID="blue-hdr"><Data ss:Type="String">PUIT</Data></Cell>';
    echo '<Cell ss:StyleID="blue-hdr"><Data ss:Type="String">DESALEMENT</Data></Cell>';
    echo '</Row>';

    // Data rows
    foreach ($rows as $row) {
        $formattedDate = date('Y-m-d', strtotime($row['date_melange']));
        
        echo '<Row>';
        echo '<Cell><Data ss:Type="String">' . $formattedDate . '</Data></Cell>';
        echo '<Cell><Data ss:Type="String">' . excelEscape($row['nom_produit'] ?? '') . '</Data></Cell>';
        echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . (float)$row['bag_a'] . '</Data></Cell>';
        echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . (float)$row['bag_b'] . '</Data></Cell>';
        echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . (float)$row['bag_acide'] . '</Data></Cell>';
        
        echo '<Cell ss:Index="7"><Data ss:Type="String">' . $formattedDate . '</Data></Cell>';
        echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . (float)$row['irrigation'] . '</Data></Cell>';
        echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . (float)$row['puits'] . '</Data></Cell>';
        echo '<Cell ss:StyleID="num-fmt"><Data ss:Type="Number">' . (float)$row['desalement'] . '</Data></Cell>';
        echo '</Row>';
    }

    echo '</Table></Worksheet></Workbook>';
}

recordAction($pdo, 'stationnaire_' . $module, 'export_excel', sprintf('Export Excel structuré du %s au %s.', $dateDebut, $dateFin));


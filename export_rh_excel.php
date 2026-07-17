<?php declare(strict_types=1);
ob_start();

require_once __DIR__ . '/includes/auth.php';
requireRole(['rh', 'admin']);

$pdo = getPDO();
$societeId = societeIdOrFail();

$periode = get('periode', '1');
$mois = get('mois', date('Y-m'));

list($annee, $moisNum) = explode('-', $mois);
$dernierJourMois = (int)date('t', strtotime($mois . '-01'));

if ($periode === '1') {
    $dateDebut = $annee . '-' . $moisNum . '-01';
    $dateFin = $annee . '-' . $moisNum . '-15';
    $joursRange = range(1, 15);
} elseif ($periode === '2') {
    $dateDebut = $annee . '-' . $moisNum . '-16';
    $dateFin = date('Y-m-t', strtotime($mois . '-01'));
    $joursRange = range(16, $dernierJourMois);
} elseif (str_starts_with($periode, 'd-')) {
    $day = (int)substr($periode, 2);
    if ($day < 1) $day = 1;
    if ($day > $dernierJourMois) $day = $dernierJourMois;
    $dateDebut = sprintf('%s-%s-%02d', $annee, $moisNum, $day);
    $dateFin = $dateDebut;
    $joursRange = [$day];
} else {
    $dateDebut = $annee . '-' . $moisNum . '-01';
    $dateFin = $annee . '-' . $moisNum . '-15';
    $joursRange = range(1, 15);
}

// Fetch all active employees
$stmt = $pdo->prepare('SELECT id, nom, prenom, matricule, numero_badge FROM employes WHERE societe_id = ? ORDER BY nom, prenom');
$stmt->execute([$societeId]);
$activeEmployes = $stmt->fetchAll();

$totauxParEmploye = [];
foreach ($activeEmployes as $e) {
    $totauxParEmploye[$e['id']] = [
        'nom' => $e['nom'],
        'prenom' => $e['prenom'],
        'matricule' => $e['matricule'],
        'numero_badge' => $e['numero_badge'],
        'heures_normales' => 0,
        'heures_supplementaires' => 0,
        'salaire_total' => 0,
        'jours_travailles' => 0,
        'jours' => []
    ];
}

// Fetch all pointages
$stmt = $pdo->prepare('SELECT * FROM pointages WHERE societe_id = ? AND date_pointage BETWEEN ? AND ?');
$stmt->execute([$societeId, $dateDebut, $dateFin]);
$pointages = $stmt->fetchAll();

// Group by employee
foreach ($pointages as $p) {
    $empId = $p['employe_id'];
    if (!isset($totauxParEmploye[$empId])) {
        continue;
    }
    
    $totauxParEmploye[$empId]['heures_supplementaires'] += (float)$p['heures_supplementaires'];
    $totauxParEmploye[$empId]['salaire_total'] += (float)$p['salaire_journalier'];
    
    $jourNum = (int)date('j', strtotime($p['date_pointage']));
    $totauxParEmploye[$empId]['jours'][$jourNum] = (float)$p['heures_travaillees'];
}

// Post-calculate presence counts and normal hours
foreach ($totauxParEmploye as $empId => $data) {
    $presentDays = 0;
    foreach ($data['jours'] as $jVal) {
        if ($jVal > 0) {
            $presentDays++;
        }
    }
    $totauxParEmploye[$empId]['jours_travailles'] = $presentDays;
    $totauxParEmploye[$empId]['heures_normales'] = $presentDays * 8;
    $totauxParEmploye[$empId]['total_heures'] = $totauxParEmploye[$empId]['heures_normales'] + $totauxParEmploye[$empId]['heures_supplementaires'];
}

// Calculate general totals
$totalEmployes = count($totauxParEmploye);
$totalJours = 0;
$totalHN = 0;
$totalHS = 0;
$totalGlobalHeures = 0;
$totalSalaire = 0;

foreach ($totauxParEmploye as $emp) {
    $totalJours += $emp['jours_travailles'];
    $totalHN += $emp['heures_normales'];
    $totalHS += $emp['heures_supplementaires'];
    $totalGlobalHeures += $emp['total_heures'];
    $totalSalaire += $emp['salaire_total'];
}

$nombreJours = count($joursRange);
$nombreColonnes = 3 + $nombreJours + 5; // Nom, Matricule, Badge + Days + Jours trav, HN, HS, Total H, Salaire

if (ob_get_length()) {
    ob_clean();
}

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="feuille_presence_' . $mois . '_periode_' . $periode . '.xls"');
header('Cache-Control: max-age=0');
header('Pragma: public');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
    . ' xmlns:o="urn:schemas-microsoft-com:office:office"'
    . ' xmlns:x="urn:schemas-microsoft-com:office:excel"'
    . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"'
    . ' xmlns:html="http://www.w3.org/TR/REC-html40">' . "\n";
echo '<DocumentProperties xmlns="urn:schemas-microsoft-com:office:office">'
    . '<Title>Feuille de Présence RH</Title>'
    . '</DocumentProperties>' . "\n";

echo '<Styles>
   <Style ss:ID="Default" ss:Name="Normal">
    <Alignment ss:Vertical="Center"/>
    <Borders>
     <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#D1D5DB"/>
     <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#D1D5DB"/>
     <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#D1D5DB"/>
     <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#D1D5DB"/>
    </Borders>
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#374151"/>
    <Interior/>
   </Style>
   <Style ss:ID="Title">
    <Font ss:FontName="Calibri" ss:Size="18" ss:Bold="1" ss:Color="#FFFFFF"/>
    <Interior ss:Color="#1E3A8A" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="Subtitle">
    <Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#4B5563"/>
    <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="Header">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#FFFFFF" ss:Bold="1"/>
    <Interior ss:Color="#1D4ED8" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Center" ss:Vertical="Center" ss:WrapText="1"/>
    <Borders>
     <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#1E40AF"/>
     <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#1E40AF"/>
     <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#1E40AF"/>
     <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#1E40AF"/>
    </Borders>
   </Style>
   <Style ss:ID="TextLeft">
    <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="TextLeftAlt">
    <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>
    <Interior ss:Color="#F3F4F6" ss:Pattern="Solid"/>
   </Style>
   <Style ss:ID="TextCenter">
    <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="TextCenterAlt">
    <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
    <Interior ss:Color="#F3F4F6" ss:Pattern="Solid"/>
   </Style>
   <Style ss:ID="Present">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#15803D" ss:Bold="1"/>
    <Interior ss:Color="#DCFCE7" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="Absent">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#B91C1C" ss:Bold="1"/>
    <Interior ss:Color="#FEE2E2" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="HN">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#1E40AF" ss:Bold="1"/>
    <Interior ss:Color="#DBEAFE" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="HNAlt">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#1E40AF" ss:Bold="1"/>
    <Interior ss:Color="#BFDBFE" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="HS">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#854D0E" ss:Bold="1"/>
    <Interior ss:Color="#FEF9C3" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="HSAlt">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#854D0E" ss:Bold="1"/>
    <Interior ss:Color="#FEF08A" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="Salaire">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#FFFFFF" ss:Bold="1"/>
    <Interior ss:Color="#166534" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Right" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="TotalRow">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#FFFFFF" ss:Bold="1"/>
    <Interior ss:Color="#374151" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="TotalRowLeft">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#FFFFFF" ss:Bold="1"/>
    <Interior ss:Color="#374151" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>
   </Style>
   <Style ss:ID="TotalRowRight">
    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#FFFFFF" ss:Bold="1"/>
    <Interior ss:Color="#374151" ss:Pattern="Solid"/>
    <Alignment ss:Horizontal="Right" ss:Vertical="Center"/>
   </Style>
  </Styles>' . "\n";

echo '<Worksheet ss:Name="Feuille de Présence">' . "\n";
echo ' <Table>' . "\n";

// Define column configurations
echo '  <Column ss:Width="160"/>' . "\n"; // Nom
echo '  <Column ss:Width="90"/>' . "\n";  // Matricule
echo '  <Column ss:Width="90"/>' . "\n";  // Badge
for ($i = 0; $i < $nombreJours; $i++) {
    echo '  <Column ss:Width="40"/>' . "\n"; // Days columns
}
echo '  <Column ss:Width="100"/>' . "\n"; // Jours travaillés
echo '  <Column ss:Width="110"/>' . "\n"; // Heures normales
echo '  <Column ss:Width="130"/>' . "\n"; // Heures supp
echo '  <Column ss:Width="110"/>' . "\n"; // Total heures
echo '  <Column ss:Width="110"/>' . "\n"; // Salaire

// Title row
$titleMerge = $nombreColonnes - 1;
echo '  <Row ss:Height="40">' . "\n";
echo '   <Cell ss:MergeAcross="' . $titleMerge . '" ss:StyleID="Title"><Data ss:Type="String">FEUILLE DE PRÉSENCE</Data></Cell>' . "\n";
echo '  </Row>' . "\n";

// Subtitle block
echo '  <Row ss:Height="25">' . "\n";
$periodString = 'Période : ' . date('d/m/Y', strtotime($dateDebut)) . ' au ' . date('d/m/Y', strtotime($dateFin)) . '   |   Date export : ' . date('d/m/Y');
echo '   <Cell ss:MergeAcross="' . $titleMerge . '" ss:StyleID="Subtitle"><Data ss:Type="String">' . htmlspecialchars($periodString) . '</Data></Cell>' . "\n";
echo '  </Row>' . "\n";
echo '  <Row ss:Height="15"></Row>' . "\n";

// Table Headers
echo '  <Row ss:Height="30">' . "\n";
echo '   <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Nom')) . '</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Matricule')) . '</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Badge')) . '</Data></Cell>' . "\n";
foreach ($joursRange as $j) {
    echo '   <Cell ss:StyleID="Header"><Data ss:Type="String">J' . $j . '</Data></Cell>' . "\n";
}
echo '   <Cell ss:StyleID="Header"><Data ss:Type="String">Jours Travaillés</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="Header"><Data ss:Type="String">H. Normales</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="Header"><Data ss:Type="String">H. Supplémentaires</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="Header"><Data ss:Type="String">Total Heures</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="Header"><Data ss:Type="String">Total Période (' . count($joursRange) . 'j)</Data></Cell>' . "\n";
echo '  </Row>' . "\n";

// Rows per Employee
$index = 0;
foreach ($totauxParEmploye as $emp) {
    $isAlt = ($index % 2 === 1);
    $textStyle = $isAlt ? 'Alt' : '';
    
    echo '  <Row ss:Height="25">' . "\n";
    echo '   <Cell ss:StyleID="TextLeft' . $textStyle . '"><Data ss:Type="String">' . htmlspecialchars($emp['prenom'] . ' ' . $emp['nom']) . '</Data></Cell>' . "\n";
    echo '   <Cell ss:StyleID="TextCenter' . $textStyle . '"><Data ss:Type="String">' . htmlspecialchars((string)$emp['matricule']) . '</Data></Cell>' . "\n";
    echo '   <Cell ss:StyleID="TextCenter' . $textStyle . '"><Data ss:Type="String">' . htmlspecialchars((string)($emp['numero_badge'] ?? '-')) . '</Data></Cell>' . "\n";
    
    // Days
    foreach ($joursRange as $j) {
        if (isset($emp['jours'][$j]) && $emp['jours'][$j] > 0) {
            echo '   <Cell ss:StyleID="Present"><Data ss:Type="String">P</Data></Cell>' . "\n";
        } else {
            echo '   <Cell ss:StyleID="Absent"><Data ss:Type="String">A</Data></Cell>' . "\n";
        }
    }
    
    // Summary
    echo '   <Cell ss:StyleID="TextCenter' . $textStyle . '"><Data ss:Type="Number">' . (int)$emp['jours_travailles'] . '</Data></Cell>' . "\n";
    
    // HN / HS
    $hnStyle = $isAlt ? 'HNAlt' : 'HN';
    $hsStyle = $isAlt ? 'HSAlt' : 'HS';
    
    echo '   <Cell ss:StyleID="' . $hnStyle . '"><Data ss:Type="String">' . number_format((float)$emp['heures_normales'], 2, ',', ' ') . ' h</Data></Cell>' . "\n";
    echo '   <Cell ss:StyleID="' . $hsStyle . '"><Data ss:Type="String">' . number_format((float)$emp['heures_supplementaires'], 2, ',', ' ') . ' h</Data></Cell>' . "\n";
    echo '   <Cell ss:StyleID="TextCenter' . $textStyle . '"><Data ss:Type="String">' . number_format((float)$emp['total_heures'], 2, ',', ' ') . ' h</Data></Cell>' . "\n";
    echo '   <Cell ss:StyleID="Salaire"><Data ss:Type="String">' . number_format((float)$emp['salaire_total'], 2, ',', ' ') . ' DH</Data></Cell>' . "\n";
    
    echo '  </Row>' . "\n";
    $index++;
}

// Totals row at the bottom
echo '  <Row ss:Height="30">' . "\n";
echo '   <Cell ss:StyleID="TotalRowLeft"><Data ss:Type="String">TOTAL (' . $totalEmployes . ' employés)</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="TotalRow"><Data ss:Type="String"></Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="TotalRow"><Data ss:Type="String"></Data></Cell>' . "\n";

for ($i = 0; $i < $nombreJours; $i++) {
    echo '   <Cell ss:StyleID="TotalRow"><Data ss:Type="String"></Data></Cell>' . "\n";
}

echo '   <Cell ss:StyleID="TotalRow"><Data ss:Type="Number">' . (int)$totalJours . '</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="TotalRow"><Data ss:Type="String">' . number_format((float)$totalHN, 2, ',', ' ') . ' h</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="TotalRow"><Data ss:Type="String">' . number_format((float)$totalHS, 2, ',', ' ') . ' h</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="TotalRow"><Data ss:Type="String">' . number_format((float)$totalGlobalHeures, 2, ',', ' ') . ' h</Data></Cell>' . "\n";
echo '   <Cell ss:StyleID="TotalRowRight"><Data ss:Type="String">' . number_format((float)$totalSalaire, 2, ',', ' ') . ' DH</Data></Cell>' . "\n";
echo '  </Row>' . "\n";

echo ' </Table>' . "\n";
echo ' <WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel">' . "\n";
echo '  <PageSetup>' . "\n";
echo '   <Layout x:Orientation="Landscape"/>' . "\n";
echo '   <PageMargins x:Bottom="0.5" x:Left="0.5" x:Right="0.5" x:Top="0.5"/>' . "\n";
echo '  </PageSetup>' . "\n";
echo '  <FreezePanes/>' . "\n";
echo '  <FrozenNoSplit/>' . "\n";
echo '  <SplitHorizontal>4</SplitHorizontal>' . "\n";
echo '  <TopRowBottomPane>4</TopRowBottomPane>' . "\n";
echo ' </WorksheetOptions>' . "\n";
echo '</Worksheet>' . "\n";
echo '</Workbook>' . "\n";

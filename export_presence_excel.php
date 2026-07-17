<?php declare(strict_types=1);
ob_start();

require_once __DIR__ . '/includes/auth.php';
requireRole(['pointeur', 'admin']);

$pdo = getPDO();
$societeId = societeIdOrFail();

// Récupération des paramètres de filtrage
$dateDebut = get('date_debut', '');
$dateFin = get('date_fin', '');
$employeId = (int) get('employe_id', 0);
$tache = get('tache', '');
$serie = get('serie', '');
$bloc = get('bloc', '');

// Construire la requête SQL avec les filtres
$whereClauses = ['p.societe_id = ?'];
$params = [$societeId];

if ($dateDebut) {
    $whereClauses[] = 'p.date_pointage >= ?';
    $params[] = $dateDebut;
}

if ($dateFin) {
    $whereClauses[] = 'p.date_pointage <= ?';
    $params[] = $dateFin;
}

if ($employeId > 0) {
    $whereClauses[] = 'p.employe_id = ?';
    $params[] = $employeId;
}

if ($tache) {
    $whereClauses[] = 'p.tache LIKE ?';
    $params[] = '%' . $tache . '%';
}

if ($serie) {
    $whereClauses[] = 'p.serie LIKE ?';
    $params[] = '%' . $serie . '%';
}

if ($bloc) {
    $whereClauses[] = 'p.bloc LIKE ?';
    $params[] = '%' . $bloc . '%';
}

$whereSql = implode(' AND ', $whereClauses);

// Récupérer tous les pointages correspondants
$stmt = $pdo->prepare('
    SELECT p.*, e.nom, e.prenom, e.matricule, s.nom AS societe_nom
    FROM pointages p
    INNER JOIN employes e ON e.id = p.employe_id
    INNER JOIN societes s ON s.id = p.societe_id
    WHERE ' . $whereSql . '
    ORDER BY p.date_pointage DESC, p.heure_entree DESC
');
$stmt->execute($params);
$pointages = $stmt->fetchAll();

if (ob_get_length()) {
    ob_clean();
}

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="export_pointages_' . date('YmdHis') . '.xls"');

echo '<?xml version="1.0" encoding="UTF-8"?>
<?mso-application progid="Excel.Sheet"?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
 xmlns:o="urn:schemas-microsoft-com:office:office"
 xmlns:x="urn:schemas-microsoft-com:office:excel"
 xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"
 xmlns:html="http://www.w3.org/TR/REC-html40">
 <DocumentProperties xmlns="urn:schemas-microsoft-com:office:office">
  <Title>Export des pointages</Title>
 </DocumentProperties>
 <Styles>
  <Style ss:ID="Default" ss:Name="Normal">
   <Alignment ss:Vertical="Bottom"/>
   <Borders/>
   <Font ss:FontName="Calibri" x:CharSet="1" ss:Size="11" ss:Color="#000000"/>
   <Interior/>
   <NumberFormat/>
   <Protection/>
  </Style>
  <Style ss:ID="Header">
   <Font ss:FontName="Calibri" x:CharSet="1" ss:Size="11" ss:Color="#FFFFFF" ss:Bold="1"/>
   <Interior ss:Color="#0D6EFD" ss:Pattern="Solid"/>
   <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/>
   </Borders>
  </Style>
  <Style ss:ID="TextCenter">
   <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
  </Style>
 </Styles>
 <Worksheet ss:Name="' . htmlspecialchars(_t('Pointages')) . '">
  <Table ss:ExpandedColumnCount="12" ss:ExpandedRowCount="' . (count($pointages) + 2) . '" x:FullColumns="1" x:FullRows="1" ss:DefaultColumnWidth="100">
   <Row ss:Height="30">
    <Cell ss:StyleID="Header"><Data ss:Type="String">Employé</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Matricule')) . '</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Date')) . '</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">Heure entrée</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">Heure sortie</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Tâche')) . '</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Serre')) . '</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Bloc')) . '</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Heures totales')) . '</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Heures normales')) . '</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars(_t('Heures supp')) . '</Data></Cell>
    <Cell ss:StyleID="Header"><Data ss:Type="String">Salaire jour</Data></Cell>
   </Row>';

foreach ($pointages as $p) {
    echo '<Row ss:Height="25">
    <Cell><Data ss:Type="String">' . htmlspecialchars((string)($p['prenom'] . ' ' . $p['nom'])) . '</Data></Cell>
    <Cell ss:StyleID="TextCenter"><Data ss:Type="String">' . htmlspecialchars((string)$p['matricule']) . '</Data></Cell>
    <Cell ss:StyleID="TextCenter"><Data ss:Type="String">' . htmlspecialchars(date('d/m/Y', strtotime($p['date_pointage']))) . '</Data></Cell>
    <Cell ss:StyleID="TextCenter"><Data ss:Type="String">' . htmlspecialchars((string)$p['heure_entree']) . '</Data></Cell>
    <Cell ss:StyleID="TextCenter"><Data ss:Type="String">' . htmlspecialchars((string)($p['heure_sortie'] ?? '-')) . '</Data></Cell>
    <Cell><Data ss:Type="String">' . htmlspecialchars((string)($p['tache'] ?? '-')) . '</Data></Cell>
    <Cell><Data ss:Type="String">' . htmlspecialchars((string)($p['serie'] ?? '-')) . '</Data></Cell>
    <Cell><Data ss:Type="String">' . htmlspecialchars((string)($p['bloc'] ?? '-')) . '</Data></Cell>
    <Cell ss:StyleID="TextCenter"><Data ss:Type="Number">' . number_format((float)$p['heures_travaillees'], 2, '.', '') . '</Data></Cell>
    <Cell ss:StyleID="TextCenter"><Data ss:Type="Number">' . number_format((float)$p['heures_normales'], 2, '.', '') . '</Data></Cell>
    <Cell ss:StyleID="TextCenter"><Data ss:Type="Number">' . number_format((float)$p['heures_supplementaires'], 2, '.', '') . '</Data></Cell>
    <Cell ss:StyleID="TextCenter"><Data ss:Type="Number">' . number_format((float)$p['salaire_journalier'], 2, '.', '') . '</Data></Cell>
   </Row>';
}

echo '</Table>
 </Worksheet>
</Workbook>';

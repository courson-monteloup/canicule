<?php
/**
 * canicule_import_test.php  — script CLI uniquement
 * Teste le parsing et le groupement par foyer SANS géocodage ni token.
 * Usage : php site/api/canicule_import_test.php
 */

// Fonctionner depuis n'importe quel répertoire courant
$baseDir = dirname(__DIR__, 2); // remonte de site/api/ → racine du projet
define('CSV_FILE', $baseDir . '/plan canicule/COURSON-MONTELOUP_2026_Liste_habitants_70_ans_et_.csv');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Ce script est réservé à l'exécution CLI.\n";
    exit(1);
}

// --- Lecture et décodage ---
if (!file_exists(CSV_FILE)) {
    echo "ERREUR : CSV introuvable à " . CSV_FILE . "\n";
    exit(1);
}

$raw = file_get_contents(CSV_FILE);
// Support encodage Windows-1252 ou UTF-8
if (!mb_check_encoding($raw, 'UTF-8')) {
    $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
}

$lines = explode("\n", str_replace("\r\n", "\n", str_replace("\r", "\n", $raw)));

// --- Parsing ---
$personnes_raw = [];
foreach ($lines as $i => $line) {
    if ($i < 2) continue;
    $line = trim($line);
    if ($line === '') continue;
    $row = str_getcsv($line, ',');
    $nom = isset($row[1]) ? trim($row[1]) : '';
    if ($nom === '') continue;
    if (!preg_match('/^[A-ZÁÂÀÄÉÈÊËÎÏÔÙÛÜÇ]/u', $nom)) continue;
    $personnes_raw[] = $row;
}

// --- Groupement ---
$foyers_map = [];
foreach ($personnes_raw as $row) {
    $num     = isset($row[5]) ? trim($row[5]) : '';
    $adresse = isset($row[6]) ? trim($row[6]) : '';
    $key     = strtolower(trim("$num $adresse"));
    if (!isset($foyers_map[$key])) {
        $foyers_map[$key] = [
            'adresse_display' => trim("$num $adresse"),
            'personnes'       => [],
        ];
    }
    $foyers_map[$key]['personnes'][] = $row;
}

// --- Rapport ---
$nb_foyers   = count($foyers_map);
$nb_personnes = count($personnes_raw);

echo "=== CANICULE IMPORT — TEST PARSING ===\n";
echo "CSV : " . CSV_FILE . "\n";
echo "Personnes parsées : $nb_personnes\n";
echo "Foyers (adresses uniques) : $nb_foyers\n\n";

echo "--- 5 premiers foyers ---\n";
$idx = 0;
foreach ($foyers_map as $key => $data) {
    if ($idx >= 5) break;
    $idx++;
    $fid = sprintf('f%03d', $idx);
    echo "[$fid] \"{$data['adresse_display']}\"  (clé: \"$key\")\n";
    foreach ($data['personnes'] as $p) {
        $titre   = trim($p[0] ?? '');
        $nom     = trim($p[1] ?? '');
        $prenom  = trim($p[2] ?? '');
        $dob     = trim($p[3] ?? '');
        $age     = trim($p[4] ?? '');
        $tel     = trim($p[8] ?? '');
        $handicap = strtolower(trim($p[11] ?? '')) === 'oui' ? ' [HANDICAP]' : '';
        echo "    → $titre $nom $prenom  né(e) $dob  ($age ans)  tel=$tel$handicap\n";
    }
}

echo "\n--- Foyers avec plusieurs personnes ---\n";
$multi = 0;
foreach ($foyers_map as $data) {
    if (count($data['personnes']) > 1) {
        $multi++;
        $fid_num = array_search($data, array_values($foyers_map)) + 1;
        $noms = array_map(fn($p) => trim($p[1] ?? '') . ' ' . trim($p[2] ?? ''), $data['personnes']);
        echo "  \"{$data['adresse_display']}\" : " . implode(', ', $noms) . "\n";
    }
}
echo "Total foyers multi-personnes : $multi\n";

echo "\n=== FIN DU TEST ===\n";

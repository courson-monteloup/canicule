<?php
/**
 * canicule_import.php
 * Import one-shot : CSV → JSON structuré par foyers avec géocodage.
 * Le token d'import vient de import_config.php (jamais versionné, voir
 * import_config.sample.php). Sans ce fichier, l'import est désactivé.
 */

define('CSV_FILE',     __DIR__ . '/../data/liste_canicule.csv');
define('OUT_FILE',     __DIR__ . '/../data/canicule_personnes.json');
define('GEOCODE_POSTCODE', '91680'); // code postal Courson-Monteloup

header('Content-Type: application/json; charset=utf-8');

// --- Vérification token ---
if (is_file(__DIR__ . '/import_config.php')) {
    require_once __DIR__ . '/import_config.php';
}
if (!defined('IMPORT_TOKEN') || strlen(IMPORT_TOKEN) < 32) {
    http_response_code(503);
    echo json_encode(['error' => 'Import désactivé']);
    exit;
}
$token = $_GET['token'] ?? '';
if (!is_string($token) || !hash_equals(IMPORT_TOKEN, $token)) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// --- Lecture et décodage CSV ---
if (!file_exists(CSV_FILE)) {
    http_response_code(500);
    echo json_encode(['error' => 'CSV introuvable : ' . CSV_FILE]);
    exit;
}

$raw = file_get_contents(CSV_FILE);
// Le fichier est en UTF-8 ; on tente quand même la conversion depuis Windows-1252
// si le contenu est déjà UTF-8 valid, mb_convert_encoding le laisse intact.
if (!mb_check_encoding($raw, 'UTF-8')) {
    $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
}

$lines = explode("\n", str_replace("\r\n", "\n", str_replace("\r", "\n", $raw)));

// --- Parsing des lignes (ignorer lignes 0 et 1) ---
$personnes_raw = [];
foreach ($lines as $i => $line) {
    if ($i < 2) continue; // titre + en-tête
    $line = trim($line);
    if ($line === '') continue;
    $row = str_getcsv($line, ',');
    $nom = isset($row[1]) ? trim($row[1]) : '';
    if ($nom === '') continue;
    // Ignorer les lignes de résumé (ne commencent pas par une lettre majuscule)
    if (!preg_match('/^[A-ZÁÂÀÄÉÈÊËÎÏÔÙÛÜÇ]/u', $nom)) continue;
    $personnes_raw[] = $row;
}

// --- Groupement par foyer ---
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

// --- Fonction géocodage ---
function geocode(string $adresse): ?array
{
    $url = 'https://api-adresse.data.gouv.fr/search/?q='
        . urlencode($adresse)
        . '&limit=1&postcode=' . GEOCODE_POSTCODE;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);

    if (!$resp) return null;
    $data = json_decode($resp, true);
    if (
        isset($data['features'][0]['geometry']['coordinates']) &&
        count($data['features'][0]['geometry']['coordinates']) >= 2
    ) {
        $coords = $data['features'][0]['geometry']['coordinates'];
        return [(float)$coords[1], (float)$coords[0]]; // [lat, lon]
    }
    return null;
}

// --- Fonction parsing date DD/MM/YYYY → YYYY-MM-DD ---
function parseDate(string $d): string
{
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', trim($d), $m)) {
        return "{$m[3]}-{$m[2]}-{$m[1]}";
    }
    return '';
}

// --- Construction du JSON ---
$foyers_json  = [];
$foyer_idx    = 0;
$sans_coords  = 0;

foreach ($foyers_map as $key => $data) {
    $foyer_idx++;
    $fid = sprintf('f%03d', $foyer_idx);

    // Géocodage
    usleep(100000); // 100 ms de politesse
    $coords = geocode($data['adresse_display'] . ', 91680 Courson-Monteloup');

    if ($coords === null) $sans_coords++;

    $personnes_json = [];
    $pers_idx = 0;
    foreach ($data['personnes'] as $row) {
        $pers_idx++;
        $pid = sprintf('p%03d_%d', $foyer_idx, $pers_idx);

        $personnes_json[] = [
            'id'                 => $pid,
            'titre'              => trim($row[0] ?? ''),
            'nom'                => trim($row[1] ?? ''),
            'prenom'             => trim($row[2] ?? ''),
            'naissance'          => parseDate(trim($row[3] ?? '')),
            'age'                => (int)(trim($row[4] ?? '0')),
            'tel'                => trim($row[8] ?? ''),
            'mail'               => trim($row[9] ?? ''),
            'handicap'           => strtolower(trim($row[11] ?? '')) === 'oui',
            'responsable'        => trim($row[12] ?? ''),
            'adresse_responsable'=> trim($row[13] ?? ''),
        ];
    }

    $foyers_json[] = [
        'id'       => $fid,
        'adresse'  => $data['adresse_display'],
        'coords'   => $coords,
        'personnes'=> $personnes_json,
    ];
}

$output = [
    'generated' => date('c'),
    'foyers'    => $foyers_json,
];

$json = json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

// --- Écriture atomique ---
$tmp = OUT_FILE . '.tmp.' . uniqid();
file_put_contents($tmp, $json, LOCK_EX);
rename($tmp, OUT_FILE);

echo json_encode([
    'ok'          => true,
    'foyers'      => count($foyers_json),
    'personnes'   => count($personnes_raw),
    'sans_coords' => $sans_coords,
]);

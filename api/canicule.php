<?php
session_start();

// ── Constantes ──────────────────────────────────────────────────────────────
define('PASSWORD',       'MOT_DE_PASSE_RETIRE');
define('ELUS',           ['Élu A', 'Élu B', 'Élu C', 'Élu D', 'Élu E',
                          'Élu F', 'Élu G', 'Élu H', 'Élu I', 'Élu J',
                          'Élu K', 'Élu L']);
define('DATA_DIR',       __DIR__ . '/../data/');
define('PERSONNES_FILE', DATA_DIR . 'canicule_personnes.json');
define('ETAT_FILE',      DATA_DIR . 'canicule_etat.json');
define('PRESENCE_TTL',   90);

// ── Headers HTTP ─────────────────────────────────────────────────────────────
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$origin = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '');
header('Access-Control-Allow-Origin: ' . $origin);
header('Access-Control-Allow-Methods: GET, POST, PATCH, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Credentials: true');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

// ── Fonctions utilitaires ────────────────────────────────────────────────────

function atomicWrite(string $file, string $body): bool {
    $tmp = $file . '.tmp.' . getmypid();
    if (file_put_contents($tmp, $body, LOCK_EX) === false) {
        return false;
    }
    return rename($tmp, $file);
}

function loadEtat(): array {
    if (!file_exists(ETAT_FILE)) {
        return migrateToEpisodes(['version' => 0, 'foyers' => [], 'presence' => []]);
    }
    $raw = file_get_contents(ETAT_FILE);
    if ($raw === false) {
        return migrateToEpisodes(['version' => 0, 'foyers' => [], 'presence' => []]);
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return migrateToEpisodes(['version' => 0, 'foyers' => [], 'presence' => []]);
    }
    if (!isset($data['version']))  $data['version']  = 0;
    if (!isset($data['presence'])) $data['presence'] = [];
    return migrateToEpisodes($data);
}

/**
 * Migration idempotente : structure legacy (un seul jeu de foyers global)
 * → structure à crises multiples (foyers imbriqués par épisode). No-op si
 * 'episodes' est déjà présent — sûr à appeler à chaque loadEtat().
 */
function migrateToEpisodes(array $data): array {
    if (isset($data['episodes']) && is_array($data['episodes'])) {
        unset($data['foyers']);
        return $data;
    }

    $legacyFoyers = $data['foyers'] ?? [];
    if (empty($legacyFoyers)) {
        $data['episodes'] = [];
        unset($data['foyers']);
        return $data;
    }

    $dateDebut = date('Y-m-d', file_exists(ETAT_FILE) ? filemtime(ETAT_FILE) : time());
    $data['episodes'] = [[
        'id'         => 'ep_' . uniqid(),
        'nom'        => 'Canicule 2026',
        'date_debut' => $dateDebut,
        'date_fin'   => null,
        'statut'     => 'actif',
        'cree_par'   => '',
        'cree_le'    => date('c'),
        'cloture_le' => null,
        'foyers'     => $legacyFoyers,
    ]];
    unset($data['foyers']);
    return $data;
}

function findEpisodeIndex(array $etat, string $episodeId): ?int {
    foreach ($etat['episodes'] as $i => $ep) {
        if ($ep['id'] === $episodeId) return $i;
    }
    return null;
}

function activeEpisodeIndex(array $etat): ?int {
    foreach ($etat['episodes'] as $i => $ep) {
        if (($ep['statut'] ?? '') === 'actif') return $i;
    }
    return null;
}

/**
 * Résout l'episode_id ciblé : si absent, retombe sur l'épisode actif
 * (comportement par défaut pour une simple lecture d'état).
 */
function resolveEpisodeIndex(array $etat, string $episodeIdParam): ?int {
    if ($episodeIdParam !== '') {
        return findEpisodeIndex($etat, $episodeIdParam);
    }
    return activeEpisodeIndex($etat);
}

function episodeEstModifiable(array $etat, string $episodeId): bool {
    $idx = findEpisodeIndex($etat, $episodeId);
    if ($idx === null) return false;
    return ($etat['episodes'][$idx]['statut'] ?? '') === 'actif';
}

function renommerEpisode(array $etat, string $episodeId, string $nom): ?array {
    $idx = findEpisodeIndex($etat, $episodeId);
    if ($idx === null) return null;
    $etat['episodes'][$idx]['nom'] = $nom;
    return $etat;
}

function creerNouvelEpisode(array $etat, string $nom, string $dateDebut, ?string $dateFin, string $creePar): array {
    $oldIdx = activeEpisodeIndex($etat);
    if ($oldIdx !== null) {
        $etat['episodes'][$oldIdx]['statut']     = 'clos';
        $etat['episodes'][$oldIdx]['cloture_le'] = date('c');
    }
    $etat['episodes'][] = [
        'id'         => 'ep_' . uniqid(),
        'nom'        => $nom,
        'date_debut' => $dateDebut,
        'date_fin'   => $dateFin,
        'statut'     => 'actif',
        'cree_par'   => $creePar,
        'cree_le'    => date('c'),
        'cloture_le' => null,
        'foyers'     => [],
    ];
    return $etat;
}

function saveEtat(array &$etat): void {
    $etat['version']++;
    atomicWrite(ETAT_FILE, json_encode($etat, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

function prunePresence(array &$etat): void {
    $now = time();
    foreach ($etat['presence'] as $elu => $info) {
        if (isset($info['last_seen']) && ($now - strtotime($info['last_seen'])) > PRESENCE_TTL) {
            unset($etat['presence'][$elu]);
        }
    }
}

function loadPersonnes(): array {
    if (!file_exists(PERSONNES_FILE)) {
        return [];
    }
    $raw = file_get_contents(PERSONNES_FILE);
    if ($raw === false) return [];
    $data = json_decode($raw, true);
    if (!is_array($data)) return [];
    return isset($data['foyers']) ? $data['foyers'] : [];
}

// ── Helpers ──────────────────────────────────────────────────────────────────

function jsonBody(): array {
    $raw = file_get_contents('php://input');
    if (empty($raw)) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function respond(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function presenceList(array $etat): array {
    return array_keys($etat['presence']);
}

// ── Auth guard ───────────────────────────────────────────────────────────────

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

$publicActions = ['login', 'logout'];
if (!in_array($action, $publicActions) && empty($_SESSION['elu'])) {
    respond(['error' => 'Non authentifié'], 401);
}

$currentElu = $_SESSION['elu'] ?? '';

// ── Routing ──────────────────────────────────────────────────────────────────

// POST ?action=login
if ($method === 'POST' && $action === 'login') {
    $body = jsonBody();
    $pwd  = $body['password'] ?? '';
    $elu  = $body['elu'] ?? '';

    if (!hash_equals(PASSWORD, $pwd) || !in_array($elu, ELUS)) {
        respond(['error' => 'Identifiants incorrects'], 401);
    }
    $_SESSION['elu'] = $elu;
    respond(['ok' => true, 'elu' => $elu]);
}

// POST ?action=logout
if ($method === 'POST' && $action === 'logout') {
    $etat = loadEtat();
    if ($currentElu !== '') {
        unset($etat['presence'][$currentElu]);
        saveEtat($etat);
    }
    session_destroy();
    respond(['ok' => true]);
}

// GET ?action=state
if ($method === 'GET' && $action === 'state') {
    $etat     = loadEtat();
    $personnes = loadPersonnes(); // tableau indexé par foyer_id

    $episodeIdParam = $_GET['episode_id'] ?? '';
    $idx = resolveEpisodeIndex($etat, $episodeIdParam);
    $episodeFoyers = $idx !== null ? ($etat['episodes'][$idx]['foyers'] ?? []) : [];

    // Construire la liste de foyers fusionnés
    $foyersMerges = [];
    foreach ($personnes as $foyer) {
        $fid = $foyer['id'];
        $etatFoyer = $episodeFoyers[$fid] ?? ['elu_assigne' => '', 'contacts' => []];

        $contacts      = $etatFoyer['contacts'] ?? [];
        $dernierContact = null;
        $dernierType    = '';
        $situation      = '';
        $note           = '';

        // dernier_contact / situation : uniquement les vrais contacts (visite/appel)
        for ($i = count($contacts) - 1; $i >= 0; $i--) {
            $c = $contacts[$i];
            $t = $c['type'] ?? '';
            if ($t === 'visite' || $t === 'appel') {
                $dernierContact = $c['date'] ?? null;
                $dernierType    = $t;
                $situation      = $c['situation'] ?? '';
                break;
            }
        }
        // note : dernière note saisie quel que soit le type
        for ($i = count($contacts) - 1; $i >= 0; $i--) {
            $n = $contacts[$i]['note'] ?? '';
            if ($n !== '') {
                $note = $n;
                break;
            }
        }

        $personnesArr = $foyer['personnes'] ?? [];
        $ages = array_filter(array_column($personnesArr, 'age'), 'is_numeric');
        $ageMax = !empty($ages) ? max($ages) : null;

        $foyersMerges[] = [
            'id'              => $fid,
            'adresse'         => $foyer['adresse'] ?? '',
            'coords'          => $foyer['coords'] ?? [],
            'personnes'       => $personnesArr,
            'age_max'         => $ageMax,
            'elu_assigne'     => $etatFoyer['elu_assigne'] ?? '',
            'contacts'        => $contacts,
            'dernier_contact' => $dernierContact,
            'dernier_type'    => $dernierType,
            'situation'       => $situation,
            'note'            => $note,
        ];
    }

    $episodesList = array_map(function ($ep) {
        return [
            'id'         => $ep['id'],
            'nom'        => $ep['nom'],
            'date_debut' => $ep['date_debut'],
            'date_fin'   => $ep['date_fin'],
            'statut'     => $ep['statut'],
        ];
    }, $etat['episodes']);

    respond([
        'version'        => $etat['version'],
        'elu'            => $currentElu,
        'presence'       => presenceList($etat),
        'episodes'       => $episodesList,
        'episode_id'     => $idx !== null ? $etat['episodes'][$idx]['id'] : null,
        'episode_statut' => $idx !== null ? $etat['episodes'][$idx]['statut'] : null,
        'foyers'         => $foyersMerges,
    ]);
}

// POST ?action=heartbeat
if ($method === 'POST' && $action === 'heartbeat') {
    $etat = loadEtat();
    prunePresence($etat);
    $etat['presence'][$currentElu] = ['last_seen' => date('c')];
    saveEtat($etat);
    respond([
        'ok'       => true,
        'version'  => $etat['version'],
        'presence' => presenceList($etat),
    ]);
}

// PATCH ?action=assign&foyer_id=...&episode_id=...
if ($method === 'PATCH' && $action === 'assign') {
    $foyerId   = $_GET['foyer_id']   ?? '';
    $episodeId = $_GET['episode_id'] ?? '';
    if ($foyerId === '')   respond(['error' => 'foyer_id manquant'], 400);
    if ($episodeId === '') respond(['error' => 'episode_id manquant'], 400);

    $body = jsonBody();
    $elu  = $body['elu'] ?? '';

    if ($elu !== '' && !in_array($elu, ELUS)) {
        respond(['error' => 'Élu invalide'], 400);
    }

    $etat = loadEtat();
    if (findEpisodeIndex($etat, $episodeId) === null) {
        respond(['error' => 'Crise introuvable'], 404);
    }
    if (!episodeEstModifiable($etat, $episodeId)) {
        respond(['error' => 'Cette crise est clôturée, modification impossible'], 409);
    }

    $idx = findEpisodeIndex($etat, $episodeId);
    if (!isset($etat['episodes'][$idx]['foyers'][$foyerId])) {
        $etat['episodes'][$idx]['foyers'][$foyerId] = ['elu_assigne' => '', 'contacts' => []];
    }
    $etat['episodes'][$idx]['foyers'][$foyerId]['elu_assigne'] = $elu;
    saveEtat($etat);
    respond(['ok' => true, 'version' => $etat['version']]);
}

// POST ?action=contact&foyer_id=...&episode_id=...
if ($method === 'POST' && $action === 'contact') {
    $foyerId   = $_GET['foyer_id']   ?? '';
    $episodeId = $_GET['episode_id'] ?? '';
    if ($foyerId === '')   respond(['error' => 'foyer_id manquant'], 400);
    if ($episodeId === '') respond(['error' => 'episode_id manquant'], 400);
    $body = jsonBody();

    // Validation type ('' = note seule, sans appel ni visite)
    $type = $body['type'] ?? '';
    if (!in_array($type, ['', 'visite', 'appel'])) {
        $type = '';
    }

    // Validation situation
    $situationsValides = ['', 'Absent', 'RAS', 'À surveiller', 'Aide nécessaire'];
    $situation = $body['situation'] ?? '';
    if (!in_array($situation, $situationsValides)) {
        $situation = '';
    }

    // Validation note
    $note = isset($body['note']) ? substr(strip_tags((string)$body['note']), 0, 500) : '';

    // Validation date
    $date = $body['date'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }

    // Validation elu
    $eluContact = $body['elu'] ?? '';
    if (!in_array($eluContact, ELUS)) {
        $eluContact = $currentElu;
    }

    // Personnes_ids
    $personnesIds = [];
    if (isset($body['personnes_ids']) && is_array($body['personnes_ids'])) {
        $personnesIds = array_values(array_filter($body['personnes_ids'], 'is_string'));
    }

    $contact = [
        'id'           => 'c_' . uniqid(),
        'date'         => $date,
        'elu'          => $eluContact,
        'type'         => $type,
        'situation'    => $situation,
        'note'         => $note,
        'personnes_ids'=> $personnesIds,
    ];

    $etat = loadEtat();
    if (findEpisodeIndex($etat, $episodeId) === null) {
        respond(['error' => 'Crise introuvable'], 404);
    }
    if (!episodeEstModifiable($etat, $episodeId)) {
        respond(['error' => 'Cette crise est clôturée, modification impossible'], 409);
    }

    $idx = findEpisodeIndex($etat, $episodeId);
    if (!isset($etat['episodes'][$idx]['foyers'][$foyerId])) {
        $etat['episodes'][$idx]['foyers'][$foyerId] = ['elu_assigne' => '', 'contacts' => []];
    }
    $etat['episodes'][$idx]['foyers'][$foyerId]['contacts'][] = $contact;
    saveEtat($etat);
    respond(['ok' => true, 'version' => $etat['version']]);
}

// POST ?action=episode_create
if ($method === 'POST' && $action === 'episode_create') {
    $body = jsonBody();

    $nom = isset($body['nom']) ? trim(substr(strip_tags((string)$body['nom']), 0, 100)) : '';
    if ($nom === '') {
        respond(['error' => 'Nom de la crise requis'], 400);
    }

    $dateDebut = $body['date_debut'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateDebut)) {
        $dateDebut = date('Y-m-d');
    }

    $dateFin = $body['date_fin'] ?? null;
    if ($dateFin !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$dateFin)) {
        $dateFin = null;
    }

    $etat = loadEtat();
    $etat = creerNouvelEpisode($etat, $nom, $dateDebut, $dateFin, $currentElu);
    saveEtat($etat);

    $nouvel = end($etat['episodes']);
    respond(['ok' => true, 'version' => $etat['version'], 'episode' => [
        'id'         => $nouvel['id'],
        'nom'        => $nouvel['nom'],
        'date_debut' => $nouvel['date_debut'],
        'date_fin'   => $nouvel['date_fin'],
        'statut'     => $nouvel['statut'],
    ]]);
}

// PATCH ?action=episode_rename&episode_id=...
if ($method === 'PATCH' && $action === 'episode_rename') {
    $episodeId = $_GET['episode_id'] ?? '';
    if ($episodeId === '') {
        respond(['error' => 'episode_id manquant'], 400);
    }

    $body = jsonBody();
    $nom = isset($body['nom']) ? trim(substr(strip_tags((string)$body['nom']), 0, 100)) : '';
    if ($nom === '') {
        respond(['error' => 'Nom de la crise requis'], 400);
    }

    $etat = loadEtat();
    $nouvelEtat = renommerEpisode($etat, $episodeId, $nom);
    if ($nouvelEtat === null) {
        respond(['error' => 'Crise introuvable'], 404);
    }

    saveEtat($nouvelEtat);
    respond(['ok' => true, 'version' => $nouvelEtat['version'], 'nom' => $nom]);
}

// Fallback
respond(['error' => 'Action non reconnue'], 400);

<?php
/**
 * Tests CLI pour canicule.php — fonctions utilitaires
 * Usage : php site/api/canicule_test.php
 */

// ── Constantes (dupliquées ici pour isolation du test) ───────────────────────
define('PASSWORD',       'mot-de-passe-test');
define('ELUS',           ['Élu L', 'Jean-Pierre', 'Sylvie', 'Élu C', 'Pierre', 'Françoise']);
define('DATA_DIR',       __DIR__ . '/../data/');
define('PERSONNES_FILE', DATA_DIR . 'canicule_personnes.json');
define('ETAT_FILE',      DATA_DIR . 'canicule_etat.json');
define('PRESENCE_TTL',   90);

// ── Copie des fonctions utilitaires ──────────────────────────────────────────

function atomicWrite(string $file, string $body): bool {
    $tmp = $file . '.tmp.' . getmypid();
    if (file_put_contents($tmp, $body, LOCK_EX) === false) {
        return false;
    }
    return rename($tmp, $file);
}

function loadEtat(?string $override = null): array {
    $file = $override ?? ETAT_FILE;
    if (!file_exists($file)) {
        return migrateToEpisodes(['version' => 0, 'foyers' => [], 'presence' => []]);
    }
    $raw = file_get_contents($file);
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

function saveEtat(array &$etat, ?string $override = null): void {
    $file = $override ?? ETAT_FILE;
    $etat['version']++;
    atomicWrite($file, json_encode($etat, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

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

    $data['episodes'] = [[
        'id'         => 'ep_' . uniqid(),
        'nom'        => 'Canicule 2026',
        'date_debut' => date('Y-m-d'),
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

function prunePresence(array &$etat): void {
    $now = time();
    foreach ($etat['presence'] as $elu => $info) {
        if (isset($info['last_seen']) && ($now - strtotime($info['last_seen'])) > PRESENCE_TTL) {
            unset($etat['presence'][$elu]);
        }
    }
}

function validateContactFields(array $body, string $currentElu): array {
    $type = $body['type'] ?? '';
    if (!in_array($type, ['visite', 'appel'])) $type = 'visite';

    $situationsValides = ['', 'RAS', 'À surveiller', 'Aide nécessaire'];
    $situation = $body['situation'] ?? '';
    if (!in_array($situation, $situationsValides)) $situation = '';

    $note = isset($body['note']) ? substr(strip_tags((string)$body['note']), 0, 500) : '';

    $date = $body['date'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');

    $eluContact = $body['elu'] ?? '';
    if (!in_array($eluContact, ELUS)) $eluContact = $currentElu;

    return compact('type', 'situation', 'note', 'date', 'eluContact');
}

// ── Harness de test ──────────────────────────────────────────────────────────

$pass = 0;
$fail = 0;

function test(string $name, bool $result): void {
    global $pass, $fail;
    if ($result) {
        echo "\033[32m[PASS]\033[0m $name\n";
        $pass++;
    } else {
        echo "\033[31m[FAIL]\033[0m $name\n";
        $fail++;
    }
}

// Fichier temporaire isolé pour les tests
$tmpFile = sys_get_temp_dir() . '/canicule_test_' . getmypid() . '.json';

echo "\n=== Tests canicule.php ===\n\n";

// ────────────────────────────────────────────────────────────────────────────
// 1. loadEtat() sur fichier inexistant → structure vide
// ────────────────────────────────────────────────────────────────────────────
$etat = loadEtat('/tmp/fichier_inexistant_xyz_' . getmypid() . '.json');
test('loadEtat() fichier inexistant → version=0',    $etat['version'] === 0);
test('loadEtat() fichier inexistant → episodes vide',$etat['episodes'] === []);
test('loadEtat() fichier inexistant → presence vide',$etat['presence'] === []);

// ────────────────────────────────────────────────────────────────────────────
// 2. saveEtat() incrémente la version
// ────────────────────────────────────────────────────────────────────────────
$etat = ['version' => 3, 'episodes' => [], 'presence' => []];
saveEtat($etat, $tmpFile);
test('saveEtat() version 3 → devient 4', $etat['version'] === 4);

// Relire le fichier et vérifier la persistance
$etat2 = loadEtat($tmpFile);
test('saveEtat() version persistée = 4', $etat2['version'] === 4);

// Deuxième sauvegarde : 4 → 5
saveEtat($etat2, $tmpFile);
test('saveEtat() version 4 → devient 5 au 2e appel', $etat2['version'] === 5);

// ────────────────────────────────────────────────────────────────────────────
// 3. prunePresence() : présence expirée (il y a 200s) → supprimée
// ────────────────────────────────────────────────────────────────────────────
$oldTs = date('c', time() - 200);  // 200s dans le passé → > TTL 90s
$freshTs = date('c', time() - 30); // 30s dans le passé → < TTL 90s

$etatPresence = [
    'version'  => 1,
    'foyers'   => [],
    'presence' => [
        'Élu L'   => ['last_seen' => $oldTs],   // expirée
        'Élu C' => ['last_seen' => $freshTs],  // fraîche
    ],
];
prunePresence($etatPresence);
test('prunePresence() Élu L expirée → supprimée',    !isset($etatPresence['presence']['Élu L']));
test('prunePresence() Élu C frais → conservé',      isset($etatPresence['presence']['Élu C']));
test('prunePresence() 1 présence reste',              count($etatPresence['presence']) === 1);

// ────────────────────────────────────────────────────────────────────────────
// 4. prunePresence() : tous frais → aucun supprimé
// ────────────────────────────────────────────────────────────────────────────
$etatTousFrais = [
    'version'  => 1,
    'foyers'   => [],
    'presence' => [
        'Élu L'   => ['last_seen' => date('c', time() - 10)],
        'Sylvie'  => ['last_seen' => date('c', time() - 50)],
    ],
];
prunePresence($etatTousFrais);
test('prunePresence() tous frais → aucun supprimé', count($etatTousFrais['presence']) === 2);

// ────────────────────────────────────────────────────────────────────────────
// 4bis. Migration : structure flat legacy → episodes
// ────────────────────────────────────────────────────────────────────────────
$legacyFlat = [
    'version' => 42,
    'foyers'  => [
        'f001' => ['elu_assigne' => 'Élu L', 'contacts' => [
            ['id' => 'c_1', 'date' => '2026-06-20', 'elu' => 'Élu L', 'type' => 'visite',
             'situation' => 'RAS', 'note' => '', 'personnes_ids' => ['p001_1']],
        ]],
    ],
    'presence' => ['Élu L' => ['last_seen' => date('c')]],
];
$migrated = migrateToEpisodes($legacyFlat);
test('Migration : episodes créé avec 1 élément',        count($migrated['episodes']) === 1);
test('Migration : episode 0 est actif',                 $migrated['episodes'][0]['statut'] === 'actif');
test('Migration : foyer f001 conservé dans episode 0',  isset($migrated['episodes'][0]['foyers']['f001']));
test('Migration : elu_assigne conservé',                $migrated['episodes'][0]['foyers']['f001']['elu_assigne'] === 'Élu L');
test('Migration : contact conservé (id c_1)',           $migrated['episodes'][0]['foyers']['f001']['contacts'][0]['id'] === 'c_1');
test('Migration : ancien champ foyers supprimé',        !isset($migrated['foyers']));
test('Migration : presence non affectée',               isset($migrated['presence']['Élu L']));

$reMigrated = migrateToEpisodes($migrated);
test('Migration idempotente : même nombre d\'episodes', count($reMigrated['episodes']) === 1);
test('Migration idempotente : foyer toujours présent',  isset($reMigrated['episodes'][0]['foyers']['f001']));

$fresh = migrateToEpisodes(['version' => 0, 'foyers' => [], 'presence' => []]);
test('Migration structure neuve → episodes vide',       $fresh['episodes'] === []);

// ────────────────────────────────────────────────────────────────────────────
// 4ter. findEpisodeIndex / activeEpisodeIndex / resolveEpisodeIndex / episodeEstModifiable
// ────────────────────────────────────────────────────────────────────────────
$etatMulti = [
    'version'  => 1,
    'episodes' => [
        ['id' => 'ep_1', 'nom' => 'Juin', 'statut' => 'clos',  'foyers' => []],
        ['id' => 'ep_2', 'nom' => 'Juillet', 'statut' => 'actif', 'foyers' => []],
    ],
    'presence' => [],
];
test('findEpisodeIndex trouve ep_1',              findEpisodeIndex($etatMulti, 'ep_1') === 0);
test('findEpisodeIndex trouve ep_2',              findEpisodeIndex($etatMulti, 'ep_2') === 1);
test('findEpisodeIndex id inconnu → null',        findEpisodeIndex($etatMulti, 'ep_x') === null);
test('activeEpisodeIndex renvoie ep_2 (actif)',   activeEpisodeIndex($etatMulti) === 1);
test('resolveEpisodeIndex avec id explicite',     resolveEpisodeIndex($etatMulti, 'ep_1') === 0);
test('resolveEpisodeIndex sans id → actif',       resolveEpisodeIndex($etatMulti, '') === 1);
test('episodeEstModifiable : episode actif → true',    episodeEstModifiable($etatMulti, 'ep_2'));
test('episodeEstModifiable : episode clos → false',    !episodeEstModifiable($etatMulti, 'ep_1'));
test('episodeEstModifiable : episode inconnu → false', !episodeEstModifiable($etatMulti, 'ep_x'));

$etatSansActif = [
    'version'  => 1,
    'episodes' => [['id' => 'ep_1', 'nom' => 'Juin', 'statut' => 'clos', 'foyers' => []]],
    'presence' => [],
];
test('activeEpisodeIndex sans actif → null', activeEpisodeIndex($etatSansActif) === null);

// ────────────────────────────────────────────────────────────────────────────
// 4quater. creerNouvelEpisode : clôture l'ancien actif, un seul actif au total
// ────────────────────────────────────────────────────────────────────────────
$apresCreation = creerNouvelEpisode($etatMulti, 'Aout 2026', '2026-08-01', null, 'Élu C');
test('creerNouvelEpisode : ancien actif devient clos', $apresCreation['episodes'][1]['statut'] === 'clos');
test('creerNouvelEpisode : cloture_le renseigné',      $apresCreation['episodes'][1]['cloture_le'] !== null);
test('creerNouvelEpisode : nouvel episode actif',      end($apresCreation['episodes'])['statut'] === 'actif');
test('creerNouvelEpisode : un seul actif au total',
    count(array_filter($apresCreation['episodes'], fn($e) => $e['statut'] === 'actif')) === 1);
test('creerNouvelEpisode : cree_par correct', end($apresCreation['episodes'])['cree_par'] === 'Élu C');

// ────────────────────────────────────────────────────────────────────────────
// 4quinquies. renommerEpisode : autorisé même sur crise clôturée
// ────────────────────────────────────────────────────────────────────────────
$etatRename = [
    'version'  => 1,
    'episodes' => [['id' => 'ep_1', 'nom' => 'Ancien nom', 'statut' => 'clos', 'foyers' => []]],
    'presence' => [],
];
$renamed = renommerEpisode($etatRename, 'ep_1', 'Nouveau nom');
test('renommerEpisode : nom modifié',                    $renamed['episodes'][0]['nom'] === 'Nouveau nom');
test('renommerEpisode : id inconnu → null',              renommerEpisode($etatRename, 'ep_x', 'X') === null);
test('renommerEpisode : autorisé sur crise clôturée',    $renamed['episodes'][0]['statut'] === 'clos');

// ────────────────────────────────────────────────────────────────────────────
// 5. Validation contact — whitelist type
// ────────────────────────────────────────────────────────────────────────────
$c1 = validateContactFields(['type' => 'visite', 'situation' => 'RAS', 'elu' => 'Élu L'], 'Élu C');
test('Contact type=visite → conservé',       $c1['type'] === 'visite');

$c2 = validateContactFields(['type' => 'appel', 'situation' => 'RAS', 'elu' => 'Élu L'], 'Élu C');
test('Contact type=appel → conservé',        $c2['type'] === 'appel');

$c3 = validateContactFields(['type' => 'sms', 'situation' => 'RAS', 'elu' => 'Élu L'], 'Élu C');
test('Contact type=sms invalide → visite',   $c3['type'] === 'visite');

$c4 = validateContactFields(['type' => '', 'situation' => 'RAS', 'elu' => 'Élu L'], 'Élu C');
test('Contact type="" invalide → visite',    $c4['type'] === 'visite');

// ────────────────────────────────────────────────────────────────────────────
// 6. Validation contact — whitelist situation
// ────────────────────────────────────────────────────────────────────────────
$s1 = validateContactFields(['situation' => 'RAS', 'elu' => 'Élu L'], 'Élu C');
test('Situation RAS → conservée',            $s1['situation'] === 'RAS');

$s2 = validateContactFields(['situation' => 'À surveiller', 'elu' => 'Élu L'], 'Élu C');
test('Situation "À surveiller" → conservée', $s2['situation'] === 'À surveiller');

$s3 = validateContactFields(['situation' => 'Aide nécessaire', 'elu' => 'Élu L'], 'Élu C');
test('Situation "Aide nécessaire" → conservée', $s3['situation'] === 'Aide nécessaire');

$s4 = validateContactFields(['situation' => '', 'elu' => 'Élu L'], 'Élu C');
test('Situation "" → conservée (vide ok)',   $s4['situation'] === '');

$s5 = validateContactFields(['situation' => 'Inconnu', 'elu' => 'Élu L'], 'Élu C');
test('Situation invalide → ""',              $s5['situation'] === '');

// ────────────────────────────────────────────────────────────────────────────
// 7. Validation contact — note (strip_tags + trunc 500)
// ────────────────────────────────────────────────────────────────────────────
$n1 = validateContactFields(['note' => '<b>Tout va bien</b>', 'elu' => 'Élu L'], 'Élu C');
test('Note strip_tags supprime balises',     $n1['note'] === 'Tout va bien');

$longNote = str_repeat('a', 600);
$n2 = validateContactFields(['note' => $longNote, 'elu' => 'Élu L'], 'Élu C');
test('Note tronquée à 500 caractères',       strlen($n2['note']) === 500);

// ────────────────────────────────────────────────────────────────────────────
// 8. Validation contact — date
// ────────────────────────────────────────────────────────────────────────────
$d1 = validateContactFields(['date' => '2026-06-20', 'elu' => 'Élu L'], 'Élu C');
test('Date valide YYYY-MM-DD → conservée',   $d1['date'] === '2026-06-20');

$d2 = validateContactFields(['date' => '20/06/2026', 'elu' => 'Élu L'], 'Élu C');
test('Date invalide DD/MM/YYYY → today',     preg_match('/^\d{4}-\d{2}-\d{2}$/', $d2['date']) === 1);

$d3 = validateContactFields(['date' => '', 'elu' => 'Élu L'], 'Élu C');
test('Date vide → today',                    preg_match('/^\d{4}-\d{2}-\d{2}$/', $d3['date']) === 1);

// ────────────────────────────────────────────────────────────────────────────
// 9. Validation contact — elu
// ────────────────────────────────────────────────────────────────────────────
$e1 = validateContactFields(['elu' => 'Sylvie'], 'Élu C');
test('Elu valide "Sylvie" → conservé',       $e1['eluContact'] === 'Sylvie');

$e2 = validateContactFields(['elu' => 'Inconnu'], 'Élu C');
test('Elu invalide → currentElu (Élu C)',  $e2['eluContact'] === 'Élu C');

$e3 = validateContactFields(['elu' => ''], 'Élu C');
test('Elu vide → currentElu (Élu C)',      $e3['eluContact'] === 'Élu C');

// ────────────────────────────────────────────────────────────────────────────
// 10. atomicWrite + lecture
// ────────────────────────────────────────────────────────────────────────────
$tmpAtomic = sys_get_temp_dir() . '/canicule_atomic_' . getmypid() . '.json';
$payload = json_encode(['test' => true]);
$written = atomicWrite($tmpAtomic, $payload);
test('atomicWrite() retourne true',          $written === true);
test('atomicWrite() fichier existe',         file_exists($tmpAtomic));
test('atomicWrite() contenu correct',        file_get_contents($tmpAtomic) === $payload);
@unlink($tmpAtomic);

// ────────────────────────────────────────────────────────────────────────────
// 11. hash_equals password
// ────────────────────────────────────────────────────────────────────────────
test('hash_equals mot de passe correct',     hash_equals(PASSWORD, 'mot-de-passe-test'));
test('hash_equals mot de passe incorrect',   !hash_equals(PASSWORD, 'mauvais'));

// ────────────────────────────────────────────────────────────────────────────
// Nettoyage
// ────────────────────────────────────────────────────────────────────────────
@unlink($tmpFile);

// ── Résumé ───────────────────────────────────────────────────────────────────
$total = $pass + $fail;
echo "\n=== Résultat : $pass/$total tests passés ===\n";
if ($fail > 0) {
    echo "\033[31m$fail test(s) échoué(s)\033[0m\n";
    exit(1);
} else {
    echo "\033[32mTous les tests sont passés.\033[0m\n";
    exit(0);
}

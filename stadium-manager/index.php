<?php
declare(strict_types=1);

session_start();

$dbPath = __DIR__ . '/stadium.db';
$schemaPath = __DIR__ . '/database/schema.sql';
$pdo = getPdo($dbPath);
initDb($pdo, $schemaPath);
migrateDb($pdo);

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

if ($uri === '/' && $method === 'GET') {
    handleIndex($pdo);
} elseif ($uri === '/matches' && $method === 'GET') {
    handleMatches($pdo);
} elseif ($uri === '/api/upcoming_matches' && $method === 'GET') {
    handleApiUpcomingMatches($pdo);
} elseif ($uri === '/arenas' && $method === 'GET') {
    handleArenas($pdo);
} elseif ($uri === '/teams' && $method === 'GET') {
    handleTeams($pdo);
} elseif ($uri === '/tournaments' && $method === 'GET') {
    handleTournaments($pdo);
} elseif ($uri === '/login' && in_array($method, ['GET', 'POST'], true)) {
    handleLogin($pdo, $method);
} elseif ($uri === '/register' && in_array($method, ['GET', 'POST'], true)) {
    handleRegister($pdo, $method);
} elseif ($uri === '/logout' && $method === 'GET') {
    handleLogout();
} elseif ($uri === '/account' && $method === 'GET') {
    handleAccount($pdo);
} elseif ($uri === '/create_tournament' && $method === 'POST') {
    handleCreateTournament($pdo);
} elseif ($uri === '/create_tournament' && $method === 'GET') {
    redirect('/tournaments#create-tournament');
} elseif ($uri === '/create_match' && $method === 'POST') {
    handleCreateMatch($pdo);
} elseif ($uri === '/create_arena' && $method === 'POST') {
    handleCreateArena($pdo);
} elseif (preg_match('#^/update_arena/(\d+)$#', $uri, $matches) && $method === 'POST') {
    handleUpdateArena($pdo, (int)$matches[1]);
} elseif (preg_match('#^/delete_arena/(\d+)$#', $uri, $matches) && $method === 'POST') {
    handleDeleteArena($pdo, (int)$matches[1]);
} elseif (preg_match('#^/rent_arena/(\d+)$#', $uri, $matches) && $method === 'POST') {
    handleRentArena($pdo, (int)$matches[1]);
} elseif (preg_match('#^/release_arena/(\d+)$#', $uri, $matches) && $method === 'POST') {
    handleReleaseArena($pdo, (int)$matches[1]);
} elseif (preg_match('#^/update_match/(\d+)$#', $uri, $matches) && $method === 'POST') {
    handleUpdateMatch($pdo, (int)$matches[1]);
} elseif (preg_match('#^/update_tournament/(\d+)$#', $uri, $matches) && $method === 'POST') {
    handleUpdateTournament($pdo, (int)$matches[1]);
} elseif (preg_match('#^/delete_tournament/(\d+)$#', $uri, $matches) && $method === 'POST') {
    handleDeleteTournament($pdo, (int)$matches[1]);
} else {
    http_response_code(404);
    echo '404 Not Found';
}

function getPdo(string $path): PDO
{
    $pdo = new PDO('sqlite:' . $path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

function handleUploadedFile(string $fieldName): string|null
{
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    
    $file = $_FILES[$fieldName];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    
    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mime, $allowed, true)) {
        return null;
    }
    
    $uploadDir = __DIR__ . '/static/img';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    $ext = match($mime) {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/svg+xml' => 'svg',
        default => 'jpg'
    };
    
    $filename = 'arena_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $filepath = $uploadDir . '/' . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        return '/static/img/' . $filename;
    }
    
    return null;
}


function initDb(PDO $pdo, string $schemaPath): void
{
    if (!file_exists($schemaPath)) {
        throw new RuntimeException('Schema file missing: ' . $schemaPath);
    }

    $schema = file_get_contents($schemaPath);
    if ($schema === false) {
        throw new RuntimeException('Unable to read schema file');
    }

    foreach (explode(';', $schema) as $statement) {
        $sql = trim($statement);
        if ($sql === '') {
            continue;
        }
        try {
            $pdo->exec($sql);
        } catch (PDOException $exception) {
            $message = $exception->getMessage();
            if (stripos($message, 'already exists') !== false || stripos($message, 'duplicate column name') !== false) {
                continue;
            }
            throw $exception;
        }
    }
}

function migrateDb(PDO $pdo): void
{
    ensureMatchColumns($pdo);
    ensureArenaColumns($pdo);
    ensureTournamentColumns($pdo);
    removeShopTables($pdo);
    seedSampleData($pdo);
}

function removeShopTables(PDO $pdo): void
{
    $pdo->exec('DROP TABLE IF EXISTS purchases');
    $pdo->exec('DROP TABLE IF EXISTS souvenirs');
}

function ensureMatchColumns(PDO $pdo): void
{
    $columns = getTableColumns($pdo, 'matches');
    if (!in_array('score1', $columns, true)) {
        $pdo->exec('ALTER TABLE matches ADD COLUMN score1 INTEGER DEFAULT 0');
    }
    if (!in_array('score2', $columns, true)) {
        $pdo->exec('ALTER TABLE matches ADD COLUMN score2 INTEGER DEFAULT 0');
    }
    if (!in_array('status', $columns, true)) {
        $pdo->exec("ALTER TABLE matches ADD COLUMN status TEXT DEFAULT 'scheduled'");
    }
}

function ensureArenaColumns(PDO $pdo): void
{
    $columns = getTableColumns($pdo, 'arenas');
    if (!in_array('surface', $columns, true)) {
        $pdo->exec("ALTER TABLE arenas ADD COLUMN surface TEXT DEFAULT 'Газон'");
    }
    if (!in_array('price', $columns, true)) {
        $pdo->exec('ALTER TABLE arenas ADD COLUMN price INTEGER DEFAULT 0');
    }
    if (!in_array('status', $columns, true)) {
        $pdo->exec("ALTER TABLE arenas ADD COLUMN status TEXT DEFAULT 'Свободна'");
    }
    if (!in_array('sport_type', $columns, true)) {
        $pdo->exec("ALTER TABLE arenas ADD COLUMN sport_type TEXT DEFAULT 'Футбол'");
    }
    if (!in_array('renter_id', $columns, true)) {
        $pdo->exec('ALTER TABLE arenas ADD COLUMN renter_id INTEGER');
    }
    if (!in_array('image_path', $columns, true)) {
        $pdo->exec('ALTER TABLE arenas ADD COLUMN image_path TEXT DEFAULT ""');
    }
    if (!in_array('rental_end_date', $columns, true)) {
        $pdo->exec('ALTER TABLE arenas ADD COLUMN rental_end_date TEXT DEFAULT NULL');
    }
    if (!in_array('address', $columns, true)) {
        $pdo->exec("ALTER TABLE arenas ADD COLUMN address TEXT DEFAULT ''");
    }
    if (!in_array('country', $columns, true)) {
        $pdo->exec("ALTER TABLE arenas ADD COLUMN country TEXT DEFAULT 'Россия'");
    }
}

function ensureTournamentColumns(PDO $pdo): void
{
    $columns = getTableColumns($pdo, 'tournaments');
    if (!in_array('format', $columns, true)) {
        $pdo->exec("ALTER TABLE tournaments ADD COLUMN format TEXT DEFAULT 'Круговая система'");
    }
    if (!in_array('teams_count', $columns, true)) {
        $pdo->exec('ALTER TABLE tournaments ADD COLUMN teams_count INTEGER DEFAULT 8');
    }
    if (!in_array('start_date', $columns, true)) {
        $pdo->exec("ALTER TABLE tournaments ADD COLUMN start_date TEXT DEFAULT '2026-10-01'");
    }
    if (!in_array('end_date', $columns, true)) {
        $pdo->exec("ALTER TABLE tournaments ADD COLUMN end_date TEXT DEFAULT '2026-10-10'");
    }
    if (!in_array('prize', $columns, true)) {
        $pdo->exec("ALTER TABLE tournaments ADD COLUMN prize TEXT DEFAULT '100 000'");
    }
    if (!in_array('status', $columns, true)) {
        $pdo->exec("ALTER TABLE tournaments ADD COLUMN status TEXT DEFAULT 'active'");
    }
    if (!in_array('arena_name', $columns, true)) {
        $pdo->exec("ALTER TABLE tournaments ADD COLUMN arena_name TEXT DEFAULT ''");
    }
    if (!in_array('winner', $columns, true)) {
        $pdo->exec("ALTER TABLE tournaments ADD COLUMN winner TEXT DEFAULT ''");
    }
}


function getTableColumns(PDO $pdo, string $tableName): array
{
    $stmt = $pdo->query("PRAGMA table_info($tableName)");
    return $stmt->fetchAll(PDO::FETCH_COLUMN, 1) ?: [];
}

function seedSampleData(PDO $pdo): void
{
    $count = (int)$pdo->query('SELECT COUNT(*) FROM arenas')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare('INSERT INTO arenas(name, surface, capacity, price, status, sport_type, image_path, rental_end_date, address, country) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute(['Camp Nou', 'Газон', 99354, 180000, 'Свободна', 'Футбол', '/static/img/arena-default.svg', null, 'C. d\'Arístides Maillol, 12, 08028 Barcelona', 'Испания']);
        $stmt->execute(['Wembley Stadium', 'Газон', 90000, 220000, 'Занята', 'Футбол', '/static/img/arena-default.svg', '2026-10-20', 'Wembley Rd, London NW1 7JE, UK', 'Великобритания']);
        $stmt->execute(['Maracanã', 'Газон', 78838, 170000, 'Свободна', 'Футбол', '/static/img/arena-default.svg', null, 'Rua Professor Eurico Rabelo, s/n, Rio de Janeiro', 'Бразилия']);
        $stmt->execute(['Tokyo Dome', 'Искусственное покрытие', 46000, 150000, 'Свободна', 'Баскетбол', '/static/img/arena-default.svg', null, '1-3-61 Koraku, Bunkyo City, Tokyo 112-0004, Japan', 'Япония']);
        $stmt->execute(['Лужники', 'Газон', 81000, 200000, 'Свободна', 'Футбол', '/static/img/arena-default.svg', null, 'Лужнецкая наб., 24, Москва', 'Россия']);
    }

    $count = (int)$pdo->query('SELECT COUNT(*) FROM tournaments')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare('INSERT INTO tournaments(name, format, teams_count, start_date, end_date, status, prize, arena_name, winner) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute(['Кубок Осени 2026', 'Плей-офф', 8, '2026-10-16', '2026-10-24', 'active', '500 000 ₽', 'Арена №1', '']);
        $stmt->execute(['Лига Чемпионов', 'Круговая система', 16, '2026-11-01', '2026-11-20', 'active', '1 200 000 ₽', 'Арена №2', '']);
        $stmt->execute(['Зимний Кубок', 'Плей-офф', 12, '2026-12-05', '2026-12-15', 'finished', '800 000 ₽', 'Арена №3', 'Спартак']);
    }

    $count = (int)$pdo->query('SELECT COUNT(*) FROM teams')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare('INSERT INTO teams(name, rating) VALUES (?, ?)');
        $stmt->execute(['Спартак', 1120]);
        $stmt->execute(['Динамо', 1080]);
        $stmt->execute(['Зенит', 1150]);
        $stmt->execute(['Локомотив', 1100]);
        $stmt->execute(['ЦСКА', 1090]);
        $stmt->execute(['Ростов', 1030]);
        $stmt->execute(['Урал', 1010]);
        $stmt->execute(['Рубин', 1040]);
    }

}

function chooseRandomArena(PDO $pdo): string
{
    $rows = $pdo->query('SELECT name FROM arenas')->fetchAll();
    if (empty($rows)) {
        return '';
    }
    return $rows[array_rand($rows)]['name'];
}

function simulateTournamentWinner(PDO $pdo, int $teamsCount): string
{
    $rows = $pdo->query('SELECT name FROM teams')->fetchAll();
    $teams = array_column($rows, 'name');
    $existingCount = count($teams);
    if ($existingCount < $teamsCount) {
        for ($i = $existingCount; $i < max($teamsCount, 2); $i++) {
            $teams[] = 'Команда ' . ($i + 1);
        }
    }
    if (empty($teams)) {
        return 'Команда 1';
    }
    return $teams[array_rand($teams)];
}

function getOrCreateTeamRating(PDO $pdo, string $teamName): int
{
    $stmt = $pdo->prepare('SELECT rating FROM teams WHERE name = ?');
    $stmt->execute([$teamName]);
    $row = $stmt->fetch();
    if ($row !== false) {
        return (int)$row['rating'];
    }
    $stmt = $pdo->prepare('INSERT INTO teams(name, rating) VALUES (?, 1000)');
    $stmt->execute([$teamName]);
    return 1000;
}

function getCurrentUser(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, username FROM users WHERE id = ?');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function expectedScore(float $ratingA, float $ratingB): float
{
    return 1.0 / (1.0 + pow(10.0, ($ratingB - $ratingA) / 400.0));
}

function gaussRandom(): float
{
    static $haveSpare = false;
    static $rand1 = 0.0;
    static $rand2 = 0.0;

    if ($haveSpare) {
        $haveSpare = false;
        return sqrt($rand1) * sin($rand2);
    }

    do {
        $u = mt_rand() / mt_getrandmax();
        $v = mt_rand() / mt_getrandmax();
    } while ($u <= 0.0);

    $rand1 = -2.0 * log($u);
    $rand2 = 2.0 * M_PI * $v;
    $haveSpare = true;
    return sqrt($rand1) * cos($rand2);
}

function calculateMatchResult(int $rating1, int $rating2): array
{
    $exp1 = expectedScore($rating1, $rating2);
    $exp2 = 1.0 - $exp1;
    $baseGoals = 1.5;
    $variance = 1.0;

    $score1 = max(0, (int)round(gaussRandom() * $variance + $baseGoals + ($exp1 - 0.5) * 1.8));
    $score2 = max(0, (int)round(gaussRandom() * $variance + $baseGoals + ($exp2 - 0.5) * 1.8));
    if ($score1 === $score2) {
        if (mt_rand(0, 1) === 0) {
            $score1++;
        } else {
            $score2++;
        }
    }
    return [$score1, $score2, $exp1, $exp2];
}

function updateTeamRatings(PDO $pdo, string $team1, string $team2, int $score1, int $score2, float $exp1, float $exp2): array
{
    if ($score1 > $score2) {
        $s1 = 1.0;
        $s2 = 0.0;
    } elseif ($score1 < $score2) {
        $s1 = 0.0;
        $s2 = 1.0;
    } else {
        $s1 = 0.5;
        $s2 = 0.5;
    }

    $rating1 = getOrCreateTeamRating($pdo, $team1);
    $rating2 = getOrCreateTeamRating($pdo, $team2);
    $k = 30;
    $newRating1 = (int)round($rating1 + $k * ($s1 - $exp1));
    $newRating2 = (int)round($rating2 + $k * ($s2 - $exp2));

    $stmt = $pdo->prepare('UPDATE teams SET rating = ? WHERE name = ?');
    $stmt->execute([$newRating1, $team1]);
    $stmt->execute([$newRating2, $team2]);

    return [$newRating1, $newRating2];
}

function handleIndex(PDO $pdo): void
{
    $matchesCount = (int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();
    $teamsCount = (int)$pdo->query('SELECT COUNT(*) FROM teams')->fetchColumn();
    $arenasCount = (int)$pdo->query('SELECT COUNT(*) FROM arenas')->fetchColumn();
    $tournamentsCount = (int)$pdo->query('SELECT COUNT(*) FROM tournaments')->fetchColumn();
    $stmt = $pdo->prepare('SELECT id, name, start_date, end_date, status, prize FROM tournaments WHERE status = ? ORDER BY start_date LIMIT 3');
    $stmt->execute(['active']);
    $activeTournaments = $stmt->fetchAll();
    render('index', [
        'matches_count' => $matchesCount,
        'teams_count' => $teamsCount,
        'arenas_count' => $arenasCount,
        'tournaments_count' => $tournamentsCount,
        'active_tournaments' => $activeTournaments,
    ]);
}

function handleMatches(PDO $pdo): void
{
    ensureMatchColumns($pdo);
    $selectedId = isset($_GET['selected']) ? (int)$_GET['selected'] : null;
    $rows = $pdo->query('SELECT id, team1, team2, arena, score1, score2, status FROM matches')->fetchAll();
    $matches = $rows;
    $selectedMatch = null;
    if ($selectedId !== null) {
        foreach ($matches as $match) {
            if ((int)$match['id'] === $selectedId) {
                $selectedMatch = $match;
                break;
            }
        }
    }
    render('matches', ['matches' => $matches, 'selected_match' => $selectedMatch]);
}

function handleApiUpcomingMatches(PDO $pdo): void
{
    ensureMatchColumns($pdo);
    $stmt = $pdo->prepare('SELECT id, team1, team2, arena, score1, score2, status FROM matches WHERE status = ? ORDER BY id LIMIT 5');
    $stmt->execute(['scheduled']);
    jsonResponse(['matches' => $stmt->fetchAll()]);
}

function handleArenas(PDO $pdo): void
{
    ensureArenaColumns($pdo);
    $statusFilter = $_GET['status'] ?? 'all';
    $sportFilter = $_GET['sport'] ?? 'all';
    $capacityFilter = $_GET['capacity'] ?? 'all';
    $selectedId = isset($_GET['selected']) ? (int)$_GET['selected'] : null;

    $stmt = $pdo->prepare('SELECT a.id, a.name, a.surface, a.capacity, a.price, a.status, a.sport_type, a.renter_id, a.image_path, a.rental_end_date, a.address, a.country, u.username AS renter_name FROM arenas a LEFT JOIN users u ON a.renter_id = u.id');
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $freeArenaCount = 0;
    foreach ($rows as $arena) {
        if (($arena['status'] ?? '') === 'Свободна') {
            $freeArenaCount++;
        }
    }
    $totalArenaCount = count($rows);

    $arenas = array_filter($rows, function ($arena) use ($statusFilter, $sportFilter, $capacityFilter) {
        if ($statusFilter !== 'all' && mb_strtolower($arena['status']) !== mb_strtolower($statusFilter)) {
            return false;
        }
        if ($sportFilter !== 'all' && mb_strtolower($arena['sport_type']) !== mb_strtolower($sportFilter)) {
            return false;
        }
        if ($capacityFilter !== 'all') {
            $capacity = (int)$arena['capacity'];
            if ($capacityFilter === 'large' && $capacity < 4000) {
                return false;
            }
            if ($capacityFilter === 'medium' && ($capacity < 2000 || $capacity > 4000)) {
                return false;
            }
            if ($capacityFilter === 'small' && $capacity > 2000) {
                return false;
            }
        }
        return true;
    });
    $arenas = array_values($arenas);

    $selectedArena = null;
    if ($selectedId !== null) {
        foreach ($rows as $arena) {
            if ((int)$arena['id'] === $selectedId) {
                $selectedArena = $arena;
                break;
            }
        }
    }
    if ($selectedArena === null && !empty($arenas)) {
        $selectedArena = $arenas[0];
    }

    $currentUser = getCurrentUser($pdo);

    render('arenas', [
        'arenas' => $arenas,
        'selected_arena' => $selectedArena,
        'status_filter' => $statusFilter,
        'sport_filter' => $sportFilter,
        'capacity_filter' => $capacityFilter,
        'current_user' => $currentUser,
        'free_arena_count' => $freeArenaCount,
        'total_arena_count' => $totalArenaCount,
    ]);
}

function handleTeams(PDO $pdo): void
{
    $teams = $pdo->query('SELECT id, name, rating FROM teams')->fetchAll();
    render('teams', ['teams' => $teams]);
}

function handleTournaments(PDO $pdo): void
{
    ensureTournamentColumns($pdo);
    $statusTab = $_GET['status'] ?? 'active';
    $selectedId = isset($_GET['selected']) ? (int)$_GET['selected'] : null;
    $rows = $pdo->query('SELECT id, name, format, teams_count, start_date, end_date, status, prize, arena_name, winner FROM tournaments')->fetchAll();
    $selectedTournament = null;
    foreach ($rows as $tournament) {
        if ($selectedId !== null && (int)$tournament['id'] === $selectedId) {
            $selectedTournament = $tournament;
            break;
        }
    }

    $teams = $pdo->query('SELECT id, name, rating FROM teams')->fetchAll();
    $arenas = $pdo->query('SELECT id, name, surface, capacity, status, sport_type FROM arenas')->fetchAll();
    $activeTournaments = array_values(array_filter($rows, fn($item) => $item['status'] === 'active'));
    $finishedTournaments = array_values(array_filter($rows, fn($item) => $item['status'] !== 'active'));

    render('tournaments', [
        'status_tab' => $statusTab,
        'active_tournaments' => $activeTournaments,
        'finished_tournaments' => $finishedTournaments,
        'teams' => $teams,
        'arenas' => $arenas,
        'tournaments' => $rows,
        'selected_tournament' => $selectedTournament,
    ]);
}

function handleLogin(PDO $pdo, string $method): void
{
    $error = null;
    if ($method === 'POST') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND password = ?');
        $stmt->execute([$username, $password]);
        $row = $stmt->fetch();
        if ($row !== false) {
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['username'] = $username;
            redirect('/account');
        }
        $error = 'Неверный логин или пароль.';
    }
    render('login', ['error' => $error]);
}

function handleRegister(PDO $pdo, string $method): void
{
    $error = null;
    if ($method === 'POST') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetch() !== false) {
            $error = 'Имя пользователя занято.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO users(username, password) VALUES (?, ?)');
            $stmt->execute([$username, $password]);
            $_SESSION['user_id'] = (int)$pdo->lastInsertId();
            $_SESSION['username'] = $username;
            redirect('/account');
        }
    }
    render('register', ['error' => $error]);
}

function handleLogout(): void
{
    session_unset();
    session_destroy();
    redirect('/login');
}

function handleAccount(PDO $pdo): void
{
    if (empty($_SESSION['user_id'])) {
        redirect('/login');
    }
    $user = getCurrentUser($pdo);
    if ($user === null) {
        redirect('/login');
    }

    $users = $pdo->query('SELECT id, username FROM users ORDER BY id')->fetchAll();

    render('account', ['user' => $user, 'users' => $users]);
}

function handleCreateTournament(PDO $pdo): void
{
    $name = trim($_POST['name'] ?? '');
    $format = $_POST['format'] ?? 'Круговая система';
    $teamsCount = (int)($_POST['teams_count'] ?? 8);
    $startDate = $_POST['start_date'] ?? '';
    $endDate = $_POST['end_date'] ?? '';
    $prize = $_POST['prize'] ?? '100 000 ₽';
    $status = $_POST['status'] ?? 'active';
    $arenaName = trim($_POST['arena_name'] ?? '');

    ensureTournamentColumns($pdo);
    if ($arenaName === '') {
        $arenaName = chooseRandomArena($pdo);
    }
    $winner = '';
    if ($status === 'finished') {
        $winner = simulateTournamentWinner($pdo, $teamsCount);
    }
    $stmt = $pdo->prepare('INSERT INTO tournaments(name, format, teams_count, start_date, end_date, status, prize, arena_name, winner) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$name, $format, $teamsCount, $startDate, $endDate, $status, $prize, $arenaName, $winner]);
    redirect('/tournaments');
}

function handleCreateMatch(PDO $pdo): void
{
    $team1 = trim($_POST['team1'] ?? '');
    $team2 = trim($_POST['team2'] ?? '');
    $arena = trim($_POST['arena'] ?? '');

    ensureMatchColumns($pdo);
    $rating1 = getOrCreateTeamRating($pdo, $team1);
    $rating2 = getOrCreateTeamRating($pdo, $team2);
    [$score1, $score2, $exp1, $exp2] = calculateMatchResult($rating1, $rating2);
    $status = 'finished';
    $stmt = $pdo->prepare('INSERT INTO matches(team1, team2, arena, score1, score2, status) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$team1, $team2, $arena, $score1, $score2, $status]);
    updateTeamRatings($pdo, $team1, $team2, $score1, $score2, $exp1, $exp2);
    redirect('/matches');
}

function handleCreateArena(PDO $pdo): void
{
    $name = trim($_POST['name'] ?? '');
    $surface = trim($_POST['surface'] ?? 'Газон');
    $capacity = (int)($_POST['capacity'] ?? 0);
    $price = (int)($_POST['price'] ?? 0);
    $status = trim($_POST['status'] ?? 'Свободна');
    $sportType = trim($_POST['sport_type'] ?? 'Футбол');
    $address = trim($_POST['address'] ?? '');
    $country = trim($_POST['country'] ?? 'Россия');
    $imagePath = trim($_POST['image_path'] ?? '');
    $rentalEndDate = trim($_POST['rental_end_date'] ?? '');

    $uploadedImagePath = handleUploadedFile('image_file');
    if ($uploadedImagePath !== null) {
        $imagePath = $uploadedImagePath;
    }

    ensureArenaColumns($pdo);
    $stmt = $pdo->prepare('INSERT INTO arenas(name, surface, capacity, price, status, sport_type, image_path, rental_end_date, address, country) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$name, $surface, $capacity, $price, $status, $sportType, $imagePath ?: '/static/img/arena-default.svg', $rentalEndDate ?: null, $address, $country]);
    redirect('/arenas');
}

function handleUpdateArena(PDO $pdo, int $arenaId): void
{
    $name = trim($_POST['name'] ?? '');
    $surface = trim($_POST['surface'] ?? 'Газон');
    $capacity = (int)($_POST['capacity'] ?? 0);
    $price = (int)($_POST['price'] ?? 0);
    $status = trim($_POST['status'] ?? 'Свободна');
    $sportType = trim($_POST['sport_type'] ?? 'Футбол');
    $address = trim($_POST['address'] ?? '');
    $country = trim($_POST['country'] ?? 'Россия');
    $imagePath = trim($_POST['image_path'] ?? '');
    $rentalEndDate = trim($_POST['rental_end_date'] ?? '');

    $uploadedImagePath = handleUploadedFile('image_file');
    if ($uploadedImagePath !== null) {
        $imagePath = $uploadedImagePath;
    }

    if ($status !== 'Занята') {
        $stmt = $pdo->prepare('UPDATE arenas SET name = ?, surface = ?, capacity = ?, price = ?, status = ?, sport_type = ?, address = ?, country = ?, renter_id = NULL, image_path = ?, rental_end_date = NULL WHERE id = ?');
        $stmt->execute([$name, $surface, $capacity, $price, $status, $sportType, $address, $country, $imagePath ?: '/static/img/arena-default.svg', $arenaId]);
    } else {
        $stmt = $pdo->prepare('UPDATE arenas SET name = ?, surface = ?, capacity = ?, price = ?, status = ?, sport_type = ?, address = ?, country = ?, image_path = ?, rental_end_date = ? WHERE id = ?');
        $stmt->execute([$name, $surface, $capacity, $price, $status, $sportType, $address, $country, $imagePath ?: '/static/img/arena-default.svg', $rentalEndDate ?: null, $arenaId]);
    }

    $query = sprintf('selected=%d&status=%s&sport=%s&capacity=%s', $arenaId, urlencode($_GET['status'] ?? 'all'), urlencode($_GET['sport'] ?? 'all'), urlencode($_GET['capacity'] ?? 'all'));
    redirect('/arenas?' . $query);
}

function handleDeleteArena(PDO $pdo, int $arenaId): void
{
    $stmt = $pdo->prepare('DELETE FROM arenas WHERE id = ?');
    $stmt->execute([$arenaId]);
    redirect('/arenas');
}

function handleRentArena(PDO $pdo, int $arenaId): void
{
    if (empty($_SESSION['user_id'])) {
        redirect('/login');
    }
    ensureArenaColumns($pdo);
    $stmt = $pdo->prepare('SELECT status FROM arenas WHERE id = ?');
    $stmt->execute([$arenaId]);
    $arena = $stmt->fetch();
    if ($arena === false || ($arena['status'] ?? '') !== 'Свободна') {
        redirect('/arenas?selected=' . $arenaId);
    }
    $rentalStart = $_POST['rental_start'] ?? date('Y-m-d');
    $rentalEnd = $_POST['rental_end'] ?? date('Y-m-d', strtotime('+7 days'));
    $stmt = $pdo->prepare('UPDATE arenas SET status = ?, renter_id = ?, rental_end_date = ? WHERE id = ?');
    $stmt->execute(['Занята', (int)$_SESSION['user_id'], $rentalEnd, $arenaId]);
    redirect('/arenas?selected=' . $arenaId);
}

function handleReleaseArena(PDO $pdo, int $arenaId): void
{
    if (empty($_SESSION['user_id'])) {
        redirect('/login');
    }
    ensureArenaColumns($pdo);
    $stmt = $pdo->prepare('SELECT status, renter_id FROM arenas WHERE id = ?');
    $stmt->execute([$arenaId]);
    $arena = $stmt->fetch();
    if ($arena === false || ($arena['status'] ?? '') !== 'Занята' || (int)$arena['renter_id'] !== (int)$_SESSION['user_id']) {
        redirect('/arenas?selected=' . $arenaId);
    }
    $stmt = $pdo->prepare('UPDATE arenas SET status = ?, renter_id = NULL, rental_end_date = NULL WHERE id = ?');
    $stmt->execute(['Свободна', $arenaId]);
    redirect('/arenas?selected=' . $arenaId);
}

function handleUpdateMatch(PDO $pdo, int $matchId): void
{
    $team1 = trim($_POST['team1'] ?? '');
    $team2 = trim($_POST['team2'] ?? '');
    $arena = trim($_POST['arena'] ?? '');
    $score1 = (int)($_POST['score1'] ?? 0);
    $score2 = (int)($_POST['score2'] ?? 0);
    $status = trim($_POST['status'] ?? 'finished');

    $stmt = $pdo->prepare('UPDATE matches SET team1 = ?, team2 = ?, arena = ?, score1 = ?, score2 = ?, status = ? WHERE id = ?');
    $stmt->execute([$team1, $team2, $arena, $score1, $score2, $status, $matchId]);
    redirect('/matches?selected=' . $matchId);
}

function handleDeleteMatch(PDO $pdo, int $matchId): void
{
    $stmt = $pdo->prepare('DELETE FROM matches WHERE id = ?');
    $stmt->execute([$matchId]);
    redirect('/matches');
}

function handleUpdateTournament(PDO $pdo, int $tournamentId): void
{
    $name = trim($_POST['name'] ?? '');
    $format = $_POST['format'] ?? 'Круговая система';
    $teamsCount = (int)($_POST['teams_count'] ?? 8);
    $startDate = $_POST['start_date'] ?? '';
    $endDate = $_POST['end_date'] ?? '';
    $prize = $_POST['prize'] ?? '100 000 ₽';
    $status = $_POST['status'] ?? 'active';
    $arenaName = trim($_POST['arena_name'] ?? '');
    $winner = trim($_POST['winner'] ?? '');

    if ($arenaName === '') {
        $arenaName = chooseRandomArena($pdo);
    }
    if ($status === 'finished' && $winner === '') {
        $winner = simulateTournamentWinner($pdo, $teamsCount);
    }

    $stmt = $pdo->prepare('UPDATE tournaments SET name = ?, format = ?, teams_count = ?, start_date = ?, end_date = ?, status = ?, prize = ?, arena_name = ?, winner = ? WHERE id = ?');
    $stmt->execute([$name, $format, $teamsCount, $startDate, $endDate, $status, $prize, $arenaName, $winner, $tournamentId]);
    redirect('/tournaments?selected=' . $tournamentId . '&status=' . urlencode($status));
}

function handleDeleteTournament(PDO $pdo, int $tournamentId): void
{
    $stmt = $pdo->prepare('DELETE FROM tournaments WHERE id = ?');
    $stmt->execute([$tournamentId]);
    redirect('/tournaments');
}

function render(string $template, array $vars = []): void
{
    extract($vars, EXTR_SKIP);
    $templatePath = __DIR__ . '/templates/' . $template . '.html';
    if (!file_exists($templatePath)) {
        throw new RuntimeException('Template not found: ' . $templatePath);
    }
    include $templatePath;
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function jsonResponse(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function safe($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

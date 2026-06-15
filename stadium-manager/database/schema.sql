CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL,
    password TEXT NOT NULL
);

CREATE TABLE teams (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    rating INTEGER DEFAULT 1000
);

CREATE TABLE arenas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    surface TEXT DEFAULT 'Газон',
    capacity INTEGER,
    price INTEGER DEFAULT 0,
    status TEXT DEFAULT 'Свободна',
    sport_type TEXT DEFAULT 'Футбол',
    renter_id INTEGER,
    image_path TEXT DEFAULT '/static/img/arena-default.svg',
    rental_end_date TEXT DEFAULT NULL,
    address TEXT DEFAULT '',
    country TEXT DEFAULT 'Россия'
);

CREATE TABLE matches (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    team1 TEXT,
    team2 TEXT,
    arena TEXT,
    score1 INTEGER DEFAULT 0,
    score2 INTEGER DEFAULT 0,
    status TEXT DEFAULT 'scheduled'
);

CREATE TABLE tournaments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT,
    format TEXT,
    teams_count INTEGER DEFAULT 8,
    start_date TEXT,
    end_date TEXT,
    status TEXT DEFAULT 'active',
    prize TEXT,
    arena_name TEXT DEFAULT '',
    winner TEXT DEFAULT ''
);
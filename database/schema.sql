-- Схема базы данных системы электронного доступа (SQLite 3, 3НФ)

PRAGMA foreign_keys = ON;

-- 1. Уровни доступа (иерархическая модель допуска)
CREATE TABLE IF NOT EXISTS access_levels (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    level_rank INTEGER NOT NULL UNIQUE,
    code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    badge_class VARCHAR(30) NOT NULL DEFAULT 'secondary'
);

-- 2. Пользователи (владельцы электронных пропусков)
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name VARCHAR(150) NOT NULL,
    login VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    position VARCHAR(100) NOT NULL,
    department VARCHAR(100) NOT NULL,
    card_uid VARCHAR(30) NOT NULL UNIQUE,
    access_level_id INTEGER NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (access_level_id) REFERENCES access_levels(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

-- 3. Защищаемые объекты (физические зоны и цифровые ресурсы)
CREATE TABLE IF NOT EXISTS protected_objects (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name VARCHAR(120) NOT NULL,
    object_type VARCHAR(20) NOT NULL CHECK (object_type IN ('zone', 'resource')),
    location VARCHAR(120) NOT NULL,
    min_access_level_id INTEGER NOT NULL,
    description TEXT,
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    FOREIGN KEY (min_access_level_id) REFERENCES access_levels(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

-- 4. Журнал событий доступа
CREATE TABLE IF NOT EXISTS access_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    object_id INTEGER,
    card_uid_used VARCHAR(30) NOT NULL,
    decision VARCHAR(10) NOT NULL CHECK (decision IN ('GRANTED', 'DENIED')),
    reason VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    FOREIGN KEY (object_id) REFERENCES protected_objects(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
);

-- Индексы для ускорения выборок и фильтрации журнала
CREATE INDEX IF NOT EXISTS idx_users_level ON users(access_level_id);
CREATE INDEX IF NOT EXISTS idx_objects_level ON protected_objects(min_access_level_id);
CREATE INDEX IF NOT EXISTS idx_logs_created_at ON access_logs(created_at DESC);
CREATE INDEX IF NOT EXISTS idx_logs_user ON access_logs(user_id);
CREATE INDEX IF NOT EXISTS idx_logs_object ON access_logs(object_id);
CREATE INDEX IF NOT EXISTS idx_logs_decision ON access_logs(decision);

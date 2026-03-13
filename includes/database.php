<?php

class Database {
    private static $instance = null;
    private $pdo;

    public function __construct() {
        $dbPath = DB_PATH;
        $dataDir = dirname($dbPath);

        if (!is_dir($dataDir)) {
            mkdir($dataDir, 0755, true);
        }

        $isNew = !file_exists($dbPath);

        $this->pdo = new PDO("sqlite:$dbPath");
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('PRAGMA journal_mode=WAL');
        $this->pdo->exec('PRAGMA foreign_keys=ON');

        if ($isNew) {
            $this->createTables();
            $this->createDemoUser();
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getPDO() {
        return $this->pdo;
    }

    private function createTables() {
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT UNIQUE NOT NULL,
                password TEXT NOT NULL,
                name TEXT NOT NULL,
                total_points INTEGER DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ');

        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS exam_sessions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                session_type TEXT DEFAULT \'MAIN_EXAM\',
                current_position INTEGER DEFAULT 0,
                total_questions INTEGER DEFAULT 50,
                question_sequence TEXT DEFAULT \'[]\',
                session_answers TEXT DEFAULT \'[]\',
                started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                last_activity DATETIME DEFAULT CURRENT_TIMESTAMP,
                is_completed INTEGER DEFAULT 0,
                final_score INTEGER DEFAULT 0,
                FOREIGN KEY(user_id) REFERENCES users(id)
            )
        ');

        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS user_answers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                session_id INTEGER NOT NULL,
                question_id INTEGER NOT NULL,
                selected_answer TEXT,
                is_correct INTEGER DEFAULT 0,
                time_spent INTEGER DEFAULT 0,
                answered_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY(user_id) REFERENCES users(id),
                FOREIGN KEY(session_id) REFERENCES exam_sessions(id)
            )
        ');

        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS user_stats (
                user_id INTEGER PRIMARY KEY,
                total_solved INTEGER DEFAULT 0,
                total_correct INTEGER DEFAULT 0,
                best_exam_score INTEGER DEFAULT 0,
                completed_main_exams INTEGER DEFAULT 0,
                current_streak INTEGER DEFAULT 0,
                last_activity DATE,
                FOREIGN KEY(user_id) REFERENCES users(id)
            )
        ');

        // Indexes
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_exam_sessions_user ON exam_sessions(user_id, session_type, is_completed)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_user_answers_session ON user_answers(session_id, question_id)');
    }

    private function createDemoUser() {
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute(['demo@test.com']);
        if (!$stmt->fetch()) {
            $stmt = $this->pdo->prepare('INSERT INTO users (email, password, name) VALUES (?, ?, ?)');
            $stmt->execute(['demo@test.com', password_hash('123456', PASSWORD_DEFAULT), 'Demo Kullanıcı']);
            $userId = $this->pdo->lastInsertId();
            $stmt = $this->pdo->prepare('INSERT INTO user_stats (user_id) VALUES (?)');
            $stmt->execute([$userId]);
        }
    }
}

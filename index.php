<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/functions.php';

setSecurityHeaders();
setupDirectoryPermissions();

// Initialize database
$db = Database::getInstance();
$pdo = $db->getPDO();

// Auth check
if (empty($_SESSION['user_id'])) {
    header('Location: auth.php');
    exit;
}

$userName = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$userEmail = htmlspecialchars($_SESSION['user_email'], ENT_QUOTES, 'UTF-8');

// Get user stats
$stmt = $pdo->prepare('SELECT * FROM user_stats WHERE user_id = ?');
$stmt->execute([$_SESSION['user_id']]);
$userStats = $stmt->fetch() ?: [
    'total_solved' => 0, 'total_correct' => 0, 'best_exam_score' => 0,
    'completed_main_exams' => 0, 'current_streak' => 0
];

$page = $_GET['page'] ?? 'home';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sigorta Hakemliği Sınavı - Hibrit Çalışma Sistemi</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <!-- Top Navigation -->
    <nav class="top-nav">
        <div class="nav-brand">
            <h1>Sigorta Hakemliği Sınavı</h1>
        </div>
        <div class="nav-user">
            <span class="user-name"><?= $userName ?></span>
            <button class="btn btn-outline btn-sm" onclick="App.logout()">Çıkış</button>
        </div>
    </nav>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Mode Selector (Home) -->
        <section id="section-home" class="section">
            <!-- User Stats Bar -->
            <div class="stats-bar">
                <div class="stat-item">
                    <span class="stat-value"><?= $userStats['total_solved'] ?></span>
                    <span class="stat-label">Çözülen Soru</span>
                </div>
                <div class="stat-item">
                    <span class="stat-value"><?= $userStats['total_correct'] ?></span>
                    <span class="stat-label">Doğru</span>
                </div>
                <div class="stat-item">
                    <span class="stat-value"><?= $userStats['best_exam_score'] ?>%</span>
                    <span class="stat-label">En İyi Puan</span>
                </div>
                <div class="stat-item">
                    <span class="stat-value"><?= $userStats['completed_main_exams'] ?></span>
                    <span class="stat-label">Tamamlanan Sınav</span>
                </div>
            </div>

            <!-- Mode Cards -->
            <div class="mode-selector">
                <h2>Çalışma Modunu Seç</h2>
                <div class="mode-cards">
                    <!-- Ana Sınav -->
                    <div class="mode-card main-exam" onclick="App.selectMode('main-exam')">
                        <div class="mode-icon">&#127919;</div>
                        <h3>Ana Sınav Modu</h3>
                        <p>50 soruluk tam sınav deneyimi</p>
                        <div id="main-exam-status"></div>
                        <ul>
                            <li>Gerçek sınav formatı (5+5+5+10+25)</li>
                            <li>Çıkıp girme esnekliği</li>
                            <li>Kaldığın yerden devam et</li>
                            <li>Kapsamlı performans analizi</li>
                        </ul>
                        <button class="btn btn-primary">Başla</button>
                    </div>

                    <!-- Konu Bazlı Çalışma -->
                    <div class="mode-card topic-study disabled">
                        <div class="mode-icon">&#128218;</div>
                        <h3>Konu Bazlı Çalışma</h3>
                        <p>Zayıf alanlarını güçlendir</p>
                        <div class="coming-soon">Yakında...</div>
                        <ul>
                            <li>Kategori seçerek çalış</li>
                            <li>Sınırsız soru havuzu</li>
                            <li>Zayıf alan tespiti</li>
                            <li>İlerleme takibi</li>
                        </ul>
                        <button class="btn btn-secondary" disabled>Yakında</button>
                    </div>

                    <!-- Hızlı Test -->
                    <div class="mode-card quick-test disabled">
                        <div class="mode-icon">&#9889;</div>
                        <h3>Hızlı Test</h3>
                        <p>Anlık pratik testler</p>
                        <div class="coming-soon">Yakında...</div>
                        <ul>
                            <li>5, 10 veya 20 soruluk testler</li>
                            <li>Karışık kategoriler</li>
                            <li>Hızlı sonuç</li>
                            <li>Günlük pratik</li>
                        </ul>
                        <button class="btn btn-secondary" disabled>Yakında</button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Exam Interface -->
        <section id="section-exam" class="section" style="display:none;">
            <div class="exam-interface">
                <div class="exam-header">
                    <div class="progress-info">
                        <span class="progress-text">Soru <span id="current-q">1</span>/<span id="total-q">50</span></span>
                        <div class="progress-bar">
                            <div class="progress-fill" id="progress-fill" style="width: 0%"></div>
                        </div>
                    </div>
                    <div class="exam-actions">
                        <span class="category-badge" id="question-category"></span>
                        <button onclick="MainExam.pauseExam()" class="btn btn-outline btn-sm">Sınavı Duraklat</button>
                    </div>
                </div>

                <div class="question-container">
                    <div class="question-text">
                        <h3 id="question-title"></h3>
                    </div>

                    <div class="options" id="question-options"></div>

                    <div class="question-footer">
                        <button id="submit-btn" onclick="MainExam.submitAnswer()" class="btn btn-primary" disabled>Cevapla</button>
                    </div>
                </div>

                <!-- Answer Feedback -->
                <div id="answer-feedback" class="answer-feedback" style="display:none;">
                    <div class="feedback-icon" id="feedback-icon"></div>
                    <div class="feedback-text" id="feedback-text"></div>
                    <div class="feedback-explanation" id="feedback-explanation"></div>
                    <div class="feedback-reference" id="feedback-reference"></div>
                    <button onclick="MainExam.nextQuestion()" class="btn btn-primary">Sonraki Soru</button>
                </div>
            </div>
        </section>

        <!-- Results Section -->
        <section id="section-results" class="section" style="display:none;">
            <div class="results-container">
                <div class="results-header">
                    <h2>Sınav Sonuçları</h2>
                    <div class="score-circle" id="score-circle">
                        <span class="score-value" id="score-value">0%</span>
                    </div>
                </div>
                <div class="results-summary" id="results-summary"></div>
                <div class="category-breakdown" id="category-breakdown"></div>
                <div class="results-actions">
                    <button onclick="App.goHome()" class="btn btn-primary">Ana Sayfaya Dön</button>
                    <button onclick="MainExam.startNewExam()" class="btn btn-outline">Yeni Sınav Başlat</button>
                </div>
            </div>
        </section>
    </main>

    <script src="assets/js/app.js"></script>
    <script src="assets/js/main-exam.js"></script>
    <script>
        App.init();
    </script>
</body>
</html>

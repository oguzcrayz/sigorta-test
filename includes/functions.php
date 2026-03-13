<?php

function loadQuestions() {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    if (!file_exists(QUESTIONS_PATH)) {
        throw new Exception('Soru bankası bulunamadı');
    }

    $content = file_get_contents(QUESTIONS_PATH);
    $cache = json_decode($content, true);

    if ($cache === null) {
        throw new Exception('Soru bankası okunamadı');
    }

    return $cache;
}

function generateMainExamQuestionSet($pdo, $userId) {
    $questions = loadQuestions();
    $allQuestions = $questions['questions'];
    $distribution = [1 => 5, 2 => 5, 3 => 5, 4 => 10, 5 => 25];

    // Get previously answered question IDs for variety
    $stmt = $pdo->prepare('
        SELECT DISTINCT question_id FROM user_answers
        WHERE user_id = ?
        ORDER BY answered_at DESC
        LIMIT 200
    ');
    $stmt->execute([$userId]);
    $recentlyAnswered = array_column($stmt->fetchAll(), 'question_id');

    $selected = [];

    foreach ($distribution as $categoryId => $count) {
        $categoryQuestions = array_filter($allQuestions, fn($q) => $q['category_id'] == $categoryId);
        $categoryQuestions = array_values($categoryQuestions);

        // Prioritize unseen questions
        $unseen = array_filter($categoryQuestions, fn($q) => !in_array($q['id'], $recentlyAnswered));
        $unseen = array_values($unseen);

        if (count($unseen) >= $count) {
            shuffle($unseen);
            $picked = array_slice($unseen, 0, $count);
        } else {
            shuffle($categoryQuestions);
            $picked = array_slice($categoryQuestions, 0, $count);
        }

        foreach ($picked as $q) {
            $selected[] = ['q_id' => $q['id'], 'category_id' => $q['category_id']];
        }
    }

    shuffle($selected);
    return $selected;
}

function setupDirectoryPermissions() {
    $directories = ['data', 'logs', 'uploads', 'cache'];

    foreach ($directories as $dir) {
        $path = BASE_PATH . '/' . $dir;
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }
        // Block direct access
        $indexPath = $path . '/index.php';
        if (!file_exists($indexPath)) {
            file_put_contents($indexPath, '<?php http_response_code(403); exit("Forbidden"); ?>');
        }
    }
}

function passiveSessionCleanup($pdo) {
    // Run cleanup ~1% of requests
    if (mt_rand(1, 100) !== 1) return;

    try {
        $pdo->exec("
            DELETE FROM exam_sessions
            WHERE is_completed = 1
            AND datetime(last_activity, '+7 days') < datetime('now')
        ");
    } catch (Exception $e) {
        logError('Session cleanup failed', ['error' => $e->getMessage()]);
    }
}

<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

$db = Database::getInstance();
$pdo = $db->getPDO();

passiveSessionCleanup($pdo);

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'check_active':
        checkActiveSession($pdo);
        break;
    case 'start_new':
        startNewExamSession($pdo);
        break;
    case 'get_question':
        getCurrentQuestion($pdo);
        break;
    case 'submit_answer':
        submitAnswer($pdo, $input);
        break;
    case 'pause':
        pauseExam($pdo);
        break;
    case 'get_results':
        getExamResults($pdo);
        break;
    default:
        jsonResponse(['error' => 'Geçersiz işlem'], 400);
}

function checkActiveSession($pdo) {
    $userId = requireAuth();

    $stmt = $pdo->prepare('
        SELECT id, current_position, total_questions, started_at, last_activity
        FROM exam_sessions
        WHERE user_id = ? AND session_type = \'MAIN_EXAM\' AND is_completed = 0
        ORDER BY started_at DESC LIMIT 1
    ');
    $stmt->execute([$userId]);
    $session = $stmt->fetch();

    jsonResponse([
        'hasActiveSession' => !empty($session),
        'session' => $session ?: null
    ]);
}

function startNewExamSession($pdo) {
    $userId = requireAuth();

    // Close any active sessions
    $stmt = $pdo->prepare('
        UPDATE exam_sessions
        SET is_completed = 1, last_activity = datetime(\'now\')
        WHERE user_id = ? AND session_type = \'MAIN_EXAM\' AND is_completed = 0
    ');
    $stmt->execute([$userId]);

    // Generate personalized question set
    $questionSequence = generateMainExamQuestionSet($pdo, $userId);

    $stmt = $pdo->prepare('
        INSERT INTO exam_sessions (user_id, session_type, question_sequence, total_questions)
        VALUES (?, \'MAIN_EXAM\', ?, ?)
    ');
    $stmt->execute([$userId, json_encode($questionSequence), count($questionSequence)]);

    $sessionId = $pdo->lastInsertId();

    jsonResponse([
        'success' => true,
        'session' => [
            'id' => $sessionId,
            'current_position' => 0,
            'total_questions' => count($questionSequence)
        ]
    ]);
}

function getCurrentQuestion($pdo) {
    $userId = requireAuth();
    $sessionId = $_GET['session_id'] ?? 0;

    $stmt = $pdo->prepare('
        SELECT * FROM exam_sessions
        WHERE id = ? AND user_id = ? AND is_completed = 0
    ');
    $stmt->execute([$sessionId, $userId]);
    $session = $stmt->fetch();

    if (!$session) {
        jsonResponse(['error' => 'Aktif sınav oturumu bulunamadı'], 404);
    }

    $sequence = json_decode($session['question_sequence'], true);
    $position = $session['current_position'];

    if ($position >= count($sequence)) {
        jsonResponse(['error' => 'Tüm sorular tamamlandı', 'completed' => true]);
    }

    $currentQRef = $sequence[$position];
    $questions = loadQuestions();

    $question = null;
    foreach ($questions['questions'] as $q) {
        if ($q['id'] == $currentQRef['q_id']) {
            $question = $q;
            break;
        }
    }

    if (!$question) {
        jsonResponse(['error' => 'Soru bulunamadı'], 404);
    }

    // Update last activity
    $stmt = $pdo->prepare('UPDATE exam_sessions SET last_activity = datetime(\'now\') WHERE id = ?');
    $stmt->execute([$sessionId]);

    // Get category name
    $categoryName = '';
    foreach ($questions['categories'] as $cat) {
        if ($cat['id'] == $question['category_id']) {
            $categoryName = $cat['name'];
            break;
        }
    }

    jsonResponse([
        'position' => $position,
        'total' => $session['total_questions'],
        'question' => [
            'id' => $question['id'],
            'category' => $categoryName,
            'question' => $question['question'],
            'options' => $question['options'],
            'difficulty' => $question['difficulty']
        ]
    ]);
}

function submitAnswer($pdo, $input) {
    $userId = requireAuth();
    $sessionId = $input['session_id'] ?? 0;
    $selectedAnswer = $input['answer'] ?? '';
    $timeSpent = intval($input['time_spent'] ?? 0);

    if (empty($selectedAnswer) || !in_array($selectedAnswer, ['A', 'B', 'C', 'D', 'E'])) {
        jsonResponse(['error' => 'Geçerli bir cevap seçiniz'], 400);
    }

    $stmt = $pdo->prepare('
        SELECT * FROM exam_sessions
        WHERE id = ? AND user_id = ? AND is_completed = 0
    ');
    $stmt->execute([$sessionId, $userId]);
    $session = $stmt->fetch();

    if (!$session) {
        jsonResponse(['error' => 'Aktif sınav oturumu bulunamadı'], 404);
    }

    $sequence = json_decode($session['question_sequence'], true);
    $position = $session['current_position'];
    $answers = json_decode($session['session_answers'], true);

    if ($position >= count($sequence)) {
        jsonResponse(['error' => 'Tüm sorular zaten tamamlandı'], 400);
    }

    $currentQRef = $sequence[$position];
    $questions = loadQuestions();

    $question = null;
    foreach ($questions['questions'] as $q) {
        if ($q['id'] == $currentQRef['q_id']) {
            $question = $q;
            break;
        }
    }

    if (!$question) {
        jsonResponse(['error' => 'Soru bulunamadı'], 404);
    }

    $isCorrect = ($selectedAnswer === $question['correct']) ? 1 : 0;

    // Save to user_answers
    $stmt = $pdo->prepare('
        INSERT INTO user_answers (user_id, session_id, question_id, selected_answer, is_correct, time_spent)
        VALUES (?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([$userId, $sessionId, $question['id'], $selectedAnswer, $isCorrect, $timeSpent]);

    // Update session
    $answers[] = [
        'q_id' => $question['id'],
        'answer' => $selectedAnswer,
        'correct' => (bool)$isCorrect
    ];

    $newPosition = $position + 1;
    $isCompleted = ($newPosition >= count($sequence)) ? 1 : 0;
    $finalScore = 0;

    if ($isCompleted) {
        $correctCount = count(array_filter($answers, fn($a) => $a['correct']));
        $finalScore = round(($correctCount / count($sequence)) * 100);

        // Update user stats
        updateUserStats($pdo, $userId, count($sequence), $correctCount, $finalScore);
    }

    $stmt = $pdo->prepare('
        UPDATE exam_sessions
        SET current_position = ?, session_answers = ?, is_completed = ?, final_score = ?, last_activity = datetime(\'now\')
        WHERE id = ?
    ');
    $stmt->execute([$newPosition, json_encode($answers), $isCompleted, $finalScore, $sessionId]);

    $response = [
        'success' => true,
        'is_correct' => (bool)$isCorrect,
        'correct_answer' => $question['correct'],
        'explanation' => $question['explanation'],
        'reference' => $question['reference'],
        'position' => $newPosition,
        'total' => count($sequence),
        'is_completed' => (bool)$isCompleted
    ];

    if ($isCompleted) {
        $correctCount = count(array_filter($answers, fn($a) => $a['correct']));
        $response['final_score'] = $finalScore;
        $response['correct_count'] = $correctCount;
        $response['total_questions'] = count($sequence);
    }

    jsonResponse($response);
}

function pauseExam($pdo) {
    $userId = requireAuth();

    $stmt = $pdo->prepare('
        UPDATE exam_sessions
        SET last_activity = datetime(\'now\')
        WHERE user_id = ? AND session_type = \'MAIN_EXAM\' AND is_completed = 0
    ');
    $stmt->execute([$userId]);

    jsonResponse(['success' => true, 'message' => 'Sınav duraklatıldı']);
}

function getExamResults($pdo) {
    $userId = requireAuth();
    $sessionId = $_GET['session_id'] ?? 0;

    $stmt = $pdo->prepare('
        SELECT * FROM exam_sessions
        WHERE id = ? AND user_id = ? AND is_completed = 1
    ');
    $stmt->execute([$sessionId, $userId]);
    $session = $stmt->fetch();

    if (!$session) {
        jsonResponse(['error' => 'Sınav sonucu bulunamadı'], 404);
    }

    $answers = json_decode($session['session_answers'], true);
    $questions = loadQuestions();

    // Category breakdown
    $categoryStats = [];
    foreach ($questions['categories'] as $cat) {
        $categoryStats[$cat['id']] = [
            'name' => $cat['name'],
            'total' => 0,
            'correct' => 0
        ];
    }

    foreach ($answers as $ans) {
        foreach ($questions['questions'] as $q) {
            if ($q['id'] == $ans['q_id']) {
                $catId = $q['category_id'];
                $categoryStats[$catId]['total']++;
                if ($ans['correct']) {
                    $categoryStats[$catId]['correct']++;
                }
                break;
            }
        }
    }

    $correctCount = count(array_filter($answers, fn($a) => $a['correct']));

    jsonResponse([
        'session_id' => $session['id'],
        'final_score' => $session['final_score'],
        'correct_count' => $correctCount,
        'total_questions' => $session['total_questions'],
        'category_stats' => array_values($categoryStats),
        'started_at' => $session['started_at'],
        'completed_at' => $session['last_activity']
    ]);
}

function updateUserStats($pdo, $userId, $totalQuestions, $correctCount, $score) {
    $stmt = $pdo->prepare('SELECT * FROM user_stats WHERE user_id = ?');
    $stmt->execute([$userId]);
    $stats = $stmt->fetch();

    if ($stats) {
        $bestScore = max($stats['best_exam_score'], $score);
        $stmt = $pdo->prepare('
            UPDATE user_stats
            SET total_solved = total_solved + ?,
                total_correct = total_correct + ?,
                best_exam_score = ?,
                completed_main_exams = completed_main_exams + 1,
                current_streak = current_streak + 1,
                last_activity = date(\'now\')
            WHERE user_id = ?
        ');
        $stmt->execute([$totalQuestions, $correctCount, $bestScore, $userId]);
    } else {
        $stmt = $pdo->prepare('
            INSERT INTO user_stats (user_id, total_solved, total_correct, best_exam_score, completed_main_exams, current_streak, last_activity)
            VALUES (?, ?, ?, ?, 1, 1, date(\'now\'))
        ');
        $stmt->execute([$userId, $totalQuestions, $correctCount, $score]);
    }

    // Update user total points
    $stmt = $pdo->prepare('UPDATE users SET total_points = total_points + ? WHERE id = ?');
    $stmt->execute([$correctCount * 2, $userId]);
}

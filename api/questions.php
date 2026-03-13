<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'categories':
        getCategories();
        break;
    case 'count':
        getQuestionCount();
        break;
    default:
        jsonResponse(['error' => 'Geçersiz işlem'], 400);
}

function getCategories() {
    try {
        $questions = loadQuestions();
        jsonResponse(['categories' => $questions['categories']]);
    } catch (Exception $e) {
        logError('Categories load error', ['error' => $e->getMessage()]);
        jsonResponse(['error' => 'Kategoriler yüklenemedi'], 500);
    }
}

function getQuestionCount() {
    try {
        $questions = loadQuestions();
        $counts = [];
        foreach ($questions['categories'] as $cat) {
            $catQuestions = array_filter($questions['questions'], fn($q) => $q['category_id'] == $cat['id']);
            $counts[] = [
                'category_id' => $cat['id'],
                'category_name' => $cat['name'],
                'count' => count($catQuestions)
            ];
        }
        jsonResponse([
            'total' => count($questions['questions']),
            'by_category' => $counts
        ]);
    } catch (Exception $e) {
        logError('Question count error', ['error' => $e->getMessage()]);
        jsonResponse(['error' => 'Soru sayısı alınamadı'], 500);
    }
}

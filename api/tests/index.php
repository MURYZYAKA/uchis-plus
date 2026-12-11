<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/test_editor.php";
require_once __DIR__ . "/../middleware/auth.php";

$method = $_SERVER["REQUEST_METHOD"];

if (!in_array($method, [
    "GET", "POST", "PUT", "DELETE"
], true)) {
    header("Allow: GET, POST, PUT, DELETE");
    Response::error("Метод не поддерживается", 405);
}

$sectionId = filter_var(
    $_GET["section_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$sectionId   || $sectionId < 1) {
    Response::error("Некорректный ID раздела", 400);
}

try {
    $database = new Database();
    $connection = $database->connect();

    $user = Auth::requireRole(
        $connection,
        ["teacher", "admin"]
    );

    $write = $method !== "GET";

    if ($write) {
        $connection->beginTransaction();
    }

    TestEditor::section(
        $connection,
        $sectionId,
        $user,
        $write
    );

    // Получение списка тестов
    if ($method === "GET") {

        $query = $connection->prepare(
            "SELECT
                tests.*,
                (
                    SELECT COUNT(*)
                    FROM questions
                    WHERE questions.test_id = tests.id
                ) AS questions_count
            FROM tests
            WHERE section_id = ?
            ORDER BY id ASC"
        );

        $query->execute([$sectionId]);

        Response::success(
            "Тесты получены",
            $query->fetchAll()
        );
    }

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    if (!is_array($data)) {
        TestEditor::fail(
            $connection,
            "Некорректный JSON"
        );
    }

    // Проверяем существующий тест
    if ($method === "PUT" 
         || $method === "DELETE") {

        $id = $data["id"] ?? null;

        if (!is_int($id)   || $id < 1) {
            TestEditor::fail(
                $connection,
                "Некорректный ID теста"
            );
        }

        $test = TestEditor::test(
            $connection,
            $sectionId,
            $id,
            true
        );

        TestEditor::requireDraft(
            $connection,
            $test
        );
    }

    // Удаление теста
    if ($method === "DELETE") {

        $query = $connection->prepare(
            "DELETE FROM tests
            WHERE id = ? AND section_id = ?"
        );

        $query->execute([$id, $sectionId]);

        $connection->commit();

        Response::success(
            "Тест успешно удалён"
        );
    }

    // Получаем настройки теста
    $title = $data["title"] ?? "";
    $description = $data["description"] ?? "";
    $timeLimit = $data["time_limit"] ?? 15;
    $passingScore = $data["passing_score"] ?? 80;

    $shuffleQuestions =
        $data["shuffle_questions"] ?? true;

    $shuffleAnswers =
        $data["shuffle_answers"] ?? false;

    $showCorrectAnswers =
        $data["show_correct_answers"] ?? true;

    // Проверяем настройки
    if (!is_string($title) 
         || !is_string($description) 
         || !is_int($timeLimit) 
         || !is_int($passingScore) 
         || !is_bool($shuffleQuestions) 
         || !is_bool($shuffleAnswers) 
         || !is_bool($showCorrectAnswers)) {

        TestEditor::fail(
            $connection,
            "Некорректные данные"
        );
    }

    $title = trim($title);
    $description = trim($description);

    if (mb_strlen($title) < 2 
         || mb_strlen($title) > 150 
         || strlen($description) > 65535) {

        TestEditor::fail(
            $connection,
            "Некорректное название или описание"
        );
    }

    if ($timeLimit < 1   || $timeLimit > 180) {
        TestEditor::fail(
            $connection,
            "Время должно быть от 1 до 180 минут"
        );
    }

    if ($passingScore < 1 ||
        $passingScore > 100) {

        TestEditor::fail(
            $connection,
            "Проходной процент должен быть от 1 до 100"
        );
    }

    $params = [
        $title,
        $description,
        $timeLimit,
        $passingScore,
        (int) $shuffleQuestions,
        (int) $shuffleAnswers,
        (int) $showCorrectAnswers
    ];

    // Создание теста
    if ($method === "POST") {

        $query = $connection->prepare(
            "INSERT INTO tests
            (
                title,
                description,
                time_limit,
                passing_score,
                shuffle_questions,
                shuffle_answers,
                show_correct_answers,
                section_id,
                status
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'draft')"
        );

        $params[] = $sectionId;

        $query->execute($params);

        $testId = (int) $connection->lastInsertId();

        $connection->commit();

        Response::success(
            "Тест успешно создан",
            [
                "id" => $testId,
                "section_id" => $sectionId,
                "title" => $title,
                "status" => "draft"
            ],
            201
        );
    }

    // Редактирование теста
    if ($method === "PUT") {

        $query = $connection->prepare(
            "UPDATE tests
            SET
                title = ?,
                description = ?,
                time_limit = ?,
                passing_score = ?,
                shuffle_questions = ?,
                shuffle_answers = ?,
                show_correct_answers = ?
            WHERE id = ?
            AND section_id = ?"
        );

        $params[] = $id;
        $params[] = $sectionId;

        $query->execute($params);

        $connection->commit();

        Response::success(
            "Тест успешно обновлён",
            ["id" => $id]
        );
    }

} catch (PDOException $e) {

    if (isset($connection) &&
        $connection->inTransaction()) {
        $connection->rollBack();
    }

    Response::error(
        "Ошибка сервера при работе с тестами",
        500
    );
}
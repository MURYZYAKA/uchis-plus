<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/test_editor.php";
require_once __DIR__ . "/../middleware/auth.php";

$method = $_SERVER["REQUEST_METHOD"];

if (!in_array($method, ["GET", "PUT"], true)) {
    header("Allow: GET, PUT");
    Response::error("Метод не поддерживается", 405);
}

$sectionId = filter_var(
    $_GET["section_id"] ?? null,
    FILTER_VALIDATE_INT
);

$testId = filter_var(
    $_GET["test_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$sectionId   || $sectionId < 1 
     || !$testId   || $testId < 1) {

    Response::error("Некорректные ID", 400);
}

try {
    $database = new Database();
    $connection = $database->connect();

    $user = Auth::requireRole(
        $connection,
        ["teacher", "admin"]
    );

    $write = $method === "PUT";

    if ($write) {
        $connection->beginTransaction();
    }

    TestEditor::section(
        $connection,
        $sectionId,
        $user,
        $write
    );

    $test = TestEditor::test(
        $connection,
        $sectionId,
        $testId,
        $write
    );

    // Получение вопросов
    if ($method === "GET") {

        $query = $connection->prepare(
            "SELECT *
            FROM questions
            WHERE test_id = ?
            ORDER BY sort_order ASC"
        );

        $query->execute([$testId]);

        $questions = $query->fetchAll();

        $optionsQuery = $connection->prepare(
            "SELECT *
            FROM question_options
            WHERE question_id = ?
            ORDER BY sort_order ASC"
        );

        foreach ($questions as &$question) {

            $optionsQuery->execute([
                $question["id"]
            ]);

            $question["options"] =
                $optionsQuery->fetchAll();
        }

        unset($question);

        Response::success(
            "Вопросы теста получены",
            $questions
        );
    }

    // Проверяем возможность редактирования
    TestEditor::requireDraft(
        $connection,
        $test
    );

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    $questions = $data["questions"] ?? null;

    if (!is_array($questions) 
         || array_values($questions) !== $questions 
         || count($questions) > 100) {

        TestEditor::fail(
            $connection,
            "Некорректный список вопросов"
        );
    }

    // Проверяем каждый вопрос
    foreach ($questions as $question) {

        $text = $question["question_text"] ?? "";
        $type = $question["question_type"] ?? "";
        $points = $question["points"] ?? 1;
        $explanation = $question["explanation"] ?? "";
        $options = $question["options"] ?? null;

        if (!is_string($text) 
             || trim($text) === "" 
             || strlen($text) > 65535 
             || !is_string($explanation) 
             || strlen($explanation) > 65535 
             || !is_int($points) 
             || $points < 1 
             || $points > 1000 
             || !in_array($type, [
                "single",
                "multiple"
            ], true)) {

            TestEditor::fail(
                $connection,
                "Некорректные данные вопроса"
            );
        }

        if (!is_array($options) 
             || array_values($options) !== $options 
             || count($options) < 2 
             || count($options) > 20) {

            TestEditor::fail(
                $connection,
                "Вопрос должен иметь от 2 до 20 вариантов ответа"
            );
        }

        $correctCount = 0;

        foreach ($options as $option) {

            $optionText =
                $option["option_text"] ?? "";

            $isCorrect =
                $option["is_correct"] ?? null;

            if (!is_string($optionText) 
                 || trim($optionText) === "" 
                 || strlen($optionText) > 65535 ||
                !is_bool($isCorrect)) {

                TestEditor::fail(
                    $connection,
                    "Некорректный вариант ответа"
                );
            }

            if ($isCorrect) {
                $correctCount++;
            }
        }

        // Проверка одиночного выбора
        if ($type === "single" &&
            $correctCount !== 1) {

            TestEditor::fail(
                $connection,
                "Одиночный выбор должен иметь один правильный ответ"
            );
        }

        // Проверка множественного выбора
        if ($type === "multiple" &&
            $correctCount < 2) {

            TestEditor::fail(
                $connection,
                "Множественный выбор должен иметь минимум два правильных ответа"
            );
        }
    }

    // Удаляем предыдущую версию вопросов
    $query = $connection->prepare(
        "DELETE FROM questions
        WHERE test_id = ?"
    );

    $query->execute([$testId]);

    // Подготавливаем добавление вопросов
    $questionQuery = $connection->prepare(
        "INSERT INTO questions
        (
            test_id,
            question_text,
            question_type,
            points,
            explanation,
            sort_order
        )
        VALUES (?, ?, ?, ?, ?, ?)"
    );

    // Подготавливаем добавление ответов
    $optionQuery = $connection->prepare(
        "INSERT INTO question_options
        (
            question_id,
            option_text,
            is_correct,
            sort_order
        )
        VALUES (?, ?, ?, ?)"
    );

    $totalPoints = 0;

    // Сохраняем новую версию вопросов
    foreach ($questions as $index => $question) {

        $points = $question["points"] ?? 1;

        $questionQuery->execute([
            $testId,
            trim($question["question_text"]),
            $question["question_type"],
            $points,
            trim($question["explanation"] ?? ""),
            $index + 1
        ]);

        $questionId =
            (int) $connection->lastInsertId();

        $totalPoints += $points;

        foreach (
            $question["options"] as
            $optionIndex => $option
        ) {

            $optionQuery->execute([
                $questionId,
                trim($option["option_text"]),
                (int) $option["is_correct"],
                $optionIndex + 1
            ]);
        }
    }

    $connection->commit();

    Response::success(
        "Вопросы успешно сохранены",
        [
            "test_id" => $testId,
            "questions_count" => count($questions),
            "max_points" => $totalPoints
        ]
    );

} catch (PDOException $e) {

    if (isset($connection) &&
        $connection->inTransaction()) {
        $connection->rollBack();
    }

    Response::error(
        "Ошибка при сохранении вопросов",
        500
    );
}
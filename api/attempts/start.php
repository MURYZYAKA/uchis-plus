<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/testing.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    Response::error("Метод не поддерживается", 405);
}

try {
    $db = (new Database())->connect();

    $user = Auth::requireRole($db, ["student"]);

    $data = json_decode(
        file_get_contents("php://input"), true
    );

    $testId = $data["test_id"] ?? null;

    if (!is_int($testId)   || $testId < 1) {
        Response::error("Некорректный ID теста", 400);
    }

    // Определяем курс
    $query = $db->prepare(
        "SELECT sections.course_id
        FROM tests
        INNER JOIN sections
            ON tests.section_id = sections.id
        WHERE tests.id = ?"
    );

    $query->execute([$testId]);

    $courseId = (int) $query->fetchColumn();

    if (!$courseId) {
        Response::error("Тест не найден", 404);
    }

    $db->beginTransaction();

    // Блокируем запись курса на время операции
    $query = $db->prepare(
        "SELECT status
        FROM courses
        WHERE id = ?
        FOR UPDATE"
    );

    $query->execute([$courseId]);

    $courseStatus = $query->fetchColumn();

    if (!in_array($courseStatus, [
        "published", "hidden"
    ], true)) {

        Testing::fail(
            $db,
            "Курс недоступен для обучения",
            403
        );
    }

    // Проверяем запись студента
    $query = $db->prepare(
        "SELECT *
        FROM enrollments
        WHERE student_id = ?
        AND course_id = ?
        FOR UPDATE"
    );

    $query->execute([
        $user["id"], $courseId
    ]);

    $enrollment = $query->fetch();

    if (!$enrollment 
         || $enrollment["status"] !== "active") {

        Testing::fail(
            $db,
            "Нет активной записи на курс",
            403
        );
    }

    $enrollmentId = (int) $enrollment["id"];

    // Получаем настройки теста
    $query = $db->prepare(
        "SELECT
            tests.*,
            sections.sort_order AS section_order
        FROM tests
        INNER JOIN sections
            ON tests.section_id = sections.id
        WHERE tests.id = ?
        AND sections.course_id = ?
        FOR UPDATE"
    );

    $query->execute([$testId, $courseId]);

    $test = $query->fetch();

    if (!$test || $test["status"] !== "published") {

        Testing::fail(
            $db,
            "Тест недоступен",
            404
        );
    }

    // Проверяем прохождение необходимых уроков
    $query = $db->prepare(
        "SELECT COUNT(*)
        FROM lessons
        INNER JOIN sections
            ON lessons.section_id = sections.id
        LEFT JOIN lesson_progress
            ON lesson_progress.lesson_id = lessons.id
            AND lesson_progress.enrollment_id = ?
            AND lesson_progress.status = 'completed'
        WHERE sections.course_id = ?
        AND sections.sort_order <= ?
        AND lessons.status = 'published'
        AND lesson_progress.id IS NULL"
    );

    $query->execute([
        $enrollmentId,
        $courseId,
        $test["section_order"]
    ]);

    if ((int) $query->fetchColumn() > 0) {

        Testing::fail(
            $db,
            "Сначала необходимо пройти уроки раздела и предыдущих разделов",
            403
        );
    }

    $questions = Testing::questions($db, $testId);

    if (count($questions) === 0) {
        Testing::fail($db, "Тест не содержит вопросов", 409);
    }

    // Ищем незавершённую попытку
    $query = $db->prepare(
        "SELECT *
        FROM test_attempts
        WHERE enrollment_id = ?
        AND test_id = ?
        AND status = 'in_progress'
        ORDER BY id DESC
        LIMIT 1
        FOR UPDATE"
    );

    $query->execute([
        $enrollmentId, $testId
    ]);

    $existing = $query->fetch();

    if ($existing) {

        if (!Testing::expired($db, $existing["id"])) {

            $result = Testing::result(
                $db,
                $existing["id"],
                $test,
                $questions
            );

            $db->commit();

            Response::success(
                "Текущая попытка восстановлена",
                $result
            );
        }

        Testing::finish(
            $db,
            $existing,
            $questions,
            $courseId,
            true
        );
    }

    // Формируем порядок вопросов
    $questionOrder = array_keys($questions);

    if ((bool) $test["shuffle_questions"]) {
        shuffle($questionOrder);
    }

    // Формируем порядок вариантов ответов
    $optionOrder = [];
    $maxPoints = 0;

    foreach ($questions as $questionId => $question) {

        $options = array_keys($question["options"]);

        if ((bool) $test["shuffle_answers"]) {
            shuffle($options);
        }

        $optionOrder[$questionId] = $options;

        $maxPoints += (int) $question["points"];
    }

    if ($maxPoints < 1) {
        Testing::fail($db, "Некорректные баллы теста", 409);
    }

    // Определяем номер новой попытки
    $query = $db->prepare(
        "SELECT COALESCE(MAX(attempt_number), 0) + 1
        FROM test_attempts
        WHERE enrollment_id = ?
        AND test_id = ?"
    );

    $query->execute([
        $enrollmentId, $testId
    ]);

    $attemptNumber = (int) $query->fetchColumn();

    // Создаём попытку и запускаем серверный таймер
    $query = $db->prepare(
        "INSERT INTO test_attempts
        (
            enrollment_id,
            test_id,
            attempt_number,
            started_at,
            expires_at,
            question_order,
            option_order,
            max_points,
            passing_score,
            status
        )
        VALUES (
            ?, ?, ?,
            CURRENT_TIMESTAMP,
            TIMESTAMPADD(MINUTE, ?, CURRENT_TIMESTAMP),
            ?, ?, ?, ?, 'in_progress'
        )"
    );

    $query->execute([
        $enrollmentId,
        $testId,
        $attemptNumber,
        (int) $test["time_limit"],
        json_encode($questionOrder),
        json_encode((object) $optionOrder),
        $maxPoints,
        (int) $test["passing_score"]
    ]);

    $attemptId = (int) $db->lastInsertId();

    $result = Testing::result(
        $db,
        $attemptId,
        $test,
        $questions
    );

    $db->commit();

    Response::success(
        "Тестирование начато",
        $result,
        201
    );

} catch (Throwable $e) {

    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    Response::error(
        "Ошибка при запуске тестирования",
        500
    );
}
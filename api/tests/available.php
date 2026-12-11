<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

$courseId = filter_var(
    $_GET["course_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$courseId   || $courseId < 1) {
    Response::error("Некорректный ID курса", 400);
}

try {
    $db = (new Database())->connect();

    $user = Auth::requireRole($db, ["student"]);

    // Проверяем существование курса
    $query = $db->prepare(
        "SELECT id, title, status
        FROM courses
        WHERE id = ?"
    );

    $query->execute([$courseId]);

    $course = $query->fetch();

    if (!$course) {
        Response::error("Курс не найден", 404);
    }

    // Проверяем доступность курса
    if (!in_array($course["status"], [
        "published",
        "hidden"
    ], true)) {

        Response::error(
            "Курс недоступен для обучения",
            403
        );
    }

    // Проверяем запись студента на курс
    $query = $db->prepare(
        "SELECT id, status
        FROM enrollments
        WHERE student_id = ?
        AND course_id = ?"
    );

    $query->execute([
        $user["id"],
        $courseId
    ]);

    $enrollment = $query->fetch();

    if (!$enrollment 
         || $enrollment["status"] === "cancelled") {

        Response::error(
            "Вы не записаны на этот курс",
            403
        );
    }

    $enrollmentId = (int) $enrollment["id"];

    // Получаем опубликованные тесты
    $query = $db->prepare(
        "SELECT
            tests.id,
            tests.title,
            tests.description,
            tests.time_limit,
            tests.passing_score,

            sections.id AS section_id,
            sections.title AS section_title,
            sections.sort_order AS section_order,

            (
                SELECT COUNT(*)
                FROM questions
                WHERE questions.test_id = tests.id
            ) AS questions_count,

            (
                SELECT COALESCE(SUM(points), 0)
                FROM questions
                WHERE questions.test_id = tests.id
            ) AS max_points

        FROM tests

        INNER JOIN sections
            ON tests.section_id = sections.id

        WHERE sections.course_id = ?
        AND tests.status = 'published'

        ORDER BY
            sections.sort_order ASC,
            tests.id ASC"
    );

    $query->execute([$courseId]);

    $tests = $query->fetchAll();

    // Проверка необходимых уроков
    $lessonsQuery = $db->prepare(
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

    // Получение последней попытки
    $attemptQuery = $db->prepare(
        "SELECT
            id,
            attempt_number,
            score_percent,
            is_passed,
            status,
            expires_at,

            expires_at <= CURRENT_TIMESTAMP
                AS time_expired

        FROM test_attempts

        WHERE enrollment_id = ?
        AND test_id = ?

        ORDER BY attempt_number DESC

        LIMIT 1"
    );

    // Проверка успешного прохождения теста
    $passedQuery = $db->prepare(
        "SELECT COUNT(*)
        FROM test_attempts
        WHERE enrollment_id = ?
        AND test_id = ?
        AND status = 'completed'
        AND is_passed = 1"
    );

    foreach ($tests as &$test) {

        $testId = (int) $test["id"];

        // Проверяем непройденные уроки
        $lessonsQuery->execute([
            $enrollmentId,
            $courseId,
            $test["section_order"]
        ]);

        $remainingLessons =
            (int) $lessonsQuery->fetchColumn();

        // Получаем последнюю попытку
        $attemptQuery->execute([
            $enrollmentId,
            $testId
        ]);

        $attempt = $attemptQuery->fetch();

        // Проверяем успешное прохождение
        $passedQuery->execute([
            $enrollmentId,
            $testId
        ]);

        $isPassed =
            (int) $passedQuery->fetchColumn() > 0;

        $test["id"] = $testId;

        $test["time_limit"] =
            (int) $test["time_limit"];

        $test["passing_score"] =
            (int) $test["passing_score"];

        $test["questions_count"] =
            (int) $test["questions_count"];

        $test["max_points"] =
            (int) $test["max_points"];

        $test["remaining_lessons"] =
            $remainingLessons;

        $test["is_locked"] =
            $remainingLessons > 0;

        $test["is_passed"] = $isPassed;

        $test["can_start"] =
            $remainingLessons === 0 &&
            $enrollment["status"] === "active" &&
            $test["questions_count"] > 0 &&
            $test["max_points"] > 0;

        $test["active_attempt_id"] = null;

        $test["last_attempt"] = null;

        if ($attempt) {

            $test["last_attempt"] = [
                "id" => (int) $attempt["id"],

                "attempt_number" =>
                    (int) $attempt["attempt_number"],

                "score_percent" =>
                    $attempt["score_percent"] !== null
                        ? (float) $attempt["score_percent"]
                        : null,

                "is_passed" =>
                    $attempt["is_passed"] !== null
                        ? (bool) $attempt["is_passed"]
                        : null,

                "status" => $attempt["status"],

                "time_expired" =>
                    $attempt["status"] === "in_progress" &&
                    (bool) $attempt["time_expired"]
            ];

            if ($attempt["status"] === "in_progress" &&
                !(bool) $attempt["time_expired"] &&
                $test["can_start"]) {

                $test["active_attempt_id"] =
                    (int) $attempt["id"];
            }
        }

        // Определяем статус для интерфейса
        if ($test["is_locked"]) {

            $test["display_status"] = "locked";

        } elseif ($test["active_attempt_id"] !== null) {

            $test["display_status"] = "in_progress";

        } elseif ($isPassed) {

            $test["display_status"] = "passed";

        } elseif ($test["can_start"]) {

            $test["display_status"] = "available";

        } else {

            $test["display_status"] = "unavailable";
        }
    }

    unset($test);

    Response::success(
        "Список тестов получен",
        [
            "course_id" => $courseId,
            "course_title" => $course["title"],
            "enrollment_id" => $enrollmentId,
            "tests" => $tests
        ]
    );

} catch (Throwable $e) {

    Response::error(
        "Ошибка при получении тестов",
        500
    );
}
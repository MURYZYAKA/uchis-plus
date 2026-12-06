<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

try {
    $db = (new Database())->connect();

    $user = Auth::requireRole(
        $db,
        ["student"]
    );

    $query = $db->prepare(
        "SELECT
            test_attempts.id AS attempt_id,
            test_attempts.attempt_number,

            tests.id AS test_id,
            tests.title AS test_title,

            courses.id AS course_id,
            courses.title AS course_title,

            test_attempts.started_at,
            test_attempts.finished_at,

            test_attempts.earned_points,
            test_attempts.max_points,
            test_attempts.score_percent,
            test_attempts.passing_score,
            test_attempts.is_passed,
            test_attempts.status,

            TIMESTAMPDIFF(
                SECOND,
                test_attempts.started_at,
                test_attempts.finished_at
            ) AS duration_seconds

        FROM test_attempts

        INNER JOIN enrollments
            ON test_attempts.enrollment_id = enrollments.id

        INNER JOIN tests
            ON test_attempts.test_id = tests.id

        INNER JOIN courses
            ON enrollments.course_id = courses.id

        WHERE enrollments.student_id = ?
        AND test_attempts.status IN (
            'completed',
            'expired'
        )

        ORDER BY test_attempts.finished_at DESC"
    );

    $query->execute([
        $user["id"]
    ]);

    $history = $query->fetchAll();

    foreach ($history as &$item) {

        $item["attempt_id"] =
            (int) $item["attempt_id"];

        $item["earned_points"] =
            (int) $item["earned_points"];

        $item["max_points"] =
            (int) $item["max_points"];

        $item["score_percent"] =
            (float) $item["score_percent"];

        $item["is_passed"] =
            (bool) $item["is_passed"];

        $item["duration_seconds"] =
            (int) $item["duration_seconds"];
    }

    unset($item);

    Response::success(
        "История тестирования получена",
        $history
    );

} catch (PDOException $e) {

    Response::error(
        "Ошибка получения истории тестирования",
        500
    );
}
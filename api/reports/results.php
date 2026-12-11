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

    $user = Auth::requireRole(
        $db,
        ["teacher", "admin"]
    );

    // Проверяем курс
    $query = $db->prepare(
        "SELECT id, title, teacher_id
        FROM courses
        WHERE id = ?"
    );

    $query->execute([$courseId]);

    $course = $query->fetch();

    if (!$course) {
        Response::error("Курс не найден", 404);
    }

    // Проверяем права доступа
    if ($user["role"] !== "admin" &&
        (int) $course["teacher_id"] !==
        (int) $user["id"]) {

        Response::error(
            "Недостаточно прав доступа",
            403
        );
    }

    // Получаем результаты тестирования
    $sql = "SELECT
                test_attempts.id AS attempt_id,
                test_attempts.attempt_number,

                users.id AS student_id,
                users.fullname,
                users.email,

                tests.id AS test_id,
                tests.title AS test_title,

                sections.title AS section_title,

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
                ON test_attempts.enrollment_id =
                   enrollments.id

            INNER JOIN users
                ON enrollments.student_id = users.id

            INNER JOIN tests
                ON test_attempts.test_id = tests.id

            INNER JOIN sections
                ON tests.section_id = sections.id

            WHERE enrollments.course_id = ?
            AND sections.course_id = ?
            AND enrollments.status <> 'cancelled'

            AND test_attempts.status IN (
                'completed',
                'expired'
            )";

    $params = [$courseId, $courseId];

    // Фильтрация по студенту
    if (isset($_GET["student_id"])) {

        $studentId = filter_var(
            $_GET["student_id"],
            FILTER_VALIDATE_INT
        );

        if (!$studentId   || $studentId < 1) {
            Response::error(
                "Некорректный ID студента",
                400
            );
        }

        $sql .= " AND users.id = ?";

        $params[] = $studentId;
    }

    // Фильтрация по тесту
    if (isset($_GET["test_id"])) {

        $testId = filter_var(
            $_GET["test_id"],
            FILTER_VALIDATE_INT
        );

        if (!$testId || $testId < 1) {
            Response::error(
                "Некорректный ID теста",
                400
            );
        }

        $sql .= " AND tests.id = ?";

        $params[] = $testId;
    }

    $sql .= " ORDER BY
                test_attempts.finished_at DESC,
                test_attempts.id DESC";

    $query = $db->prepare($sql);
    $query->execute($params);

    $results = $query->fetchAll();

    $passed = 0;
    $failed = 0;
    $expired = 0;

    $scoreSum = 0;
    $completedAttempts = 0;

    foreach ($results as &$result) {

        $result["attempt_id"] =
            (int) $result["attempt_id"];

        $result["student_id"] =
            (int) $result["student_id"];

        $result["test_id"] =
            (int) $result["test_id"];

        $result["attempt_number"] =
            (int) $result["attempt_number"];

        $result["earned_points"] =
            (int) $result["earned_points"];

        $result["max_points"] =
            (int) $result["max_points"];

        $result["passing_score"] =
            (int) $result["passing_score"];

        $result["score_percent"] =
            (float) $result["score_percent"];

        $result["is_passed"] =
            (bool) $result["is_passed"];

        $result["duration_seconds"] =
            (int) $result["duration_seconds"];

        // Подсчитываем результаты
        if ($result["status"] === "expired") {

            $expired++;

        } else {

            $completedAttempts++;

            $scoreSum +=
                $result["score_percent"];

            if ($result["is_passed"]) {
                $passed++;
            } else {
                $failed++;
            }
        }
    }

    unset($result);

    $totalAttempts = count($results);

    Response::success(
        "Результаты тестирования получены",
        [
            "course_id" => $courseId,
            "course_title" => $course["title"],

            "statistics" => [
                "total_attempts" => $totalAttempts,
                "passed_attempts" => $passed,
                "failed_attempts" => $failed,
                "expired_attempts" => $expired,

                "average_score" =>
                    $completedAttempts > 0
                        ? round(
                            $scoreSum /
                            $completedAttempts,
                            2
                        )
                        : null,

                "success_percent" =>
                    $totalAttempts > 0
                        ? round(
                            $passed /
                            $totalAttempts * 100,
                            2
                        )
                        : 0
            ],

            "results" => $results
        ]
    );

} catch (Throwable $e) {

    Response::error(
        "Ошибка при получении результатов тестирования",
        500
    );
}
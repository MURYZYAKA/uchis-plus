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

if (!$courseId || $courseId < 1) {
    Response::error("Некорректный ID курса", 400);
}

try {
    $db = (new Database())->connect();

    $user = Auth::requireRole(
        $db,
        ["teacher", "admin"]
    );

    // Получаем информацию о курсе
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

    // Проверяем права преподавателя
    if ($user["role"] !== "admin" &&
        (int) $course["teacher_id"] !==
        (int) $user["id"]) {

        Response::error(
            "Недостаточно прав доступа",
            403
        );
    }

    // Количество опубликованных уроков
    $query = $db->prepare(
        "SELECT COUNT(*)
        FROM lessons
        INNER JOIN sections
            ON lessons.section_id = sections.id
        WHERE sections.course_id = ?
        AND lessons.status = 'published'"
    );

    $query->execute([$courseId]);

    $totalLessons = (int) $query->fetchColumn();

    // Количество опубликованных тестов
    $query = $db->prepare(
        "SELECT COUNT(*)
        FROM tests
        INNER JOIN sections
            ON tests.section_id = sections.id
        WHERE sections.course_id = ?
        AND tests.status = 'published'"
    );

    $query->execute([$courseId]);

    $totalTests = (int) $query->fetchColumn();

    // Получаем список студентов
    $query = $db->prepare(
        "SELECT
            users.id AS student_id,
            users.fullname,
            users.email,
            users.status AS account_status,

            enrollments.id AS enrollment_id,
            enrollments.status AS enrollment_status,
            enrollments.enrolled_at,
            enrollments.completed_at,

            (
                SELECT COUNT(*)
                FROM lesson_progress

                INNER JOIN lessons
                    ON lesson_progress.lesson_id = lessons.id

                INNER JOIN sections
                    ON lessons.section_id = sections.id

                WHERE lesson_progress.enrollment_id =
                    enrollments.id

                AND sections.course_id =
                    enrollments.course_id

                AND lesson_progress.status = 'completed'
                AND lessons.status = 'published'
            ) AS completed_lessons,

            (
                SELECT COUNT(DISTINCT test_attempts.test_id)
                FROM test_attempts

                INNER JOIN tests
                    ON test_attempts.test_id = tests.id

                INNER JOIN sections
                    ON tests.section_id = sections.id

                WHERE test_attempts.enrollment_id =
                    enrollments.id

                AND sections.course_id =
                    enrollments.course_id

                AND tests.status = 'published'
                AND test_attempts.status = 'completed'
                AND test_attempts.is_passed = 1

            ) AS passed_tests,

            (
                SELECT AVG(score_percent)
                FROM test_attempts
                WHERE enrollment_id = enrollments.id
                AND status = 'completed'
            ) AS average_score,

            (
                SELECT COUNT(*)
                FROM test_attempts
                WHERE enrollment_id = enrollments.id
                AND status IN ('completed', 'expired')
            ) AS attempts_count

        FROM enrollments

        INNER JOIN users
            ON enrollments.student_id = users.id

        WHERE enrollments.course_id = ?
        AND enrollments.status <> 'cancelled'

        ORDER BY users.fullname ASC"
    );

    $query->execute([$courseId]);

    $students = $query->fetchAll();

    foreach ($students as &$student) {

        $student["student_id"] =
            (int) $student["student_id"];

        $student["enrollment_id"] =
            (int) $student["enrollment_id"];

        $student["completed_lessons"] =
            (int) $student["completed_lessons"];

        $student["passed_tests"] =
            (int) $student["passed_tests"];

        $student["attempts_count"] =
            (int) $student["attempts_count"];

        $student["total_lessons"] = $totalLessons;

        $student["total_tests"] = $totalTests;

        $student["average_score"] =
            $student["average_score"] !== null
                ? round((float) $student["average_score"], 2)
                : null;

        // Рассчитываем прогресс студента
        $student["progress_percent"] =
            $totalLessons > 0
                ? round(
                    $student["completed_lessons"] /
                    $totalLessons * 100,
                    2
                )
                : 0;

        $student["tests_percent"] =
            $totalTests > 0
                ? round(
                    $student["passed_tests"] /
                    $totalTests * 100,
                    2
                )
                : 0;
    }

    unset($student);

    Response::success(
        "Список студентов получен",
        [
            "course_id" => $courseId,
            "course_title" => $course["title"],
            "total_students" => count($students),
            "students" => $students
        ]
    );

} catch (Throwable $e) {

    Response::error(
        "Ошибка при получении успеваемости студентов",
        500
    );
}
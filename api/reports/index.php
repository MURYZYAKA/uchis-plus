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
        ["teacher", "admin"]
    );

    $sql = "SELECT
                courses.id,
                courses.title,
                courses.status,

                users.fullname AS teacher,

                (
                    SELECT COUNT(*)
                    FROM enrollments
                    WHERE course_id = courses.id
                    AND status <> 'cancelled'
                ) AS students_count,

                (
                    SELECT COUNT(*)
                    FROM enrollments
                    WHERE course_id = courses.id
                    AND status = 'active'
                ) AS active_students,

                (
                    SELECT COUNT(*)
                    FROM enrollments
                    WHERE course_id = courses.id
                    AND status = 'completed'
                ) AS completed_students,

                (
                    SELECT COUNT(*)
                    FROM lessons
                    INNER JOIN sections
                        ON lessons.section_id = sections.id
                    WHERE sections.course_id = courses.id
                    AND lessons.status = 'published'
                ) AS total_lessons,

                (
                    SELECT COUNT(*)
                    FROM tests
                    INNER JOIN sections
                        ON tests.section_id = sections.id
                    WHERE sections.course_id = courses.id
                    AND tests.status = 'published'
                ) AS total_tests,

                (
                    SELECT COUNT(*)
                    FROM lesson_progress
                    INNER JOIN enrollments
                        ON lesson_progress.enrollment_id =
                           enrollments.id
                    INNER JOIN lessons
                        ON lesson_progress.lesson_id =
                           lessons.id
                    INNER JOIN sections
                        ON lessons.section_id = sections.id
                    WHERE enrollments.course_id = courses.id
                    AND sections.course_id = courses.id
                    AND enrollments.status <> 'cancelled'
                    AND lesson_progress.status = 'completed'
                    AND lessons.status = 'published'
                ) AS completed_lessons,

                (
                    SELECT AVG(test_attempts.score_percent)
                    FROM test_attempts
                    INNER JOIN enrollments
                        ON test_attempts.enrollment_id =
                           enrollments.id
                    WHERE enrollments.course_id = courses.id
                    AND enrollments.status <> 'cancelled'
                    AND test_attempts.status = 'completed'
                ) AS average_score

            FROM courses

            INNER JOIN users
                ON courses.teacher_id = users.id

            WHERE 1 = 1";

    $params = [];

    // Преподаватель видит только свои курсы
    if ($user["role"] === "teacher") {

        $sql .= " AND courses.teacher_id = ?";

        $params[] = $user["id"];
    }

    $sql .= " ORDER BY courses.created_at DESC";

    $query = $db->prepare($sql);
    $query->execute($params);

    $courses = $query->fetchAll();

    $totalStudents = 0;
    $totalCompleted = 0;

    foreach ($courses as &$course) {

        $course["id"] = (int) $course["id"];

        $course["students_count"] =
            (int) $course["students_count"];

        $course["active_students"] =
            (int) $course["active_students"];

        $course["completed_students"] =
            (int) $course["completed_students"];

        $course["total_lessons"] =
            (int) $course["total_lessons"];

        $course["total_tests"] =
            (int) $course["total_tests"];

        $course["completed_lessons"] =
            (int) $course["completed_lessons"];

        $course["average_score"] =
            $course["average_score"] !== null
                ? round((float) $course["average_score"], 2)
                : null;

        // Максимальное число прохождений уроков
        $possibleLessons =
            $course["students_count"] *
            $course["total_lessons"];

        // Средний прогресс обучения
        $course["average_progress"] =
            $possibleLessons > 0
                ? round(
                    $course["completed_lessons"] /
                    $possibleLessons * 100,
                    2
                )
                : 0;

        // Процент завершения курса
        $course["completion_percent"] =
            $course["students_count"] > 0
                ? round(
                    $course["completed_students"] /
                    $course["students_count"] * 100,
                    2
                )
                : 0;

        $totalStudents +=
            $course["students_count"];

        $totalCompleted +=
            $course["completed_students"];
    }

    unset($course);

    Response::success(
        "Отчёт по курсам получен",
        [
            "total_courses" => count($courses),
            "total_enrollments" => $totalStudents,
            "completed_enrollments" => $totalCompleted,

            "completion_percent" =>
                $totalStudents > 0
                    ? round(
                        $totalCompleted /
                        $totalStudents * 100,
                        2
                    )
                    : 0,

            "courses" => $courses
        ]
    );

} catch (Throwable $e) {

    Response::error(
        "Ошибка при формировании отчёта",
        500
    );
}
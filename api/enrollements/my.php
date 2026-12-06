<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

try {
    $database = new Database();
    $connection = $database->connect();

    $user = Auth::requireRole(
        $connection,
        ["student"]
    );

    // Получаем курсы студента
    $query = $connection->prepare(
        "SELECT
            enrollments.id AS enrollment_id,
            enrollments.status AS enrollment_status,
            enrollments.enrolled_at,
            enrollments.completed_at,

            courses.id AS course_id,
            courses.title,
            courses.description,
            courses.cover_image,
            courses.level,
            courses.status AS course_status,

            categories.name AS category,
            users.fullname AS teacher,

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
                FROM lesson_progress
                INNER JOIN lessons
                    ON lesson_progress.lesson_id = lessons.id
                INNER JOIN sections
                    ON lessons.section_id = sections.id
                WHERE lesson_progress.enrollment_id =
                    enrollments.id
                AND sections.course_id = courses.id
                AND lesson_progress.status = 'completed'
                AND lessons.status = 'published'
            ) AS completed_lessons

        FROM enrollments

        INNER JOIN courses
            ON enrollments.course_id = courses.id

        INNER JOIN categories
            ON courses.category_id = categories.id

        INNER JOIN users
            ON courses.teacher_id = users.id

        WHERE enrollments.student_id = ?
        AND enrollments.status <> 'cancelled'

        ORDER BY enrollments.enrolled_at DESC"
    );

    $query->execute([
        $user["id"]
    ]);

    $courses = $query->fetchAll();

    // Рассчитываем прогресс каждого курса
    foreach ($courses as &$course) {

        $totalLessons =
            (int) $course["total_lessons"];

        $completedLessons =
            (int) $course["completed_lessons"];

        $course["total_lessons"] =
            $totalLessons;

        $course["completed_lessons"] =
            $completedLessons;

        if ($totalLessons > 0) {

            $course["progress_percent"] = (int) round(
                ($completedLessons / $totalLessons) * 100
            );

        } else {

            $course["progress_percent"] = 0;
        }

        $course["can_study"] = in_array(
            $course["course_status"],
            ["published", "hidden"],
            true
        );
    }

    unset($course);

    Response::success(
        "Ваши курсы получены",
        $courses
    );

} catch (PDOException $e) {

    Response::error(
        "Ошибка при получении курсов студента",
        500
    );
}
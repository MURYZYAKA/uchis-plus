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
        ["teacher"]
    );

    $query = $connection->prepare(
        "SELECT
            courses.*,
            categories.name AS category,

            (
                SELECT COUNT(*)
                FROM sections
                INNER JOIN lessons
                    ON lessons.section_id = sections.id
                WHERE sections.course_id = courses.id
            ) AS lessons_count,

            (
                SELECT COUNT(*)
                FROM enrollments
                WHERE enrollments.course_id = courses.id
                AND enrollments.status <> 'cancelled'
            ) AS students_count

        FROM courses

        INNER JOIN categories
            ON courses.category_id = categories.id

        WHERE courses.teacher_id = ?

        ORDER BY courses.created_at DESC"
    );

    $query->execute([$user["id"]]);

    $courses = $query->fetchAll();

    Response::success(
        "Ваши курсы получены",
        $courses
    );

} catch (PDOException $e) {
    Response::error("Ошибка сервера", 500);
}
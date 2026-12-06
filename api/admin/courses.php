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

    Auth::requireRole($db, ["admin"]);

    // Получаем параметры фильтрации
    $search = $_GET["search"] ?? "";
    $status = $_GET["status"] ?? "";

    if (!is_string($search) ||
        !is_string($status)) {
        Response::error("Некорректные параметры", 400);
    }

    $search = trim($search);

    if (mb_strlen($search) > 150) {
        Response::error("Слишком длинный запрос", 400);
    }

    if (!in_array($status, [
        "",
        "draft",
        "published",
        "hidden",
        "archived"
    ], true)) {

        Response::error("Некорректный статус", 400);
    }

    // Основной запрос
    $sql = "SELECT
                courses.id,
                courses.title,
                courses.description,
                courses.cover_image,
                courses.level,
                courses.status,
                courses.created_at,
                courses.updated_at,
                courses.published_at,

                categories.id AS category_id,
                categories.name AS category,

                users.id AS teacher_id,
                users.fullname AS teacher,
                users.status AS teacher_status,

                (
                    SELECT COUNT(*)
                    FROM sections
                    WHERE sections.course_id = courses.id
                ) AS sections_count,

                (
                    SELECT COUNT(*)
                    FROM lessons
                    INNER JOIN sections
                        ON lessons.section_id = sections.id
                    WHERE sections.course_id = courses.id
                ) AS lessons_count,

                (
                    SELECT COUNT(*)
                    FROM tests
                    INNER JOIN sections
                        ON tests.section_id = sections.id
                    WHERE sections.course_id = courses.id
                ) AS tests_count,

                (
                    SELECT COUNT(*)
                    FROM enrollments
                    WHERE enrollments.course_id = courses.id
                    AND enrollments.status <> 'cancelled'
                ) AS students_count

            FROM courses

            INNER JOIN categories
                ON courses.category_id = categories.id

            INNER JOIN users
                ON courses.teacher_id = users.id

            WHERE 1 = 1";

    $params = [];

    // Поиск по курсу и преподавателю
    if ($search !== "") {

        $sql .= " AND (
            courses.title LIKE ?
            OR courses.description LIKE ?
            OR users.fullname LIKE ?
        )";

        $params[] = "%" . $search . "%";
        $params[] = "%" . $search . "%";
        $params[] = "%" . $search . "%";
    }

    // Фильтрация по статусу
    if ($status !== "") {

        $sql .= " AND courses.status = ?";

        $params[] = $status;
    }

    $sql .= " ORDER BY courses.created_at DESC,
                       courses.id DESC";

    $query = $db->prepare($sql);
    $query->execute($params);

    $courses = $query->fetchAll();

    foreach ($courses as &$course) {

        $course["id"] =
            (int) $course["id"];

        $course["teacher_id"] =
            (int) $course["teacher_id"];

        $course["category_id"] =
            (int) $course["category_id"];

        $course["sections_count"] =
            (int) $course["sections_count"];

        $course["lessons_count"] =
            (int) $course["lessons_count"];

        $course["tests_count"] =
            (int) $course["tests_count"];

        $course["students_count"] =
            (int) $course["students_count"];
    }

    unset($course);

    Response::success(
        "Список всех курсов получен",
        [
            "total" => count($courses),
            "courses" => $courses
        ]
    );

} catch (Throwable $e) {

    Response::error(
        "Ошибка при получении списка курсов",
        500
    );
}
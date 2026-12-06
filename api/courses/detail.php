<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

$id = filter_var(
    $_GET["id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    Response::error("Некорректный ID курса", 400);
}

try {
    $database = new Database();
    $connection = $database->connect();

    $query = $connection->prepare(
        "SELECT
            courses.*,
            categories.name AS category,
            users.fullname AS teacher
        FROM courses
        INNER JOIN categories
            ON courses.category_id = categories.id
        INNER JOIN users
            ON courses.teacher_id = users.id
        WHERE courses.id = ?"
    );

    $query->execute([$id]);

    $course = $query->fetch();

    if (!$course) {
        Response::error("Курс не найден", 404);
    }

    // Неопубликованный курс доступен
    // только владельцу и администратору
    if ($course["status"] !== "published") {

        $user = Auth::requireRole(
            $connection,
            ["teacher", "admin"]
        );

        if ($user["role"] !== "admin" &&
            (int) $course["teacher_id"] !==
            (int) $user["id"]) {

            Response::error(
                "Недостаточно прав доступа",
                403
            );
        }
    }

    Response::success(
        "Информация о курсе получена",
        $course
    );

} catch (PDOException $e) {
    Response::error("Ошибка сервера", 500);
}
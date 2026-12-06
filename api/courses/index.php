<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

$search = $_GET["search"] ?? "";
$categoryId = $_GET["category_id"] ?? "";

if (!is_string($search) ||
    !is_string($categoryId)) {
    Response::error("Некорректные параметры", 400);
}

$search = trim($search);

try {
    $database = new Database();
    $connection = $database->connect();

    $sql = "SELECT
                courses.id,
                courses.title,
                courses.description,
                courses.cover_image,
                courses.level,
                courses.status,
                courses.category_id,
                categories.name AS category,
                users.fullname AS teacher,
                courses.created_at
            FROM courses
            INNER JOIN categories
                ON courses.category_id = categories.id
            INNER JOIN users
                ON courses.teacher_id = users.id
            WHERE courses.status = 'published'";

    $params = [];

    // Поиск по названию и описанию
    if ($search !== "") {
        $sql .= " AND (
            courses.title LIKE ?
            OR courses.description LIKE ?
        )";

        $params[] = "%" . $search . "%";
        $params[] = "%" . $search . "%";
    }

    // Фильтрация по категории
    if ($categoryId !== "") {

        if (!ctype_digit($categoryId) ||
            (int) $categoryId < 1) {
            Response::error(
                "Некорректная категория",
                400
            );
        }

        $sql .= " AND courses.category_id = ?";
        $params[] = (int) $categoryId;
    }

    $sql .= " ORDER BY courses.created_at DESC";

    $query = $connection->prepare($sql);
    $query->execute($params);

    $courses = $query->fetchAll();

    Response::success(
        "Каталог курсов получен",
        $courses
    );

} catch (PDOException $e) {
    Response::error("Ошибка сервера", 500);
}
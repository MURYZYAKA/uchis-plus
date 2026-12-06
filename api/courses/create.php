<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    Response::error("Метод не поддерживается", 405);
}

try {
    $database = new Database();
    $connection = $database->connect();

    // Создавать курсы может только преподаватель
    $user = Auth::requireRole(
        $connection,
        ["teacher"]
    );

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    if (!is_array($data)) {
        Response::error(
            "Некорректный формат JSON",
            400
        );
    }

    if (!isset(
        $data["title"],
        $data["description"],
        $data["category_id"]
    ) ||
        !is_string($data["title"]) ||
        !is_string($data["description"]) ||
        !is_int($data["category_id"])) {

        Response::error(
            "Заполните обязательные поля",
            400
        );
    }

    $title = trim($data["title"]);
    $description = trim($data["description"]);
    $categoryId = $data["category_id"];
    $level = $data["level"] ?? "beginner";

    // Проверка названия
    if (mb_strlen($title) < 3 ||
        mb_strlen($title) > 150) {

        Response::error(
            "Название должно содержать от 3 до 150 символов",
            400
        );
    }

    // Проверка описания
    if ($description === "" ||
        strlen($description) > 65535) {
        Response::error(
            "Некорректное описание курса",
            400
        );
    }

    // Проверка уровня сложности
    $allowedLevels = [
        "beginner",
        "intermediate",
        "advanced"
    ];

    if (!in_array($level, $allowedLevels, true)) {
        Response::error(
            "Некорректный уровень сложности",
            400
        );
    }

    // Проверка существования категории
    $query = $connection->prepare(
        "SELECT id FROM categories WHERE id = ?"
    );

    $query->execute([$categoryId]);

    if (!$query->fetch()) {
        Response::error(
            "Категория не найдена",
            404
        );
    }

    // Создание курса
    $query = $connection->prepare(
        "INSERT INTO courses
        (
            teacher_id,
            category_id,
            title,
            description,
            level,
            status
        )
        VALUES (?, ?, ?, ?, ?, 'draft')"
    );

    $query->execute([
        $user["id"],
        $categoryId,
        $title,
        $description,
        $level
    ]);

    $courseId = (int) $connection->lastInsertId();

    Response::success(
        "Курс успешно создан",
        [
            "id" => $courseId,
            "teacher_id" => (int) $user["id"],
            "category_id" => $categoryId,
            "title" => $title,
            "description" => $description,
            "level" => $level,
            "status" => "draft"
        ],
        201
    );

} catch (PDOException $e) {
    Response::error(
        "Ошибка сервера при создании курса",
        500
    );
}
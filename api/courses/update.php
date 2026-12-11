<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "PUT") {
    header("Allow: PUT");
    Response::error("Метод не поддерживается", 405);
}

try {
    $database = new Database();
    $connection = $database->connect();

    $user = Auth::requireRole(
        $connection,
        ["teacher", "admin"]
    );

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    if (!is_array($data) 
         || !isset(
            $data["id"],
            $data["title"],
            $data["description"],
            $data["category_id"],
            $data["level"]
        ) 
         || !is_int($data["id"]) 
         || !is_int($data["category_id"]) 
         || !is_string($data["title"]) 
         || !is_string($data["description"]) 
         || !is_string($data["level"])) {

        Response::error("Некорректные данные", 400);
    }

    $id = $data["id"];
    $title = trim($data["title"]);
    $description = trim($data["description"]);
    $categoryId = $data["category_id"];
    $level = $data["level"];

    if ($id < 1   || $categoryId < 1) {
        Response::error("Некорректный ID", 400);
    }

    if (mb_strlen($title) < 3 
         || mb_strlen($title) > 150) {

        Response::error(
            "Некорректное название курса",
            400
        );
    }

    if ($description === "" ||
        strlen($description) > 65535) {

        Response::error(
            "Некорректное описание",
            400
        );
    }

    if (!in_array($level, [
        "beginner",
        "intermediate",
        "advanced"
    ], true)) {

        Response::error(
            "Некорректный уровень сложности",
            400
        );
    }

    $connection->beginTransaction();

    // Проверяем существование курса и владельца
    $query = $connection->prepare(
        "SELECT id, teacher_id, status
        FROM courses
        WHERE id = ?
        FOR UPDATE"
    );

    $query->execute([$id]);

    $course = $query->fetch();

    if (!$course) {
        $connection->rollBack();
        Response::error("Курс не найден", 404);
    }

    if ($user["role"] !== "admin" &&
        (int) $course["teacher_id"] !==
        (int) $user["id"]) {

        $connection->rollBack();

        Response::error(
            "Вы не можете редактировать чужой курс",
            403
        );
    }

    // Проверяем категорию
    $query = $connection->prepare(
        "SELECT id FROM categories WHERE id = ?"
    );

    $query->execute([$categoryId]);

    if (!$query->fetch()) {
        $connection->rollBack();
        Response::error("Категория не найдена", 404);
    }

    // Обновляем информацию о курсе
    $query = $connection->prepare(
        "UPDATE courses
        SET
            title = ?,
            description = ?,
            category_id = ?,
            level = ?
        WHERE id = ?"
    );

    $query->execute([
        $title,
        $description,
        $categoryId,
        $level,
        $id
    ]);

    $connection->commit();

    Response::success(
        "Курс успешно обновлён",
        [
            "id" => $id,
            "title" => $title,
            "description" => $description,
            "category_id" => $categoryId,
            "level" => $level,
            "status" => $course["status"]
        ]
    );

} catch (PDOException $e) {

    if (isset($connection) &&
        $connection->inTransaction()) {
        $connection->rollBack();
    }

    Response::error(
        "Ошибка при обновлении курса",
        500
    );
}
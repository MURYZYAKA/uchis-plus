<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

$method = $_SERVER["REQUEST_METHOD"];

if (!in_array($method, [
    "GET", "POST", "PUT", "DELETE"
], true)) {
    header("Allow: GET, POST, PUT, DELETE");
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
    $database = new Database();
    $connection = $database->connect();

    $user = Auth::requireRole(
        $connection,
        ["teacher", "admin"]
    );

    if ($method !== "GET") {
        $connection->beginTransaction();
    }

    // Проверка существования курса
    $sql = "SELECT id, teacher_id
            FROM courses WHERE id = ?";

    if ($method !== "GET") {
        $sql .= " FOR UPDATE";
    }

    $query = $connection->prepare($sql);
    $query->execute([$courseId]);

    $course = $query->fetch();

    if (!$course) {
        Response::error("Курс не найден", 404);
    }

    // Проверка владельца курса
    if ($user["role"] !== "admin" &&
        (int) $course["teacher_id"] !==
        (int) $user["id"]) {

        Response::error(
            "Недостаточно прав доступа",
            403
        );
    }

    // Получение разделов
    if ($method === "GET") {

        $query = $connection->prepare(
            "SELECT *
            FROM sections
            WHERE course_id = ?
            ORDER BY sort_order ASC"
        );

        $query->execute([$courseId]);

        Response::success(
            "Разделы курса получены",
            $query->fetchAll()
        );
    }

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    if (!is_array($data)) {
        Response::error("Некорректный JSON", 400);
    }

    // Проверка ID существующего раздела
    if ($method === "PUT" 
         || $method === "DELETE") {

        $id = $data["id"] ?? null;

        if (!is_int($id)   || $id < 1) {
            Response::error(
                "Некорректный ID раздела",
                400
            );
        }

        $query = $connection->prepare(
            "SELECT id FROM sections
            WHERE id = ? AND course_id = ?"
        );

        $query->execute([$id, $courseId]);

        if (!$query->fetch()) {
            Response::error("Раздел не найден", 404);
        }
    }

    // Создание и редактирование
    if ($method === "POST" 
         || $method === "PUT") {

        $title = $data["title"] ?? "";
        $description = $data["description"] ?? "";
        $sortOrder = $data["sort_order"] ?? 1;

        if (!is_string($title) 
             || !is_string($description) 
             || !is_int($sortOrder)) {

            Response::error(
                "Некорректные данные",
                400
            );
        }

        $title = trim($title);
        $description = trim($description);

        if (mb_strlen($title) < 2 
             || mb_strlen($title) > 150 
             || strlen($description) > 65535 
             || $sortOrder < 1 
             || $sortOrder > 4294967295) {

            Response::error(
                "Проверьте название, описание и порядок раздела",
                400
            );
        }

        // Создание раздела
        if ($method === "POST") {

            $query = $connection->prepare(
                "INSERT INTO sections
                (
                    course_id,
                    title,
                    description,
                    sort_order
                )
                VALUES (?, ?, ?, ?)"
            );

            $query->execute([
                $courseId,
                $title,
                $description,
                $sortOrder
            ]);

            $sectionId =
                (int) $connection->lastInsertId();

            $connection->commit();

            Response::success(
                "Раздел успешно создан",
                [
                    "id" => $sectionId,
                    "course_id" => $courseId,
                    "title" => $title,
                    "description" => $description,
                    "sort_order" => $sortOrder
                ],
                201
            );
        }

        // Редактирование раздела
        if ($method === "PUT") {

            $query = $connection->prepare(
                "UPDATE sections
                SET title = ?,
                    description = ?,
                    sort_order = ?
                WHERE id = ? AND course_id = ?"
            );

            $query->execute([
                $title,
                $description,
                $sortOrder,
                $id,
                $courseId
            ]);

            $connection->commit();

            Response::success(
                "Раздел успешно обновлён",
                ["id" => $id]
            );
        }
    }

    // Удаление раздела
    if ($method === "DELETE") {

        $query = $connection->prepare(
            "SELECT
                (SELECT COUNT(*) FROM lessons
                WHERE section_id = ?) +
                (SELECT COUNT(*) FROM tests
                WHERE section_id = ?) AS total"
        );

        $query->execute([$id, $id]);

        $result = $query->fetch();

        if ((int) $result["total"] > 0) {
            Response::error(
                "Нельзя удалить раздел с уроками или тестами",
                409
            );
        }

        $query = $connection->prepare(
            "DELETE FROM sections
            WHERE id = ? AND course_id = ?"
        );

        $query->execute([$id, $courseId]);

        $connection->commit();

        Response::success(
            "Раздел успешно удалён"
        );
    }

} catch (PDOException $e) {

    if (isset($connection) &&
        $connection->inTransaction()) {
        $connection->rollBack();
    }

    if (($e->errorInfo[1] ?? null) == 1062) {
        Response::error(
            "Раздел с таким порядковым номером уже существует",
            409
        );
    }

    Response::error("Ошибка сервера", 500);
}
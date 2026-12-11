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

$sectionId = filter_var(
    $_GET["section_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$sectionId   || $sectionId < 1) {
    Response::error("Некорректный ID раздела", 400);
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

    // Проверка раздела и владельца курса
    $sql = "SELECT
                sections.id,
                sections.course_id,
                courses.teacher_id
            FROM sections
            INNER JOIN courses
                ON sections.course_id = courses.id
            WHERE sections.id = ?";

    if ($method !== "GET") {
        $sql .= " FOR UPDATE";
    }

    $query = $connection->prepare($sql);
    $query->execute([$sectionId]);

    $section = $query->fetch();

    if (!$section) {
        Response::error("Раздел не найден", 404);
    }

    // Проверка прав доступа
    if ($user["role"] !== "admin" &&
        (int) $section["teacher_id"] !==
        (int) $user["id"]) {

        Response::error(
            "Недостаточно прав доступа",
            403
        );
    }

    // Получение списка уроков
    if ($method === "GET") {

        $query = $connection->prepare(
            "SELECT *
            FROM lessons
            WHERE section_id = ?
            ORDER BY sort_order ASC"
        );

        $query->execute([$sectionId]);

        Response::success(
            "Уроки получены",
            $query->fetchAll()
        );
    }

    // Получение данных запроса
    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    if (!is_array($data)) {
        Response::error("Некорректный JSON", 400);
    }

    // Проверка существующего урока
    if ($method === "PUT" 
         || $method === "DELETE") {

        $id = $data["id"] ?? null;

        if (!is_int($id)   || $id < 1) {
            Response::error(
                "Некорректный ID урока",
                400
            );
        }

        $query = $connection->prepare(
            "SELECT id, status
            FROM lessons
            WHERE id = ? AND section_id = ?
            FOR UPDATE"
        );

        $query->execute([$id, $sectionId]);

        $lesson = $query->fetch();

        if (!$lesson) {
            Response::error("Урок не найден", 404);
        }
    }

    // Создание и редактирование урока
    if ($method === "POST" 
         || $method === "PUT") {

        $title = $data["title"] ?? "";
        $content = $data["content"] ?? "";
        $practicalTask = $data["practical_task"] ?? "";
        $materialUrl = $data["material_url"] ?? null;
        $duration = $data["duration"] ?? 15;
        $sortOrder = $data["sort_order"] ?? 1;
        $status = $data["status"] ?? "draft";

        // Проверка типов данных
        if (!is_string($title) 
             || !is_string($content) 
             || !is_string($practicalTask) 
             || !is_int($duration) 
             || !is_int($sortOrder) 
             || !is_string($status)) {

            Response::error(
                "Некорректные данные",
                400
            );
        }

        $title = trim($title);
        $content = trim($content);
        $practicalTask = trim($practicalTask);

        // Проверка названия
        if (mb_strlen($title) < 2 
             || mb_strlen($title) > 150) {

            Response::error(
                "Название должно содержать от 2 до 150 символов",
                400
            );
        }

        // Проверка учебного материала
        if ($content === "" 
             || strlen($content) > 1000000) {
            Response::error(
                "Некорректный учебный материал",
                400
            );
        }

        if (strlen($practicalTask) > 65535) {
            Response::error(
                "Практическое задание слишком длинное",
                400
            );
        }

        // Проверка продолжительности
        if ($duration < 1   || $duration > 600) {
            Response::error(
                "Продолжительность должна быть от 1 до 600 минут",
                400
            );
        }

        // Проверка порядкового номера
        if ($sortOrder < 1 
             || $sortOrder > 4294967295) {
            Response::error(
                "Некорректный порядковый номер",
                400
            );
        }

        // Проверка статуса
        if (!in_array($status, [
            "draft",
            "published"
        ], true)) {

            Response::error(
                "Некорректный статус урока",
                400
            );
        }

        // Проверка ссылки на материал
        if ($materialUrl === "") {
            $materialUrl = null;
        }

        if ($materialUrl !== null) {

            if (!is_string($materialUrl) 
                 || mb_strlen($materialUrl) > 255 
                 || !filter_var(
                    $materialUrl,
                    FILTER_VALIDATE_URL
                ) 
                 || !in_array(
                    parse_url(
                        $materialUrl,
                        PHP_URL_SCHEME
                    ),
                    ["http", "https"],
                    true
                )) {

                Response::error(
                    "Некорректная ссылка на материал",
                    400
                );
            }
        }

        // Создание нового урока
        if ($method === "POST") {

            $query = $connection->prepare(
                "INSERT INTO lessons
                (
                    section_id,
                    title,
                    content,
                    practical_task,
                    material_url,
                    duration,
                    sort_order,
                    status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $query->execute([
                $sectionId,
                $title,
                $content,
                $practicalTask,
                $materialUrl,
                $duration,
                $sortOrder,
                $status
            ]);

            $lessonId =
                (int) $connection->lastInsertId();

            $connection->commit();

            Response::success(
                "Урок успешно создан",
                [
                    "id" => $lessonId,
                    "section_id" => $sectionId,
                    "title" => $title,
                    "duration" => $duration,
                    "sort_order" => $sortOrder,
                    "status" => $status
                ],
                201
            );
        }

        // Редактирование урока
        if ($method === "PUT") {

            // Защита уже начатых уроков
            if ($lesson["status"] === "published" &&
                $status === "draft") {

                $query = $connection->prepare(
                    "SELECT COUNT(*)
                    FROM lesson_progress
                    WHERE lesson_id = ?"
                );

                $query->execute([$id]);

                if ((int) $query->fetchColumn() > 0) {
                    Response::error(
                        "Нельзя скрыть урок с прогрессом студентов",
                        409
                    );
                }
            }

            $query = $connection->prepare(
                "UPDATE lessons
                SET
                    title = ?,
                    content = ?,
                    practical_task = ?,
                    material_url = ?,
                    duration = ?,
                    sort_order = ?,
                    status = ?
                WHERE id = ?
                AND section_id = ?"
            );$query->execute([
                $title,
                $content,
                $practicalTask,
                $materialUrl,
                $duration,
                $sortOrder,
                $status,
                $id,
                $sectionId
            ]);

            $connection->commit();

            Response::success(
                "Урок успешно обновлён",
                ["id" => $id]
            );
        }
    }

    // Удаление урока
    if ($method === "DELETE") {

        $query = $connection->prepare(
            "SELECT COUNT(*)
            FROM lesson_progress
            WHERE lesson_id = ?"
        );

        $query->execute([$id]);

        if ((int) $query->fetchColumn() > 0) {

            Response::error(
                "Нельзя удалить урок с прогрессом студентов",
                409
            );
        }

        $query = $connection->prepare(
            "DELETE FROM lessons
            WHERE id = ? AND section_id = ?"
        );

        $query->execute([$id, $sectionId]);

        $connection->commit();

        Response::success(
            "Урок успешно удалён"
        );
    }

} catch (PDOException $e) {

    if (isset($connection) &&
        $connection->inTransaction()) {
        $connection->rollBack();
    }

    if (($e->errorInfo[1] ?? null) == 1062) {

        Response::error(
            "Урок с таким порядковым номером уже существует",
            409
        );
    }

    if (($e->errorInfo[1] ?? null) == 1451) {

        Response::error(
            "Нельзя удалить связанную запись",
            409
        );
    }

    Response::error(
        "Ошибка сервера при работе с уроками",
        500
    );
}
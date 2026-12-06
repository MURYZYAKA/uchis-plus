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

    if (!is_array($data)) {
        Response::error("Некорректный JSON", 400);
    }

    $id = $data["id"] ?? null;
    $status = $data["status"] ?? "";

    if (!is_int($id) || $id < 1) {
        Response::error("Некорректный ID курса", 400);
    }

    if (!in_array($status, [
        "published",
        "hidden",
        "archived"
    ], true)) {
        Response::error("Некорректный статус", 400);
    }

    // Архивирование доступно администратору
    if ($status === "archived" &&
        $user["role"] !== "admin") {

        Response::error(
            "Архивирование доступно только администратору",
            403
        );
    }

    $connection->beginTransaction();

    // Получаем информацию о курсе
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

    // Проверяем владельца курса
    if ($user["role"] !== "admin" &&
        (int) $course["teacher_id"] !==
        (int) $user["id"]) {

        $connection->rollBack();

        Response::error(
            "Недостаточно прав доступа",
            403
        );
    }

    // Повторная установка того же статуса
    if ($course["status"] === $status) {

        $connection->commit();

        Response::success(
            "Курс уже имеет указанный статус",
            [
                "id" => $id,
                "status" => $status
            ]
        );
    }

    // Проверка допустимых переходов
    $transitions = [
        "draft" => ["published", "archived"],
        "published" => ["hidden", "archived"],
        "hidden" => ["published", "archived"],
        "archived" => []
    ];

    if (!in_array(
        $status,
        $transitions[$course["status"]],
        true
    )) {

        $connection->rollBack();

        Response::error(
            "Недопустимое изменение статуса курса",
            409
        );
    }

    // Проверка курса перед публикацией
    if ($status === "published") {

        $query = $connection->prepare(
            "SELECT COUNT(*)
            FROM sections
            INNER JOIN lessons
                ON lessons.section_id = sections.id
            WHERE sections.course_id = ?
            AND lessons.status = 'published'"
        );

        $query->execute([$id]);

        $lessonsCount = (int) $query->fetchColumn();

        if ($lessonsCount === 0) {

            $connection->rollBack();

            Response::error(
                "Нельзя опубликовать курс без опубликованных уроков",
                409
            );
        }

        $query = $connection->prepare(
            "UPDATE courses
            SET status = ?,
                published_at = COALESCE(
                    published_at,
                    CURRENT_TIMESTAMP
                )
            WHERE id = ?"
        );

        $query->execute([$status, $id]);

    } else {

        $query = $connection->prepare(
            "UPDATE courses
            SET status = ?
            WHERE id = ?"
        );

        $query->execute([$status, $id]);
    }

    $connection->commit();

    Response::success(
        "Статус курса успешно изменён",
        [
            "id" => $id,
            "old_status" => $course["status"],
            "status" => $status
        ]
    );

} catch (PDOException $e) {

    if (isset($connection) &&
        $connection->inTransaction()) {
        $connection->rollBack();
    }

    Response::error(
        "Ошибка при изменении статуса курса",
        500
    );
}
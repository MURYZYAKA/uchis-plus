<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

$method = $_SERVER["REQUEST_METHOD"];

if (!in_array($method, ["POST", "DELETE"], true)) {
    header("Allow: POST, DELETE");
    Response::error("Метод не поддерживается", 405);
}

try {
    $database = new Database();
    $connection = $database->connect();

    // Доступ только для студентов
    $user = Auth::requireRole(
        $connection,
        ["student"]
    );

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    if (!is_array($data)) {
        Response::error("Некорректный JSON", 400);
    }

    $courseId = $data["course_id"] ?? null;

    if (!is_int($courseId) || $courseId < 1) {
        Response::error("Некорректный ID курса", 400);
    }

    $connection->beginTransaction();

    // Проверяем существование курса
    $query = $connection->prepare(
        "SELECT id, title, status
        FROM courses
        WHERE id = ?
        FOR UPDATE"
    );

    $query->execute([$courseId]);

    $course = $query->fetch();

    if (!$course) {
        $connection->rollBack();
        Response::error("Курс не найден", 404);
    }

    // Проверяем существующую запись
    $query = $connection->prepare(
        "SELECT id, status
        FROM enrollments
        WHERE student_id = ?
        AND course_id = ?
        FOR UPDATE"
    );

    $query->execute([
        $user["id"],
        $courseId
    ]);

    $enrollment = $query->fetch();

    // Запись на курс
    if ($method === "POST") {

        if ($course["status"] !== "published") {

            $connection->rollBack();

            Response::error(
                "Курс недоступен для записи",
                409
            );
        }

        // Проверка повторной записи
        if ($enrollment &&
            $enrollment["status"] !== "cancelled") {

            $connection->rollBack();

            Response::error(
                "Вы уже записаны на этот курс",
                409
            );
        }

        // Восстановление отменённой записи
        if ($enrollment) {

            $query = $connection->prepare(
                "UPDATE enrollments
                SET status = 'active',
                    completed_at = NULL
                WHERE id = ?"
            );

            $query->execute([
                $enrollment["id"]
            ]);

            $enrollmentId =
                (int) $enrollment["id"];

            $connection->commit();

            Response::success(
                "Запись на курс восстановлена",
                [
                    "id" => $enrollmentId,
                    "course_id" => $courseId,
                    "status" => "active"
                ]
            );
        }

        // Создаём новую запись
        $query = $connection->prepare(
            "INSERT INTO enrollments
            (
                student_id,
                course_id,
                status
            )
            VALUES (?, ?, 'active')"
        );

        $query->execute([
            $user["id"],
            $courseId
        ]);

        $enrollmentId =
            (int) $connection->lastInsertId();

        $connection->commit();

        Response::success(
            "Вы успешно записались на курс",
            [
                "id" => $enrollmentId,
                "course_id" => $courseId,
                "title" => $course["title"],
                "status" => "active"
            ],
            201
        );
    }

    // Отмена записи на курс
    if ($method === "DELETE") {

        if (!$enrollment) {

            $connection->rollBack();

            Response::error(
                "Запись на курс не найдена",
                404
            );
        }

        if ($enrollment["status"] !== "active") {

            $connection->rollBack();

            Response::error(
                "Отменить можно только активную запись",
                409
            );
        }

        $query = $connection->prepare(
            "UPDATE enrollments
            SET status = 'cancelled'
            WHERE id = ?"
        );

        $query->execute([
            $enrollment["id"]
        ]);

        $connection->commit();

        Response::success(
            "Запись на курс отменена",
            [
                "course_id" => $courseId,
                "status" => "cancelled"
            ]
        );
    }

} catch (PDOException $e) {

    if (isset($connection) &&
        $connection->inTransaction()) {
        $connection->rollBack();
    }

    if (($e->errorInfo[1] ?? null) == 1062) {

        Response::error(
            "Вы уже записаны на этот курс",
            409
        );
    }

    Response::error(
        "Ошибка сервера при записи на курс",
        500
    );
}
<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "DELETE") {
    header("Allow: DELETE");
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

    if (!is_int($id) || $id < 1) {
        Response::error(
            "Некорректный ID курса",
            400
        );
    }

    $connection->beginTransaction();

    // Проверяем существование курса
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

    // Проверяем владельца
    if ($user["role"] !== "admin" &&
        (int) $course["teacher_id"] !==
        (int) $user["id"]) {

        $connection->rollBack();

        Response::error(
            "Вы не можете удалить чужой курс",
            403
        );
    }

    // Удалять можно только черновики
    if ($course["status"] !== "draft") {

        $connection->rollBack();

        Response::error(
            "Удалять можно только курсы в статусе черновика",
            409
        );
    }

    // Проверяем записи студентов
    $query = $connection->prepare(
        "SELECT COUNT(*)
        FROM enrollments
        WHERE course_id = ?"
    );

    $query->execute([$id]);

    $studentsCount = (int) $query->fetchColumn();

    if ($studentsCount > 0) {

        $connection->rollBack();

        Response::error(
            "Нельзя удалить курс с историей обучения студентов",
            409
        );
    }

    // Удаляем курс
    $query = $connection->prepare(
        "DELETE FROM courses WHERE id = ?"
    );

    $query->execute([$id]);

    $connection->commit();

    Response::success(
        "Курс успешно удалён",
        ["id" => $id]
    );

} catch (PDOException $e) {

    if (isset($connection) &&
        $connection->inTransaction()) {
        $connection->rollBack();
    }

    if (($e->errorInfo[1] ?? null) == 1451) {

        Response::error(
            "Нельзя удалить курс со связанными записями",
            409
        );
    }

    Response::error(
        "Ошибка при удалении курса",
        500
    );
}
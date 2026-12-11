<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "PUT") {
    header("Allow: PUT");
    Response::error("Метод не поддерживается", 405);
}

try {
    $db = (new Database())->connect();

    Auth::requireRole($db, ["admin"]);

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    if (!is_array($data)) {
        Response::error("Некорректный JSON", 400);
    }

    $id = $data["id"] ?? null;
    $fullname = $data["fullname"] ?? "";
    $email = $data["email"] ?? "";

    // Проверяем типы данных
    if (!is_int($id) 
         || $id < 1 
         || !is_string($fullname) 
         || !is_string($email)) {

        Response::error(
            "Некорректные данные",
            400
        );
    }

    $fullname = trim($fullname);
    $email = strtolower(trim($email));

    // Проверяем имя
    if (mb_strlen($fullname) < 2 
         || mb_strlen($fullname) > 100) {

        Response::error(
            "Имя должно содержать от 2 до 100 символов",
            400
        );
    }

    // Проверяем электронную почту
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 255) {

        Response::error(
            "Некорректный email",
            400
        );
    }

    $db->beginTransaction();

    // Проверяем существование пользователя
    $query = $db->prepare(
        "SELECT id
        FROM users
        WHERE id = ?
        FOR UPDATE"
    );

    $query->execute([$id]);

    if (!$query->fetch()) {

        $db->rollBack();

        Response::error(
            "Пользователь не найден",
            404
        );
    }

    // Проверяем уникальность email
    $query = $db->prepare(
        "SELECT id
        FROM users
        WHERE email = ?
        AND id <> ?"
    );

    $query->execute([$email, $id]);

    if ($query->fetch()) {

        $db->rollBack();

        Response::error(
            "Этот email уже используется",
            409
        );
    }

    // Обновляем данные пользователя
    $query = $db->prepare(
        "UPDATE users
        SET fullname = ?,
            email = ?
        WHERE id = ?"
    );

    $query->execute([
        $fullname,
        $email,
        $id
    ]);

    $db->commit();

    Response::success(
        "Данные пользователя обновлены",
        [
            "id" => $id,
            "fullname" => $fullname,
            "email" => $email
        ]
    );

} catch (Throwable $e) {

    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    if ($e instanceof PDOException &&
        ($e->errorInfo[1] ?? null) == 1062) {

        Response::error(
            "Этот email уже используется",
            409
        );
    }

    Response::error(
        "Ошибка при обновлении пользователя",
        500
    );
}
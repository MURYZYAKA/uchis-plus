<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/security.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    Response::error("Метод не поддерживается", 405);
}

try {
    Security::startSession();

    $database = new Database();
    $connection = $database->connect();

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    if (!is_array($data)) {
        Response::error("Некорректный JSON", 400);
    }

    $email = $data["email"] ?? "";
    $password = $data["password"] ?? "";

    // Проверяем входные данные
    if (!is_string($email) 
         || !is_string($password)) {

        Response::error(
            "Некорректные данные",
            400
        );
    }

    $email = strtolower(trim($email));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) 
         || strlen($email) > 255) {

        Response::error(
            "Некорректный email",
            400
        );
    }

    if ($password === "" 
         || strlen($password) > 72 
         || strpos($password, "\0") !== false) {

        Response::error(
            "Некорректный пароль",
            400
        );
    }

    // Получаем пользователя из базы данных
    $query = $connection->prepare(
        "SELECT
            users.id,
            users.fullname,
            users.email,
            users.password_hash,
            users.status,
            roles.name AS role

        FROM users

        INNER JOIN roles
            ON users.role_id = roles.id

        WHERE users.email = ?

        LIMIT 1"
    );

    $query->execute([$email]);

    $user = $query->fetch();

    // Проверяем пароль
    if (!$user ||
        !password_verify(
            $password,
            $user["password_hash"]
        )) {

        Response::error(
            "Неверный email или пароль",
            401
        );
    }

    // Проверяем статус аккаунта
    if ($user["status"] !== "active") {

        Response::error(
            "Аккаунт заблокирован",
            403
        );
    }

    // Обновляем идентификатор сессии
    if (!session_regenerate_id(true)) {

        Response::error(
            "Не удалось обновить сессию",
            500
        );
    }

    // Очищаем старые данные сессии
    $_SESSION = [];

    // Сохраняем ID пользователя
    $_SESSION["user_id"] = (int) $user["id"];

    // Создаём новый CSRF-токен
    $_SESSION["csrf_token"] =
        bin2hex(random_bytes(32));

    Response::success(
        "Авторизация прошла успешно",
        [
            "id" => (int) $user["id"],
            "fullname" => $user["fullname"],
            "email" => $user["email"],
            "role" => $user["role"],
            "status" => $user["status"]
        ]
    );

} catch (Throwable $e) {

    error_log("Ошибка авторизации");

    Response::error(
        "Ошибка сервера при авторизации",
        500
    );
}
<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/security.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

try {
    Security::startSession();

    $database = new Database();
    $connection = $database->connect();

    // Получаем текущего пользователя
    $user = Auth::requireUser($connection);

    Response::success(
        "Данные пользователя получены",
        [
            "id" => (int) $user["id"],
            "fullname" => $user["fullname"],
            "email" => $user["email"],
            "role" => $user["role"],
            "status" => $user["status"]
        ]
    );

} catch (Throwable $e) {

    error_log("Ошибка получения пользователя");

    Response::error(
        "Ошибка при получении данных пользователя",
        500
    );
}
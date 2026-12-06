<?php

require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/security.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

try {
    $token = Security::csrfToken();

    Response::success(
        "CSRF-токен получен",
        [
            "csrf_token" => $token
        ]
    );

} catch (Throwable $e) {

    Response::error(
        "Ошибка получения CSRF-токена",
        500
    );
}
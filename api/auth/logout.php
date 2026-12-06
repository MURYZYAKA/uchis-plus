<?php

require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/security.php";
require_once __DIR__ . "/../helpers/audit.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    Response::error("Метод не поддерживается", 405);
}

try {
    Security::startSession();

    // Запоминаем пользователя для журнала
    Audit::captureLogout();

    // Очищаем данные сессии
    $_SESSION = [];

    // Удаляем cookie сессии
    if (ini_get("session.use_cookies")) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            "",
            [
                "expires" => time() - 42000,
                "path" => $params["path"],
                "domain" => $params["domain"],
                "secure" => $params["secure"],
                "httponly" => $params["httponly"],
                "samesite" => "Lax"
            ]
        );
    }

    // Уничтожаем сессию
    if (!session_destroy()) {

        Response::error(
            "Не удалось завершить сессию",
            500
        );
    }

    Response::success(
        "Вы успешно вышли из системы"
    );

} catch (Throwable $e) {

    error_log("Ошибка выхода из аккаунта");

    Response::error(
        "Ошибка при выходе из системы",
        500
    );
}
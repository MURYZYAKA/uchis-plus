<?php

require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/security.php";

class Auth
{
    public static function requireUser($connection)
    {
        // Безопасный запуск сессии
        Security::startSession();

        // Проверяем авторизацию
        if (!isset($_SESSION["user_id"])) {

            Response::error(
                "Пользователь не авторизован",
                401
            );
        }

        // Получаем актуальные данные пользователя
        $query = $connection->prepare(
            "SELECT
                users.id,
                users.fullname,
                users.email,
                users.status,
                roles.name AS role

            FROM users

            INNER JOIN roles
                ON users.role_id = roles.id

            WHERE users.id = ?"
        );

        $query->execute([
            $_SESSION["user_id"]
        ]);

        $user = $query->fetch();

        if (!$user) {

            $_SESSION = [];

            session_destroy();

            Response::error(
                "Пользователь не найден",
                401
            );
        }

        // Проверяем блокировку аккаунта
        if ($user["status"] !== "active") {

            $_SESSION = [];

            session_destroy();

            Response::error(
                "Аккаунт заблокирован",
                403
            );
        }

        return $user;
    }

    // Проверка роли пользователя
    public static function requireRole(
        $connection,
        $allowedRoles
    ) {
        $user = self::requireUser(
            $connection
        );

        if (!in_array(
            $user["role"],
            $allowedRoles,
            true
        )) {

            Response::error(
                "Недостаточно прав доступа",
                403
            );
        }

        return $user;
    }
}
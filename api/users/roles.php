<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

try {
    $db = (new Database())->connect();

    Auth::requireRole($db, ["admin"]);

    $query = $db->query(
        "SELECT
            roles.id,
            roles.name,
            roles.description,

            (
                SELECT COUNT(*)
                FROM users
                WHERE users.role_id = roles.id
            ) AS users_count

        FROM roles
        ORDER BY roles.id ASC"
    );

    $roles = $query->fetchAll();

    Response::success(
        "Список ролей получен",
        $roles
    );

} catch (Throwable $e) {

    Response::error(
        "Ошибка при получении ролей",
        500
    );
}
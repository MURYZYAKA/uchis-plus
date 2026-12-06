<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

try {
    $database = new Database();
    $connection = $database->connect();

    // Доступ только для администратора
    Auth::requireRole($connection, ["admin"]);

    $query = $connection->query(
        "SELECT
            users.id,
            users.fullname,
            users.email,
            users.status,
            users.created_at,
            roles.name AS role
        FROM users
        INNER JOIN roles
            ON users.role_id = roles.id
        ORDER BY users.id ASC"
    );

    $users = $query->fetchAll();

    Response::success(
        "Список пользователей получен",
        $users
    );

} catch (PDOException $e) {
    Response::error("Ошибка сервера", 500);
}
<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

try {
    $database = new Database();
    $connection = $database->connect();

    $query = $connection->query(
        "SELECT id, name, description
        FROM categories
        ORDER BY id ASC"
    );

    $categories = $query->fetchAll();

    Response::success(
        "Категории получены",
        $categories
    );

} catch (PDOException $e) {
    Response::error("Ошибка сервера", 500);
}
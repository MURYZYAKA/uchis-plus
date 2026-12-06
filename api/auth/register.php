<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";

// Проверка метода запроса
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    Response::error("Метод запроса не поддерживается", 405);
}

// Получение данных в формате JSON
$data = json_decode(
    file_get_contents("php://input"),
    true
);

if (!is_array($data)) {
    Response::error("Некорректный формат JSON", 400);
}

// Проверка наличия полей
$fields = [
    "fullname",
    "email",
    "password",
    "confirm_password"
];

foreach ($fields as $field) {
    if (!isset($data[$field]) ||
        !is_string($data[$field])) {
        Response::error("Заполните все поля", 400);
    }
}

$fullname = trim($data["fullname"]);
$email = strtolower(trim($data["email"]));
$password = $data["password"];
$confirmPassword = $data["confirm_password"];

// Проверка имени
if (mb_strlen($fullname) < 2 ||
    mb_strlen($fullname) > 100) {
    Response::error(
        "Имя должно содержать от 2 до 100 символов",
        400
    );
}

// Проверка электронной почты
if (strlen($email) > 255 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    Response::error("Некорректная электронная почта", 400);
}

// Проверка пароля
if (mb_strlen($password) < 8 ||
    strlen($password) > 72 ||
    strpos($password, "\0") !== false) {
    Response::error(
        "Пароль должен содержать минимум 8 символов и не более 72 байт",
        400
    );
}

// Проверка совпадения паролей
if ($password !== $confirmPassword) {
    Response::error("Пароли не совпадают", 400);
}

try {
    $database = new Database();
    $connection = $database->connect();

    // Проверка существования пользователя
    $query = $connection->prepare(
        "SELECT id FROM users WHERE email = ?"
    );

    $query->execute([$email]);

    if ($query->fetch()) {
        Response::error(
            "Пользователь с такой почтой уже существует",
            409
        );
    }

    // Получение роли студента
    $query = $connection->prepare(
        "SELECT id FROM roles WHERE name = ?"
    );

    $query->execute(["student"]);

    $role = $query->fetch();

    if (!$role) {
        Response::error("Роль студента не найдена", 500);
    }

    // Хеширование пароля
    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    // Добавление пользователя
    $query = $connection->prepare(
        "INSERT INTO users
        (fullname, email, password_hash, role_id, status)
        VALUES (?, ?, ?, ?, 'active')"
    );

    $query->execute([
        $fullname,
        $email,
        $passwordHash,
        $role["id"]
    ]);

    $userId = (int) $connection->lastInsertId();

    Response::success(
        "Регистрация успешно завершена",
        [
            "id" => $userId,
            "fullname" => $fullname,
            "email" => $email,
            "role" => "student",
            "status" => "active"
        ],
        201
    );

} catch (PDOException $e) {

    if (($e->errorInfo[1] ?? null) == 1062) {
        Response::error(
            "Пользователь с такой почтой уже существует",
            409
        );
    }

    Response::error(
        "Ошибка сервера при регистрации",
        500
    );
}
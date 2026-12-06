<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/admin_users.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "PUT") {
    header("Allow: PUT");
    Response::error("Метод не поддерживается", 405);
}

try {
    $db = (new Database())->connect();

    $admin = Auth::requireRole($db, ["admin"]);

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    $id = $data["id"] ?? null;
    $status = $data["status"] ?? "";

    if (!is_int($id) || $id < 1) {
        Response::error(
            "Некорректный ID пользователя",
            400
        );
    }

    // Проверяем допустимый статус
    if (!in_array($status, [
        "active",
        "blocked"
    ], true)) {

        Response::error(
            "Некорректный статус аккаунта",
            400
        );
    }

    $db->beginTransaction();

    // Блокируем операции изменения прав
    $adminRoleId = AdminUsers::lockAdminRole(
        $db,
        $admin["id"]
    );

    // Получаем пользователя
    $user = AdminUsers::getUser($db, $id);

    // Проверяем текущий статус
    if ($user["status"] === $status) {

        $db->commit();

        Response::success(
            "Пользователь уже имеет указанный статус",
            [
                "id" => $id,
                "status" => $status
            ]
        );
    }

    // Защита последнего администратора
    if ($status === "blocked") {

        AdminUsers::protectLastAdmin(
            $db,
            $user,
            $adminRoleId
        );
    }

    // Изменяем статус пользователя
    $query = $db->prepare(
        "UPDATE users
        SET status = ?
        WHERE id = ?"
    );

    $query->execute([
        $status,
        $id
    ]);

    $db->commit();

    Response::success(
        $status === "blocked"
            ? "Пользователь успешно заблокирован"
            : "Пользователь успешно разблокирован",
        [
            "id" => $id,
            "old_status" => $user["status"],
            "status" => $status
        ]
    );

} catch (Throwable $e) {

    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    Response::error(
        "Ошибка при изменении статуса пользователя",
        500
    );
}
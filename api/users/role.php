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
    $roleId = $data["role_id"] ?? null;

    if (!is_int($id) 
         || !is_int($roleId) 
         || $id < 1 ||
        $roleId < 1) {

        Response::error(
            "Некорректные данные",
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

    // Проверяем существование новой роли
    $query = $db->prepare(
        "SELECT id, name
        FROM roles
        WHERE id = ?"
    );

    $query->execute([$roleId]);

    $role = $query->fetch();

    if (!$role) {
        AdminUsers::fail(
            $db,
            "Роль не найдена",
            404
        );
    }

    // Проверяем повторное назначение роли
    if ((int) $user["role_id"] === $roleId) {

        $db->commit();

        Response::success(
            "Пользователь уже имеет указанную роль",
            [
                "id" => $id,
                "role" => $role["name"]
            ]
        );
    }

    // Защита последнего администратора
    AdminUsers::protectLastAdmin(
        $db,
        $user,
        $adminRoleId
    );

    // Защищаем курсы преподавателя
    if ($role["name"] !== "teacher") {

        $query = $db->prepare(
            "SELECT COUNT(*)
            FROM courses
            WHERE teacher_id = ?"
        );

        $query->execute([$id]);

        if ((int) $query->fetchColumn() > 0) {

            AdminUsers::fail(
                $db,
                "Нельзя изменить роль преподавателя, у которого имеются курсы",
                409
            );
        }
    }

    // Защищаем историю обучения студента
    if ($role["name"] !== "student") {

        $query = $db->prepare(
            "SELECT COUNT(*)
            FROM enrollments
            WHERE student_id = ?"
        );

        $query->execute([$id]);

        if ((int) $query->fetchColumn() > 0) {

            AdminUsers::fail(
                $db,
                "Нельзя изменить роль студента с историей обучения",
                409
            );
        }
    }

    // Назначаем новую роль
    $query = $db->prepare(
        "UPDATE users
        SET role_id = ?
        WHERE id = ?"
    );

    $query->execute([
        $roleId,
        $id
    ]);

    $db->commit();

    Response::success(
        "Роль пользователя успешно изменена",
        [
            "id" => $id,
            "old_role_id" => (int) $user["role_id"],
            "role_id" => $roleId,
            "role" => $role["name"]
        ]
    );

} catch (Throwable $e) {

    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    Response::error(
        "Ошибка при изменении роли",
        500
    );
}
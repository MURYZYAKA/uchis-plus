<?php

require_once __DIR__ . "/response.php";

class AdminUsers
{
    public static function fail(
        $db,
        $message,
        $status = 400
    ) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        Response::error($message, $status);
    }

    public static function lockAdminRole($db, $actorId)
    {
        $query = $db->prepare(
            "SELECT id
            FROM roles
            WHERE name = 'admin'
            FOR UPDATE"
        );

        $query->execute();

        $adminRoleId = (int) $query->fetchColumn();

        if (!$adminRoleId) {
            self::fail(
                $db,
                "Роль администратора не найдена",
                500
            );
        }

        // Повторно проверяем права администратора
        $query = $db->prepare(
            "SELECT id
            FROM users
            WHERE id = ?
            AND role_id = ?
            AND status = 'active'
            FOR UPDATE"
        );

        $query->execute([
            $actorId,
            $adminRoleId
        ]);

        if (!$query->fetch()) {
            self::fail(
                $db,
                "Недостаточно прав доступа",
                403
            );
        }

        return $adminRoleId;
    }

    public static function getUser($db, $id)
    {
        $query = $db->prepare(
            "SELECT id, fullname, email,
                    role_id, status
            FROM users
            WHERE id = ?
            FOR UPDATE"
        );

        $query->execute([$id]);

        $user = $query->fetch();

        if (!$user) {
            self::fail(
                $db,
                "Пользователь не найден",
                404
            );
        }

        return $user;
    }

    public static function protectLastAdmin(
        $db,
        $user,
        $adminRoleId
    ) {
        if ((int) $user["role_id"] !== $adminRoleId ||
            $user["status"] !== "active") {
            return;
        }

        $query = $db->prepare(
            "SELECT id
            FROM users
            WHERE role_id = ?
            AND status = 'active'
            AND id <> ?
            FOR UPDATE"
        );

        $query->execute([
            $adminRoleId,
            $user["id"]
        ]);

        if (!$query->fetch()) {

            self::fail(
                $db,
                "Нельзя лишить доступа последнего активного администратора",
                409
            );
        }
    }
}
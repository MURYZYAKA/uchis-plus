<?php

require_once __DIR__ . "/../config/database.php";

class Audit
{
    private static $logoutUserId = null;

    // Запоминаем пользователя перед выходом
    public static function captureLogout()
    {
        self::$logoutUserId =
            $_SESSION["user_id"] ?? null;
    }

    // Записываем событие в базу данных
    public static function write(
        $db,
        $userId,
        $action,
        $entityType,
        $entityId,
        $description,
        $oldValue = null,
        $newValue = null,
        $status = "success",
        $actorRole = null
    ) {
        // Определяем роль пользователя
        if ($userId !== null && $actorRole === null) {

            $query = $db->prepare(
                "SELECT roles.name
                FROM users
                INNER JOIN roles
                    ON users.role_id = roles.id
                WHERE users.id = ?"
            );

            $query->execute([$userId]);

            $actorRole = $query->fetchColumn() ?: null;
        }

        // Получаем IP-адрес
        $ipAddress = $_SERVER["REMOTE_ADDR"] ?? null;

        if ($ipAddress !== null &&
            !filter_var($ipAddress, FILTER_VALIDATE_IP)) {
            $ipAddress = null;
        }

        $query = $db->prepare(
            "INSERT INTO audit_logs
            (
                user_id,
                actor_role,
                action,
                entity_type,
                entity_id,
                description,
                old_value,
                new_value,
                status,
                ip_address
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        $query->execute([
            $userId,
            $actorRole,
            $action,
            $entityType,
            $entityId,
            $description,

            $oldValue !== null
                ? json_encode(
                    $oldValue,
                    JSON_UNESCAPED_UNICODE
                )
                : null,

            $newValue !== null
                ? json_encode(
                    $newValue,
                    JSON_UNESCAPED_UNICODE
                )
                : null,

            $status,
            $ipAddress
        ]);
    }

    // Автоматическая обработка ответов API
    public static function onResponse(
        $success,
        $data = null,
        $httpStatus = 200
    ) {
        try {
            $path = str_replace(
                "\\",
                "/",
                $_SERVER["SCRIPT_FILENAME"] ?? ""
            );

            $route =
                basename(dirname($path)) .
                "/" .
                basename($path);

            $method =
                $_SERVER["REQUEST_METHOD"] ?? "";

            $userId =
                $_SESSION["user_id"] ?? null;

            $actorRole = null;

            $action = null;
            $entityType = null;
            $entityId = null;
            $description = null;

            $oldValue = null;
            $newValue = null;

            $status = "success";

            // Неудачная авторизация
            if (!$success) {

                if ($route !== "auth/login.php" 
                     || $method !== "POST" 
                     || !in_array($httpStatus, [
                        401, 403
                    ], true)) {

                    return;
                }

                $userId = null;
                $action = "login_failed";
                $entityType = "user";

                $description =
                    "Неудачная попытка авторизации";

                $status = "warning";

            } else {

                $data = is_array($data)
                    ? $data
                    : [];

                switch ($route) {

                    case "auth/register.php":

                        $userId = $data["id"] ?? null;

                        $action = "user_register";
                        $entityType = "user";
                        $entityId = $userId;

                        $description =
                            "Регистрация пользователя";

                        break;

                    case "auth/login.php":

                        $action = "user_login";
                        $entityType = "user";
                        $entityId = $userId;

                        $description =
                            "Вход пользователя в систему";

                        break;

                    case "auth/logout.php":

                        $userId = self::$logoutUserId;

                        if ($userId === null) {
                            return;
                        }

                        $action = "user_logout";
                        $entityType = "user";
                        $entityId = $userId;

                        $description =
                            "Выход пользователя из системы";

                        break;

                    case "courses/create.php":

                        $action = "course_create";
                        $entityType = "course";
                        $entityId = $data["id"] ?? null;

                        $description =
                            "Создание учебного курса";

                        break;

                    case "courses/update.php":

                        $action = "course_update";
                        $entityType = "course";
                        $entityId = $data["id"] ?? null;

                        $description =
                            "Редактирование учебного курса";

                        $newValue = [
                            "title" =>
                                $data["title"] ?? null,

                            "category_id" =>
                                $data["category_id"] ?? null,

                            "level" =>
                                $data["level"] ?? null
                        ];

                        break;

                    case "courses/status.php":

                        // Не записываем повторную
                        // установку того же статуса
                        if (!isset($data["old_status"])) {
                            return;
                        }

                        $actions = [
                            "published" => "course_publish",
                            "hidden" => "course_hide",
                            "archived" => "course_archive"
                        ];

                        $action =
                            $actions[$data["status"]] ?? null;

                        $entityType = "course";
                        $entityId = $data["id"] ?? null;

                        $description =
                            "Изменение статуса курса";

                        $oldValue = [
                            "status" => $data["old_status"]
                        ];

                        $newValue = [
                            "status" => $data["status"]
                        ];

                        break;

                    case "courses/delete.php":

                        $action = "course_delete";
                        $entityType = "course";
                        $entityId = $data["id"] ?? null;

                        $description =
                            "Удаление черновика курса";

                        break;

                    case "enrollments/index.php":

                        $action = $method === "DELETE"
                            ? "course_cancel"
                            : "course_enroll";

                        $entityType = "course";

                        $entityId =
                            $data["course_id"] ?? null;

                        $description = $method === "DELETE"
                            ? "Отмена записи на курс"
                            : "Запись студента на курс";

                        break;

                    case "users/update.php":

                        $action = "user_update";
                        $entityType = "user";
                        $entityId = $data["id"] ?? null;$actorRole = "admin";

                        $description =
                            "Редактирование аккаунта";

                        break;

                    case "users/role.php":

                        if (!isset($data["old_role_id"])) {
                            return;
                        }

                        $action = "role_update";
                        $entityType = "user";
                        $entityId = $data["id"] ?? null;

                        $actorRole = "admin";

                        $description =
                            "Изменение роли пользователя";

                        $oldValue = [
                            "role_id" => $data["old_role_id"]
                        ];

                        $newValue = [
                            "role_id" => $data["role_id"],
                            "role" => $data["role"]
                        ];

                        break;

                    case "users/status.php":

                        if (!isset($data["old_status"])) {
                            return;
                        }

                        $action =
                            $data["status"] === "blocked"
                                ? "user_block"
                                : "user_unblock";

                        $entityType = "user";
                        $entityId = $data["id"] ?? null;

                        $actorRole = "admin";

                        $description =
                            "Изменение статуса аккаунта";

                        $oldValue = [
                            "status" => $data["old_status"]
                        ];

                        $newValue = [
                            "status" => $data["status"]
                        ];

                        break;

                    default:
                        return;
                }
            }

            if ($action === null) {
                return;
            }

            $db = (new Database())->connect();

            self::write(
                $db,
                $userId,
                $action,
                $entityType,
                $entityId,
                $description,
                $oldValue,
                $newValue,
                $status,
                $actorRole
            );

        } catch (Throwable $e) {

            // Ошибка журнала не должна
            // нарушать основной ответ API
            error_log(
                "Audit: не удалось записать событие"
            );
        }
    }
}
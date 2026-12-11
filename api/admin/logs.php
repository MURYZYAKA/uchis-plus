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

    // Доступ только для администратора
    Auth::requireRole($db, ["admin"]);

    // Получаем параметры фильтрации
    $action = $_GET["action"] ?? "";
    $status = $_GET["status"] ?? "";
    $search = $_GET["search"] ?? "";

    if (!is_string($action) 
         || !is_string($status) 
         || !is_string($search)) {

        Response::error(
            "Некорректные параметры",
            400
        );
    }

    $search = trim($search);

    if (mb_strlen($search) > 150 
         || mb_strlen($action) > 100) {

        Response::error(
            "Слишком длинный запрос",
            400
        );
    }

    if (!in_array($status, [
        "",
        "success",
        "warning",
        "error"
    ], true)) {

        Response::error(
            "Некорректный статус события",
            400
        );
    }

    // Настройки постраничного вывода
    $page = filter_var(
        $_GET["page"] ?? 1,
        FILTER_VALIDATE_INT
    );

    $limit = filter_var(
        $_GET["limit"] ?? 50,
        FILTER_VALIDATE_INT
    );

    if (!$page 
         || $page < 1 
         || $page > 100000 
         || !$limit 
         || $limit < 1 
         || $limit > 100) {

        Response::error(
            "Некорректные параметры страницы",
            400
        );
    }

    $offset = ($page - 1) * $limit;

    // Формируем общую часть запроса
    $where = " FROM audit_logs

        LEFT JOIN users
            ON audit_logs.user_id = users.id

        WHERE 1 = 1";

    $params = [];

    // Фильтрация по действию
    if ($action !== "") {

        $where .= " AND audit_logs.action = ?";

        $params[] = $action;
    }

    // Фильтрация по статусу
    if ($status !== "") {

        $where .= " AND audit_logs.status = ?";

        $params[] = $status;
    }

    // Поиск событий
    if ($search !== "") {

        $where .= " AND (
            users.fullname LIKE ?
            OR users.email LIKE ?
            OR audit_logs.description LIKE ?
            OR audit_logs.action LIKE ?
        )";

        for ($i = 0; $i < 4; $i++) {
            $params[] = "%" . $search . "%";
        }
    }

    // Фильтрация по пользователю
    if (isset($_GET["user_id"])) {

        $userId = filter_var(
            $_GET["user_id"],
            FILTER_VALIDATE_INT
        );

        if (!$userId || $userId < 1) {

            Response::error(
                "Некорректный ID пользователя",
                400
            );
        }

        $where .= " AND audit_logs.user_id = ?";

        $params[] = $userId;
    }

    // Подсчитываем количество событий
    $query = $db->prepare(
        "SELECT COUNT(*)" . $where
    );

    $query->execute($params);

    $total = (int) $query->fetchColumn();

    // Получаем события журнала
    $sql = "SELECT
                audit_logs.id,
                audit_logs.user_id,

                users.fullname,
                users.email,

                audit_logs.actor_role,
                audit_logs.action,
                audit_logs.entity_type,
                audit_logs.entity_id,
                audit_logs.description,
                audit_logs.old_value,
                audit_logs.new_value,
                audit_logs.status,
                audit_logs.ip_address,
                audit_logs.created_at"

            . $where .

            " ORDER BY audit_logs.created_at DESC,
                       audit_logs.id DESC

            LIMIT " . (int) $limit .

            " OFFSET " . (int) $offset;

    $query = $db->prepare($sql);
    $query->execute($params);

    $logs = $query->fetchAll();

    // Преобразуем JSON-данные
    foreach ($logs as &$log) {

        $log["old_value"] =
            $log["old_value"] !== null
                ? json_decode(
                    $log["old_value"],
                    true
                )
                : null;

        $log["new_value"] =
            $log["new_value"] !== null
                ? json_decode(
                    $log["new_value"],
                    true
                )
                : null;
    }

    unset($log);

    // Общая статистика журнала
    $query = $db->query(
        "SELECT
            COUNT(*) AS total_events,

            COALESCE(SUM(
                status = 'success'
            ), 0) AS success_events,

            COALESCE(SUM(
                status = 'warning'
            ), 0) AS warning_events,

            COALESCE(SUM(
                status = 'error'
            ), 0) AS error_events

        FROM audit_logs"
    );

    $statistics = array_map(
        "intval",
        $query->fetch()
    );

    Response::success(
        "Журнал действий получен",
        [
            "statistics" => $statistics,
            "total" => $total,
            "page" => $page,
            "limit" => $limit,

            "total_pages" =>
                (int) ceil($total / $limit),

            "logs" => $logs
        ]
    );

} catch (Throwable $e) {

    Response::error(
        "Ошибка при получении журнала действий",
        500
    );
}
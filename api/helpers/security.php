<?php

require_once __DIR__ . "/../config/database.php";

class Security
{
    // Безопасный запуск сессии
    public static function startSession()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set("session.use_strict_mode", "1");
        ini_set("session.use_only_cookies", "1");
        ini_set("session.use_trans_sid", "0");

        $isHttps =
            !empty($_SERVER["HTTPS"]) &&
            $_SERVER["HTTPS"] !== "off";

        session_set_cookie_params([
            "lifetime" => 0,
            "path" => "/",
            "httponly" => true,
            "secure" => $isHttps,
            "samesite" => "Lax"
        ]);

        if (!session_start()) {

            throw new RuntimeException(
                "Не удалось запустить сессию"
            );
        }
    }

    // Создание CSRF-токена
    public static function csrfToken()
    {
        self::startSession();

        if (empty($_SESSION["csrf_token"])) {

            $_SESSION["csrf_token"] =
                bin2hex(random_bytes(32));
        }

        return $_SESSION["csrf_token"];
    }

    // Проверка CSRF-токена
    public static function verifyCsrf()
    {
        self::startSession();

        $token =
            $_SERVER["HTTP_X_CSRF_TOKEN"] ?? "";

        $sessionToken =
            $_SESSION["csrf_token"] ?? "";

        if (!is_string($token) 
             || !is_string($sessionToken) 
             || $token === "" 
             || $sessionToken === "" 
             || !hash_equals($sessionToken, $token)) {

            Response::error(
                "Недействительный CSRF-токен",
                403
            );
        }
    }

    // Ограничение количества попыток входа
    public static function limitLogin()
    {
        $db = (new Database())->connect();

        $ipAddress =
            $_SERVER["REMOTE_ADDR"] ?? "unknown";

        $ipHash = hash("sha256", $ipAddress);

        // Десятиминутный интервал
        $windowSeconds = 600;

        $windowStart =
            intdiv(time(), $windowSeconds)
            * $windowSeconds;

        $maxAttempts = 10;

        try {
            $db->beginTransaction();

            $query = $db->prepare(
                "INSERT INTO login_rate_limits
                (
                    ip_hash,
                    window_start,
                    attempts
                )
                VALUES (?, ?, 1)

                ON DUPLICATE KEY UPDATE
                    attempts = attempts + 1"
            );

            $query->execute([
                $ipHash,
                $windowStart
            ]);

            $query = $db->prepare(
                "SELECT attempts
                FROM login_rate_limits
                WHERE ip_hash = ?
                AND window_start = ?"
            );

            $query->execute([
                $ipHash,
                $windowStart
            ]);

            $attempts =
                (int) $query->fetchColumn();

            $db->commit();

            if ($attempts > $maxAttempts) {

                $retryAfter = max(
                    1,
                    $windowStart +
                    $windowSeconds -
                    time()
                );

                header(
                    "Retry-After: " . $retryAfter
                );

                Response::error(
                    "Слишком много попыток входа. Попробуйте позже",
                    429
                );
            }

        } catch (Throwable $e) {

            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $e;
        }
    }

    // Общая проверка безопасности API
    public static function guard()
    {
        $method =
            $_SERVER["REQUEST_METHOD"] ?? "";

        // GET-запросы не требуют CSRF-токена
        if (!in_array($method, [
            "POST",
            "PUT",
            "PATCH",
            "DELETE"
        ], true)) {
            return;
        }

        try {
            self::verifyCsrf();

            $path = str_replace(
                "\\",
                "/",
                $_SERVER["SCRIPT_FILENAME"] ?? ""
            );

            $route =
                basename(dirname($path)) .
                "/" .
                basename($path);

            // Ограничиваем запросы авторизации
            if ($route === "auth/login.php" &&
                $method === "POST") {

                self::limitLogin();
            }

        } catch (Throwable $e) {

            error_log(
                "Security: ошибка проверки безопасности"
            );

            Response::error(
                "Ошибка системы безопасности",
                500
            );
        }
    }
}
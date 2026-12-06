<?php

require_once __DIR__ . "/audit.php";
require_once __DIR__ . "/security.php";

class Response
{
    public static function success(
        $message,
        $data = null,
        $status = 200
    ) {
        // Записываем успешное событие
        Audit::onResponse(
            true,
            $data,
            $status
        );

        http_response_code($status);

        header(
            "Content-Type: application/json; charset=UTF-8"
        );

        header("X-Content-Type-Options: nosniff");

        header("Cache-Control: no-store");

        echo json_encode(
            [
                "success" => true,
                "message" => $message,
                "data" => $data
            ],
            JSON_UNESCAPED_UNICODE |
            JSON_PRETTY_PRINT
        );

        exit;
    }

    public static function error(
        $message,
        $status = 400
    ) {
        // Записываем предусмотренные ошибки
        Audit::onResponse(
            false,
            null,
            $status
        );

        http_response_code($status);

        header(
            "Content-Type: application/json; charset=UTF-8"
        );

        header("X-Content-Type-Options: nosniff");

        header("Cache-Control: no-store");

        echo json_encode(
            [
                "success" => false,
                "message" => $message
            ],
            JSON_UNESCAPED_UNICODE |
            JSON_PRETTY_PRINT
        );

        exit;
    }
}

// Запускаем проверку безопасности
Security::guard();
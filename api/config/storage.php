<?php

class Storage
{
    const MAX_COVER_SIZE = 5 * 1024 * 1024;

    const MAX_MATERIAL_SIZE = 10 * 1024 * 1024;

    const BASE_URL =
        "http://localhost/education-platform/api/files/view.php";

    // Хранилище за пределами htdocs
    public static function directory()
    {
        return dirname(DIR, 4)
            . DIRECTORY_SEPARATOR
            . "uchis-plus-storage";
    }

    // Создаём папку хранилища
    public static function prepare()
    {
        $directory = self::directory();

        if (!is_dir($directory)) {

            if (!mkdir($directory, 0700, true) &&
                !is_dir($directory)) {

                throw new RuntimeException(
                    "Не удалось создать хранилище"
                );
            }
        }

        return $directory;
    }

    // Формируем ссылку для получения файла
    public static function url($type, $id, $filename)
    {
        return self::BASE_URL . "?" .
            http_build_query([
                "type" => $type,
                "id" => $id,
                "file" => $filename
            ]);
    }

    // Допустимое серверное имя файла
    public static function validFilename($filename)
    {
        return is_string($filename) &&
            preg_match(
                '/\A[a-f0-9]{32}\.(jpg|png|webp|pdf)\z/',
                $filename
            ) === 1;
    }

    // Определяем тип содержимого
    public static function mimeType($extension)
    {
        $types = [
            "jpg" => "image/jpeg",
            "png" => "image/png",
            "webp" => "image/webp",
            "pdf" => "application/pdf"
        ];

        return $types[$extension] ?? null;
    }
}
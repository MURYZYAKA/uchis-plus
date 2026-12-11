<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/storage.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    Response::error("Метод не поддерживается", 405);
}

$savedPath = null;

try {
    $db = (new Database())->connect();

    $user = Auth::requireRole(
        $db,
        ["teacher", "admin"]
    );

    // Получаем назначение файла
    $type = $_POST["type"] ?? "";

    $id = filter_var(
        $_POST["id"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!in_array($type, [
        "cover",
        "material"
    ], true)) {

        Response::error(
            "Некорректный тип загрузки",
            400
        );
    }

    if (!$id   || $id < 1) {
        Response::error("Некорректный ID", 400);
    }

    // Проверяем наличие файла
    $file = $_FILES["file"] ?? null;

    if (!is_array($file) 
         || !isset($file["error"]) 
         || !is_int($file["error"])) {

        Response::error("Файл не передан", 400);
    }

    if (in_array($file["error"], [
        UPLOAD_ERR_INI_SIZE,
        UPLOAD_ERR_FORM_SIZE
    ], true)) {

        Response::error(
            "Превышен допустимый размер файла",
            413
        );
    }

    if ($file["error"] !== UPLOAD_ERR_OK) {

        Response::error(
            "Ошибка загрузки файла",
            400
        );
    }

    $temporaryPath = $file["tmp_name"];

    if (!is_uploaded_file($temporaryPath)) {

        Response::error(
            "Некорректный загруженный файл",
            400
        );
    }

    // Проверяем размер файла
    $maxSize = $type === "cover"
        ? Storage::MAX_COVER_SIZE
        : Storage::MAX_MATERIAL_SIZE;

    $size = filesize($temporaryPath);

    if ($size === false   || $size < 1) {
        Response::error("Файл пуст или повреждён", 400);
    }

    if ($size > $maxSize) {

        Response::error(
            "Превышен допустимый размер файла",
            413
        );
    }

    // Проверяем реальный формат файла
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $mime = $finfo->file($temporaryPath);

    $allowedTypes = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp"
    ];

    if ($type === "material") {

        $allowedTypes["application/pdf"] = "pdf";
    }

    if (!isset($allowedTypes[$mime])) {

        Response::error(
            "Недопустимый формат файла",
            415
        );
    }

    $extension = $allowedTypes[$mime];

    // Дополнительная проверка изображений
    if (strpos($mime, "image/") === 0) {

        $image = @getimagesize($temporaryPath);

        if (!$image 
             || ($image["mime"] ?? "") !== $mime 
             || $image[0] > 8000 ||
            $image[1] > 8000) {

            Response::error(
                "Некорректное изображение",
                400
            );
        }
    }

    // Определяем курс
    if ($type === "cover") {

        $courseId = $id;

    } else {

        $query = $db->prepare(
            "SELECT sections.course_id
            FROM lessons
            INNER JOIN sections
                ON lessons.section_id = sections.id
            WHERE lessons.id = ?"
        );

        $query->execute([$id]);

        $courseId = (int) $query->fetchColumn();

        if (!$courseId) {
            Response::error("Урок не найден", 404);
        }
    }

    $db->beginTransaction();

    // Проверяем владельца курса
    $query = $db->prepare(
        "SELECT id, teacher_id, status
        FROM courses
        WHERE id = ?
        FOR UPDATE"
    );

    $query->execute([$courseId]);

    $course = $query->fetch();

    if (!$course) {

        $db->rollBack();

        Response::error("Курс не найден", 404);
    }

    if ($user["role"] !== "admin" &&
        (int) $course["teacher_id"] !==
        (int) $user["id"]) {

        $db->rollBack();

        Response::error(
            "Недостаточно прав доступа",
            403
        );
    }

    if ($course["status"] === "archived") {

        $db->rollBack();

        Response::error(
            "Курс находится в архиве",
            409
        );
    }

    // Повторно проверяем принадлежность урока
    if ($type === "material") {

        $query = $db->prepare(
            "SELECT lessons.id
            FROM lessons
            INNER JOIN sections
                ON lessons.section_id = sections.id
            WHERE lessons.id = ?
            AND sections.course_id = ?
            FOR UPDATE"
        );

        $query->execute([$id, $courseId]);

        if (!$query->fetch()) {

            $db->rollBack();

            Response::error("Урок не найден", 404);
        }
    }

    // Создаём уникальное имя файла
    $filename =
        bin2hex(random_bytes(16)) .
        "." .
        $extension;

    $directory = Storage::prepare();

    $destination =
        $directory .
        DIRECTORY_SEPARATOR .
        $filename;

    // Перемещаем файл в защищённое хранилище
    if (!move_uploaded_file(
        $temporaryPath,
        $destination
    )) {

        throw new RuntimeException(
            "Не удалось сохранить файл"
        );
    }

    $savedPath = $destination;

    // Формируем ссылку
    $url = Storage::url(
        $type,
        $id,
        $filename
    );

    // Сохраняем ссылку в базе данных
    if ($type === "cover") {

        $query = $db->prepare(
            "UPDATE courses
            SET cover_image = ?
            WHERE id = ?"
        );

    } else {

        $query = $db->prepare(
            "UPDATE lessons
            SET material_url = ?
            WHERE id = ?"
        );
    }

    $query->execute([$url, $id]);

    $db->commit();

    $savedPath = null;

    Response::success(
        "Файл успешно загружен",
        [
            "id" => $id,
            "type" => $type,
            "url" => $url,
            "mime_type" => $mime,
            "size" => $size
        ],
        201
    );

} catch (Throwable $e) {

    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    // Удаляем файл, если запись в БД не удалась
    if ($savedPath !== null &&
        is_file($savedPath)) {

        @unlink($savedPath);
    }

    Response::error(
        "Ошибка при загрузке файла",
        500
    );
}
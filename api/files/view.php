<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/storage.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

$type = $_GET["type"] ?? "";
$filename = $_GET["file"] ?? "";

$id = filter_var(
    $_GET["id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!in_array($type, [
    "cover",
    "material"
], true) 
     || !$id 
     || $id < 1 
     || !Storage::validFilename($filename)) {

    Response::error(
        "Некорректные параметры файла",
        400
    );
}

try {
    $db = (new Database())->connect();

    $url = Storage::url(
        $type,
        $id,
        $filename
    );

    // Получение обложки курса
    if ($type === "cover") {

        $query = $db->prepare(
            "SELECT
                id,
                teacher_id,
                status,
                cover_image
            FROM courses
            WHERE id = ?"
        );

        $query->execute([$id]);

        $course = $query->fetch();

        if (!$course 
             || $course["cover_image"] !== $url) {

            Response::error("Файл не найден", 404);
        }

        // Опубликованная обложка доступна всем
        if ($course["status"] !== "published") {

            $user = Auth::requireUser($db);

            $allowed =
                $user["role"] === "admin" 
                 || (
                    $user["role"] === "teacher" &&
                    (int) $course["teacher_id"] ===
                    (int) $user["id"]
                );

            // Доступ студента к обложке своего курса
            if (!$allowed &&
                $user["role"] === "student" &&
                in_array($course["status"], [
                    "hidden",
                    "archived"
                ], true)) {

                $query = $db->prepare(
                    "SELECT id
                    FROM enrollments
                    WHERE student_id = ?
                    AND course_id = ?
                    AND status <> 'cancelled'"
                );

                $query->execute([
                    $user["id"],
                    $id
                ]);

                $allowed = (bool) $query->fetch();
            }

            if (!$allowed) {

                Response::error(
                    "Недостаточно прав доступа",
                    403
                );
            }
        }
    }

    // Получение учебного материала
    if ($type === "material") {

        $user = Auth::requireUser($db);

        $query = $db->prepare(
            "SELECT
                lessons.id,
                lessons.material_url,
                lessons.status AS lesson_status,
                lessons.sort_order AS lesson_order,

                sections.course_id,
                sections.sort_order AS section_order,

                courses.teacher_id,
                courses.status AS course_status

            FROM lessons

            INNER JOIN sections
                ON lessons.section_id = sections.id

            INNER JOIN courses
                ON sections.course_id = courses.id

            WHERE lessons.id = ?"
        );

        $query->execute([$id]);

        $lesson = $query->fetch();

        if (!$lesson 
             || $lesson["material_url"] !== $url) {

            Response::error("Файл не найден", 404);
        }

        // Проверяем преподавателя и администратора
        $allowed =
            $user["role"] === "admin" 
             || (
                $user["role"] === "teacher" &&
                (int) $lesson["teacher_id"] ===
                (int) $user["id"]
            );

        // Проверяем доступ студента
        if ($user["role"] === "student" &&
            $lesson["lesson_status"] === "published" &&
            in_array($lesson["course_status"], [
                "published",
                "hidden"
            ], true)) {

            $query = $db->prepare(
                "SELECT id
                FROM enrollments
                WHERE student_id = ?
                AND course_id = ?
                AND status <> 'cancelled'"
            );

            $query->execute([
                $user["id"],
                $lesson["course_id"]
            ]);

            $enrollment = $query->fetch();

            if ($enrollment) {

                // Проверяем, завершён ли этот урок
                $query = $db->prepare(
                    "SELECT id
                    FROM lesson_progress
                    WHERE enrollment_id = ?
                    AND lesson_id = ?
                    AND status = 'completed'"
                );

                $query->execute([
                    $enrollment["id"],
                    $id
                ]);

                if ($query->fetch()) {

                    $allowed = true;

                } else {

                    // Проверяем предыдущие уроки
                    $query = $db->prepare(
                        "SELECT COUNT(*)
                        FROM lessons

                        INNER JOIN sections
                            ON lessons.section_id =
                               sections.id

                        LEFT JOIN lesson_progress
                            ON lesson_progress.lesson_id =
                               lessons.id

                            AND lesson_progress.enrollment_id = ?

                            AND lesson_progress.status =
                                'completed'

                        WHERE sections.course_id = ?

                        AND lessons.status = 'published'

                        AND (
                            sections.sort_order < ?

                            OR (
                                sections.sort_order = ?
                                AND lessons.sort_order < ?
                            )
                        )

                        AND lesson_progress.id IS NULL"
                    );

                    $query->execute([
                        $enrollment["id"],
                        $lesson["course_id"],
                        $lesson["section_order"],
                        $lesson["section_order"],
                        $lesson["lesson_order"]
                    ]);

                    $allowed =
                        (int) $query->fetchColumn() === 0;
                }
            }
        }

        if (!$allowed) {

            Response::error(
                "Учебный материал недоступен",
                403
            );
        }
    }

    // Определяем расположение файла
    $path =
        Storage::directory() .
        DIRECTORY_SEPARATOR .
        $filename;

    if (!is_file($path) 
         || !is_readable($path)) {

        Response::error("Файл не найден", 404);
    }

    $extension = pathinfo(
        $filename,
        PATHINFO_EXTENSION
    );

    $mime = Storage::mimeType($extension);

    if ($mime === null) {

        Response::error(
            "Недопустимый формат файла",
            415
        );
    }

    // Отправляем файл пользователю
    header("Content-Type: " . $mime);

    header("Content-Length: " . filesize($path));

    header("X-Content-Type-Options: nosniff");

    header("Cache-Control: private, no-store");

    if ($type === "material") {

        header(
            'Content-Disposition: attachment; filename="material.'
            . $extension . '"'
        );

    } else {

        header("Content-Disposition: inline");
    }

    readfile($path);

    exit;

} catch (Throwable $e) {

    Response::error(
        "Ошибка при получении файла",
        500
    );
}
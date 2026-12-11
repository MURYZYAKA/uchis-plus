<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/progress.php";
require_once __DIR__ . "/../middleware/auth.php";

$method = $_SERVER["REQUEST_METHOD"];

if (!in_array($method, ["GET", "POST"], true)) {
    header("Allow: GET, POST");
    Response::error("Метод не поддерживается", 405);
}

$courseId = filter_var(
    $_GET["course_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$courseId   || $courseId < 1) {
    Response::error("Некорректный ID курса", 400);
}

try {
    $database = new Database();
    $connection = $database->connect();

    $user = Auth::requireRole(
        $connection,
        ["student"]
    );

    if ($method === "POST") {
        $connection->beginTransaction();
    }

    // Проверяем доступность курса
    $sql = "SELECT id, title, status
            FROM courses
            WHERE id = ?";

    if ($method === "POST") {
        $sql .= " FOR UPDATE";
    }

    $query = $connection->prepare($sql);
    $query->execute([$courseId]);

    $course = $query->fetch();

    if (!$course) {
        Response::error("Курс не найден", 404);
    }

    if (!in_array($course["status"], [
        "published",
        "hidden"
    ], true)) {

        Response::error(
            "Курс недоступен для обучения",
            403
        );
    }

    // Проверяем запись студента на курс
    $sql = "SELECT id, status
            FROM enrollments
            WHERE student_id = ?
            AND course_id = ?";

    if ($method === "POST") {
        $sql .= " FOR UPDATE";
    }

    $query = $connection->prepare($sql);

    $query->execute([
        $user["id"],
        $courseId
    ]);

    $enrollment = $query->fetch();

    if (!$enrollment 
         || $enrollment["status"] === "cancelled") {

        Response::error(
            "Вы не записаны на этот курс",
            403
        );
    }

    $enrollmentId = (int) $enrollment["id"];

    // Получаем список опубликованных уроков
    $query = $connection->prepare(
        "SELECT
            lessons.id,
            lessons.title,
            lessons.duration,
            lessons.sort_order,

            sections.id AS section_id,
            sections.title AS section_title,

            lesson_progress.status AS progress_status,
            lesson_progress.completed_at

        FROM lessons

        INNER JOIN sections
            ON lessons.section_id = sections.id

        LEFT JOIN lesson_progress
            ON lesson_progress.lesson_id = lessons.id
            AND lesson_progress.enrollment_id = ?

        WHERE sections.course_id = ?
        AND lessons.status = 'published'

        ORDER BY
            sections.sort_order ASC,
            lessons.sort_order ASC"
    );

    $query->execute([
        $enrollmentId,
        $courseId
    ]);

    $lessons = $query->fetchAll();

    // Последовательная разблокировка уроков
    $unlocked = true;
    $completedLessons = 0;

    foreach ($lessons as &$lesson) {

        $lesson["id"] = (int) $lesson["id"];

        $lesson["progress_status"] =
            $lesson["progress_status"] ?? "not_started";

        $completed =
            $lesson["progress_status"] === "completed";

        $lesson["is_locked"] =
            !$unlocked && !$completed;

        if ($completed) {
            $completedLessons++;
        } else {
            $unlocked = false;
        }
    }

    unset($lesson);

    $totalLessons = count($lessons);

    $progressPercent = $totalLessons > 0
        ? (int) round(
            $completedLessons / $totalLessons * 100
        )
        : 0;

    // Получение программы курса
    if ($method === "GET" &&
        !isset($_GET["lesson_id"])) {

        Response::success(
            "Программа курса получена",
            [
                "course_id" => $courseId,
                "enrollment_id" => $enrollmentId,
                "total_lessons" => $totalLessons,
                "completed_lessons" => $completedLessons,
                "progress_percent" => $progressPercent,
                "lessons" => $lessons
            ]
        );
    }

    // Получаем ID конкретного урока
    if ($method === "GET") {

        $lessonId = filter_var(
            $_GET["lesson_id"] ?? null,
            FILTER_VALIDATE_INT
        );

    } else {

        $data = json_decode(
            file_get_contents("php://input"),
            true
        );

        if (!is_array($data)) {
            Response::error("Некорректный JSON", 400);
        }

        $lessonId = $data["lesson_id"] ?? null;
        $action = $data["action"] ?? "";

        if (!in_array($action, [
            "start",
            "complete"
        ], true)) {

            Response::error(
                "Некорректное действие",
                400
            );
        }
    }

    if (!is_int($lessonId) || $lessonId < 1) {
        Response::error("Некорректный ID урока", 400);
    }

    // Ищем урок в программе курса
    $selectedLesson = null;

    foreach ($lessons as $lesson) {

        if ($lesson["id"] === $lessonId) {
            $selectedLesson = $lesson;
            break;
        }
    }

    if (!$selectedLesson) {
        Response::error("Урок не найден", 404);
    }

    // Проверяем разблокировку урока
    if ($selectedLesson["is_locked"]) {

        Response::error(
            "Сначала необходимо пройти предыдущие уроки",
            403
        );
    }

    // Получение учебного материала
    if ($method === "GET") {

        $query = $connection->prepare(
            "SELECT
                id,
                section_id,
                title,
                content,
                practical_task,
                material_url,
                duration
            FROM lessons
            WHERE id = ?
            AND section_id = ?
            AND status = 'published'"
        );

        $query->execute([
            $lessonId,
            $selectedLesson["section_id"]
        ]);

        $lessonData = $query->fetch();

        if (!$lessonData) {
            Response::error("Урок не найден", 404);
        }

        $lessonData["progress_status"] =
            $selectedLesson["progress_status"];

        Response::success(
            "Учебный материал получен",
            $lessonData
        );
    }

    // Проверяем статус обучения
    if ($enrollment["status"] === "completed" &&
        $selectedLesson["progress_status"] !== "completed") {

        Response::error(
            "Курс уже завершён",
            409
        );
    }

    // Начало изучения урока
    if ($action === "start") {

        $query = $connection->prepare(
            "INSERT INTO lesson_progress
            (
                enrollment_id,
                lesson_id,
                status
            )
            VALUES (?, ?, 'in_progress')
            ON DUPLICATE KEY UPDATE
                status = status"
        );

        $query->execute([
            $enrollmentId,
            $lessonId
        ]);
    }

    // Завершение урока
    if ($action === "complete") {

        $query = $connection->prepare(
            "INSERT INTO lesson_progress
            (
                enrollment_id,
                lesson_id,
                status,
                completed_at
            )
            VALUES (
                ?, ?,
                'completed',
                CURRENT_TIMESTAMP
            )
            ON DUPLICATE KEY UPDATE
                status = 'completed',
                completed_at = COALESCE(
                    completed_at,
                    CURRENT_TIMESTAMP
                )"
        );

        $query->execute([
            $enrollmentId,
            $lessonId
        ]);
    }

    // Получаем актуальный статус урока
    $query = $connection->prepare(
        "SELECT status
        FROM lesson_progress
        WHERE enrollment_id = ?
        AND lesson_id = ?"
    );

    $query->execute([
        $enrollmentId,
        $lessonId
    ]);

    $lessonStatus = $query->fetchColumn();

    // Пересчитываем прогресс курса
    $progress = LearningProgress::checkCompletion(
        $connection,
        $enrollmentId,
        $courseId
    );$connection->commit();

    Response::success(
        $action === "complete"
            ? "Урок успешно завершён"
            : "Изучение урока начато",
        [
            "lesson_id" => $lessonId,
            "lesson_status" => $lessonStatus,
            "progress" => $progress
        ]
    );

} catch (PDOException $e) {

    if (isset($connection) &&
        $connection->inTransaction()) {
        $connection->rollBack();
    }

    Response::error(
        "Ошибка сервера при обработке прогресса",
        500
    );
}
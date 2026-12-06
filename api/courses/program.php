<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

$courseId = filter_var(
    $_GET["course_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$courseId || $courseId < 1) {
    Response::error("Некорректный ID курса", 400);
}

try {
    $db = (new Database())->connect();

    // Получаем информацию об опубликованном курсе
    $query = $db->prepare(
        "SELECT
            courses.id,
            courses.title,
            courses.description,
            courses.cover_image,
            courses.level,
            courses.published_at,

            categories.name AS category,

            users.fullname AS teacher

        FROM courses

        INNER JOIN categories
            ON courses.category_id = categories.id

        INNER JOIN users
            ON courses.teacher_id = users.id

        WHERE courses.id = ?
        AND courses.status = 'published'"
    );

    $query->execute([$courseId]);

    $course = $query->fetch();

    if (!$course) {
        Response::error("Курс не найден", 404);
    }

    // Получаем разделы курса
    $query = $db->prepare(
        "SELECT
            id,
            title,
            description,
            sort_order
        FROM sections
        WHERE course_id = ?
        ORDER BY sort_order ASC"
    );

    $query->execute([$courseId]);

    $sections = $query->fetchAll();

    // Получаем опубликованные уроки
    $lessonsQuery = $db->prepare(
        "SELECT
            id,
            title,
            duration,
            sort_order
        FROM lessons
        WHERE section_id = ?
        AND status = 'published'
        ORDER BY sort_order ASC"
    );

    // Получаем опубликованные тесты
    $testsQuery = $db->prepare(
        "SELECT
            id,
            title,
            description,
            time_limit,
            passing_score
        FROM tests
        WHERE section_id = ?
        AND status = 'published'
        ORDER BY id ASC"
    );

    $program = [];

    $totalLessons = 0;
    $totalTests = 0;
    $totalDuration = 0;

    foreach ($sections as $section) {

        $sectionId = (int) $section["id"];

        $lessonsQuery->execute([$sectionId]);

        $lessons = $lessonsQuery->fetchAll();

        $testsQuery->execute([$sectionId]);

        $tests = $testsQuery->fetchAll();

        // Пропускаем пустые разделы
        if (count($lessons) === 0 &&
            count($tests) === 0) {

            continue;
        }

        foreach ($lessons as &$lesson) {

            $lesson["id"] = (int) $lesson["id"];

            $lesson["duration"] =
                (int) $lesson["duration"];

            $totalDuration += $lesson["duration"];
        }

        unset($lesson);

        foreach ($tests as &$test) {

            $test["id"] = (int) $test["id"];

            $test["time_limit"] =
                (int) $test["time_limit"];

            $test["passing_score"] =
                (int) $test["passing_score"];
        }

        unset($test);

        $totalLessons += count($lessons);

        $totalTests += count($tests);

        $section["id"] = $sectionId;

        $section["lessons"] = $lessons;

        $section["tests"] = $tests;

        $program[] = $section;
    }

    // Формируем итоговые данные курса
    $course["id"] = (int) $course["id"];

    $course["sections_count"] = count($program);

    $course["lessons_count"] = $totalLessons;

    $course["tests_count"] = $totalTests;

    $course["duration_minutes"] = $totalDuration;

    $course["sections"] = $program;

    Response::success(
        "Программа курса получена",
        $course
    );

} catch (Throwable $e) {

    Response::error(
        "Ошибка при получении программы курса",
        500
    );
}
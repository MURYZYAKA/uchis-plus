<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/testing.php";
require_once __DIR__ . "/../middleware/auth.php";

$method = $_SERVER["REQUEST_METHOD"];

if (!in_array($method, [
    "GET", "PUT", "POST"
], true)) {

    header("Allow: GET, PUT, POST");
    Response::error("Метод не поддерживается", 405);
}

$attemptId = filter_var(
    $_GET["attempt_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$attemptId   || $attemptId < 1) {
    Response::error("Некорректный ID попытки", 400);
}

try {
    $db = (new Database())->connect();

    $user = Auth::requireRole($db, ["student"]);

    // Проверяем принадлежность попытки студенту
    $query = $db->prepare(
        "SELECT
            test_attempts.enrollment_id,
            enrollments.course_id
        FROM test_attempts
        INNER JOIN enrollments
            ON test_attempts.enrollment_id = enrollments.id
        WHERE test_attempts.id = ?
        AND enrollments.student_id = ?"
    );

    $query->execute([
        $attemptId, $user["id"]
    ]);

    $route = $query->fetch();

    if (!$route) {
        Response::error("Попытка не найдена", 404);
    }

    $courseId = (int) $route["course_id"];

    $enrollmentId = (int) $route["enrollment_id"];

    $db->beginTransaction();

    // Проверяем состояние курса
    $query = $db->prepare(
        "SELECT status FROM courses
        WHERE id = ?
        FOR UPDATE"
    );

    $query->execute([$courseId]);

    $courseStatus = $query->fetchColumn();

    // Проверяем состояние записи на курс
    $query = $db->prepare(
        "SELECT status FROM enrollments
        WHERE id = ?
        AND student_id = ?
        AND course_id = ?
        FOR UPDATE"
    );

    $query->execute([
        $enrollmentId,
        $user["id"],
        $courseId
    ]);

    $enrollmentStatus = $query->fetchColumn();

    if (!$enrollmentStatus) {
        Testing::fail($db, "Запись не найдена", 404);
    }

    // Получаем попытку тестирования
    $query = $db->prepare(
        "SELECT *
        FROM test_attempts
        WHERE id = ?
        AND enrollment_id = ?
        FOR UPDATE"
    );

    $query->execute([
        $attemptId, $enrollmentId
    ]);

    $attempt = $query->fetch();

    if (!$attempt) {
        Testing::fail($db, "Попытка не найдена", 404);
    }

    // Получаем настройки теста
    $query = $db->prepare(
        "SELECT tests.*
        FROM tests
        INNER JOIN sections
            ON tests.section_id = sections.id
        WHERE tests.id = ?
        AND sections.course_id = ?"
    );

    $query->execute([
        $attempt["test_id"], $courseId
    ]);

    $test = $query->fetch();

    if (!$test) {
        Testing::fail($db, "Тест не найден", 404);
    }

    $questions = Testing::questions(
        $db,
        $attempt["test_id"]
    );

    // Защита от повторного завершения теста
    if ($attempt["status"] !== "in_progress") {

        if ($method === "PUT") {

            Testing::fail(
                $db,
                "Нельзя изменить завершённый тест",
                409
            );
        }

        $result = Testing::result(
            $db,
            $attemptId,
            $test,
            $questions
        );

        $db->commit();

        Response::success(
            "Результат тестирования получен",
            $result
        );
    }

    // Проверяем доступ к активной попытке
    if (!in_array($courseStatus, [
        "published", "hidden"
    ], true) 
         || $enrollmentStatus !== "active" ||
        $test["status"] !== "published") {

        Testing::fail(
            $db,
            "Тестирование недоступно",
            403
        );
    }

    // Проверяем серверный таймер
    if (Testing::expired($db, $attemptId)) {

        Testing::finish(
            $db,
            $attempt,
            $questions,
            $courseId,
            true
        );

        $result = Testing::result(
            $db,
            $attemptId,
            $test,
            $questions
        );

        $db->commit();

        Response::success(
            "Время тестирования истекло",
            $result
        );
    }

    // Получение текущего состояния теста
    if ($method === "GET") {

        $result = Testing::result(
            $db,
            $attemptId,
            $test,
            $questions
        );

        $db->commit();

        Response::success(
            "Данные тестирования получены",
            $result
        );
    }

    // Получаем ответы студента
    $raw = file_get_contents("php://input");

    $data = trim($raw) === ""
        ? []
        : json_decode($raw, true);

    if (!is_array($data)) {
        Testing::fail($db, "Некорректный JSON");
    }

    if ($method === "PUT" &&
        !isset($data["answers"])) {

        Testing::fail(
            $db,
            "Не переданы ответы"
        );
    }

    $answers = Testing::validateAnswers(
        $db,
        $data["answers"] ?? [],
        $questions
    );

    // Повторная проверка времени перед сохранением
    if (Testing::expired($db, $attemptId)) {

        Testing::finish(
            $db,
            $attempt,
            $questions,
            $courseId,
            true
        );

        $result = Testing::result(
            $db,
            $attemptId,
            $test,
            $questions
        );

        $db->commit();

        Response::success(
            "Время тестирования истекло",
            $result
        );
    }

    // Сохраняем выбранные варианты
    Testing::save(
        $db,
        $attemptId,
        $answers
    );

    // Промежуточное сохранение
    if ($method === "PUT") {

        $db->commit();

        Response::success(
            "Ответы успешно сохранены",
            [
                "attempt_id" => $attemptId,
                "saved_answers" => count($answers)
            ]
        );
    }

    // Завершение тестирования
    Testing::finish(
        $db,
        $attempt,
        $questions,
        $courseId
    );

    $result = Testing::result(
        $db,
        $attemptId,
        $test,
        $questions
    );

    $db->commit();

    Response::success(
        "Тестирование завершено",
        $result
    );

} catch (Throwable $e) {

    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    Response::error(
        "Ошибка при обработке тестирования",
        500
    );
}
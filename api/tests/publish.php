<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../helpers/test_editor.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "PUT") {
    header("Allow: PUT");
    Response::error("Метод не поддерживается", 405);
}

$sectionId = filter_var(
    $_GET["section_id"] ?? null,
    FILTER_VALIDATE_INT
);

$testId = filter_var(
    $_GET["test_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$sectionId   || $sectionId < 1 
     || !$testId   || $testId < 1) {

    Response::error("Некорректные ID", 400);
}

try {
    $database = new Database();
    $connection = $database->connect();

    $user = Auth::requireRole(
        $connection,
        ["teacher", "admin"]
    );

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    $status = $data["status"] ?? "";

    if (!is_array($data) 
         || !in_array($status, [
            "draft",
            "published"
        ], true)) {

        Response::error(
            "Некорректный статус теста",
            400
        );
    }

    $connection->beginTransaction();

    $section = TestEditor::section(
        $connection,
        $sectionId,
        $user,
        true
    );

    $test = TestEditor::test(
        $connection,
        $sectionId,
        $testId,
        true
    );

    // Повторная установка статуса
    if ($test["status"] === $status) {

        $connection->commit();

        Response::success(
            "Тест уже имеет указанный статус",
            [
                "id" => $testId,
                "status" => $status
            ]
        );
    }

    // Проверяем историю тестирования
    TestEditor::requireNoAttempts(
        $connection,
        $testId
    );

    // Защищаем результаты завершённых курсов
    $query = $connection->prepare(
        "SELECT COUNT(*)
        FROM enrollments
        WHERE course_id = ?
        AND status = 'completed'"
    );

    $query->execute([
        $section["course_id"]
    ]);

    if ((int) $query->fetchColumn() > 0) {

        TestEditor::fail(
            $connection,
            "Нельзя менять обязательные тесты завершённого курса",
            409
        );
    }

    // Проверка перед публикацией
    if ($status === "published") {

        $query = $connection->prepare(
            "SELECT
                questions.id,
                questions.question_type,
                questions.points,

                COUNT(question_options.id)
                    AS options_count,

                SUM(
                    CASE
                    WHEN question_options.is_correct = 1
                    THEN 1 ELSE 0 END
                ) AS correct_count

            FROM questions

            LEFT JOIN question_options
                ON question_options.question_id =
                   questions.id

            WHERE questions.test_id = ?

            GROUP BY
                questions.id,
                questions.question_type,
                questions.points"
        );

        $query->execute([$testId]);

        $questions = $query->fetchAll();

        if (count($questions) === 0) {

            TestEditor::fail(
                $connection,
                "Нельзя опубликовать тест без вопросов",
                409
            );
        }

        foreach ($questions as $question) {

            $optionsCount =
                (int) $question["options_count"];

            $correctCount =
                (int) $question["correct_count"];

            if ($optionsCount < 2 ||
                (int) $question["points"] < 1) {

                TestEditor::fail(
                    $connection,
                    "Тест содержит некорректные вопросы",
                    409
                );
            }

            if ($question["question_type"] === "single" &&
                $correctCount !== 1) {

                TestEditor::fail(
                    $connection,
                    "Неверные настройки одиночного выбора",
                    409
                );
            }

            if ($question["question_type"] === "multiple" &&
                $correctCount < 2) {

                TestEditor::fail(
                    $connection,
                    "Неверные настройки множественного выбора",
                    409
                );
            }
        }

        $query = $connection->prepare(
            "UPDATE tests
            SET status = 'published',
                published_at = COALESCE(
                    published_at,
                    CURRENT_TIMESTAMP
                )
            WHERE id = ?"
        );

    } else {

        $query = $connection->prepare(
            "UPDATE tests
            SET status = 'draft'
            WHERE id = ?"
        );
    }

    $query->execute([$testId]);

    $connection->commit();

    Response::success(
        $status === "published"
            ? "Тест успешно опубликован"
            : "Тест возвращён в черновик",
        [
            "id" => $testId,
            "status" => $status
        ]
    );

} catch (PDOException $e) {

    if (isset($connection) &&
        $connection->inTransaction()) {
        $connection->rollBack();
    }

    Response::error(
        "Ошибка при изменении статуса теста",
        500
    );
}
<?php

require_once __DIR__ . "/response.php";
require_once __DIR__ . "/progress.php";
require_once __DIR__ . "/audit.php";

class Testing
{
    public static function fail(
        $db, $message, $status = 400
    ) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        Response::error($message, $status);
    }

    // Получаем вопросы и варианты ответов
    public static function questions($db, $testId)
    {
        $query = $db->prepare(
            "SELECT *
            FROM questions
            WHERE test_id = ?
            ORDER BY sort_order"
        );

        $query->execute([$testId]);

        $questions = [];

        $optionQuery = $db->prepare(
            "SELECT *
            FROM question_options
            WHERE question_id = ?
            ORDER BY sort_order"
        );

        foreach ($query->fetchAll() as $question) {

            $id = (int) $question["id"];

            $optionQuery->execute([$id]);

            $question["options"] = [];

            foreach ($optionQuery->fetchAll() as $option) {

                $optionId = (int) $option["id"];

                $question["options"][$optionId] = $option;
            }

            $questions[$id] = $question;
        }

        return $questions;
    }

    // Получаем сохранённые ответы студента
    public static function answers($db, $attemptId)
    {
        $query = $db->prepare(
            "SELECT *
            FROM attempt_answers
            WHERE attempt_id = ?"
        );

        $query->execute([$attemptId]);

        $answers = [];

        foreach ($query->fetchAll() as $answer) {

            $answers[(int) $answer["question_id"]] =
                $answer;
        }

        return $answers;
    }

    // Проверяем истечение времени
    public static function expired($db, $attemptId)
    {
        $query = $db->prepare(
            "SELECT expires_at <= CURRENT_TIMESTAMP
            FROM test_attempts
            WHERE id = ?"
        );

        $query->execute([$attemptId]);

        return (bool) $query->fetchColumn();
    }

    // Проверяем полученные ответы
    public static function validateAnswers(
        $db, $answers, $questions
    ) {
        if (!is_array($answers) 
             || array_values($answers) !== $answers) {

            self::fail(
                $db,
                "Некорректный список ответов"
            );
        }

        $validated = [];

        foreach ($answers as $answer) {

            $questionId = $answer["question_id"] ?? null;
            $selected = $answer["selected_options"] ?? null;

            if (!is_int($questionId) 
                 || !isset($questions[$questionId]) 
                 || isset($validated[$questionId]) 
                 || !is_array($selected) 
                 || array_values($selected) !== $selected) {

                self::fail($db, "Некорректный ответ");
            }

            $question = $questions[$questionId];

            if ($question["question_type"] === "single" &&
                count($selected) > 1) {

                self::fail(
                    $db,
                    "Разрешён только один вариант ответа"
                );
            }

            foreach ($selected as $optionId) {

                if (!is_int($optionId) 
                     || !isset($question["options"][$optionId])) {

                    self::fail(
                        $db,
                        "Вариант не относится к вопросу"
                    );
                }
            }

            if (count($selected) !==
                count(array_unique($selected))) {

                self::fail(
                    $db,
                    "Варианты ответа не должны повторяться"
                );
            }

            sort($selected, SORT_NUMERIC);

            $validated[$questionId] = $selected;
        }

        return $validated;
    }

    // Сохраняем ответы без начисления баллов
    public static function save(
        $db, $attemptId, $answers
    ) {
        $query = $db->prepare(
            "INSERT INTO attempt_answers
            (
                attempt_id,
                question_id,
                selected_options
            )
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE
                selected_options = VALUES(selected_options),
                answered_at = CURRENT_TIMESTAMP"
        );

        foreach ($answers as $questionId => $selected) {

            $query->execute([
                $attemptId,
                $questionId,
                json_encode($selected)
            ]);
        }
    }

    // Автоматическая проверка теста
    public static function finish(
        $db, $attempt, $questions, $courseId,
        $expired = false
    ) {
        if ($attempt["status"] !== "in_progress") {
            return;
        }

        $answers = self::answers(
            $db, $attempt["id"]
        );

        $earnedPoints = 0;
        $maxPoints = (int) $attempt["max_points"];

        $query = $db->prepare(
            "INSERT INTO attempt_answers
            (
                attempt_id,
                question_id,
                selected_options,
                is_correct,
                earned_points
            )
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                is_correct = VALUES(is_correct),
                earned_points = VALUES(earned_points)"
        );

        foreach ($questions as $questionId => $question) {

            $selected = isset($answers[$questionId])
                ? json_decode(
                    $answers[$questionId]["selected_options"],
                    true
                )
                : [];

            $correct = [];

            foreach ($question["options"] as $optionId => $option) {

                if ((int) $option["is_correct"] === 1) {
                    $correct[] = $optionId;
                }
            }

            sort($selected, SORT_NUMERIC);
            sort($correct, SORT_NUMERIC);

            $isCorrect = $selected === $correct;

            $points = $isCorrect
                ? (int) $question["points"]
                : 0;

            $earnedPoints += $points;

            $query->execute([
                $attempt["id"],
                $questionId,
                json_encode($selected),
                (int) $isCorrect,
                $points
            ]);
        }

        // Рассчитываем процент правильных ответов
        $percent = $maxPoints > 0
            ? round($earnedPoints / $maxPoints * 100, 2)
            : 0;

        $isPassed = !$expired &&
            $maxPoints > 0 &&
            $earnedPoints * 100 >=
            (int) $attempt["passing_score"] * $maxPoints;

        $status = $expired
            ? "expired"
            : "completed";

        // Сохраняем результат тестирования
        $query = $db->prepare(
            "UPDATE test_attempts
            SET
                earned_points = ?,
                score_percent = ?,
                is_passed = ?,
                status = ?,
                finished_at = CASE
                    WHEN ? = 'expired' THEN expires_at
                    ELSE CURRENT_TIMESTAMP
                END
            WHERE id = ?
            AND status = 'in_progress'"
        );

        $query->execute([
            $earnedPoints,
            $percent,
            (int) $isPassed,
            $status,
            $status,
            $attempt["id"]
        ]);

        // Получаем студента, прошедшего тест
        $query = $db->prepare(
            "SELECT student_id
            FROM enrollments
            WHERE id = ?"
        );

        $query->execute([
            $attempt["enrollment_id"]
        ]);

        $studentId = (int) $query->fetchColumn();

        // Записываем результат в журнал действий
        Audit::write(
            $db,
            $studentId,
            $expired ? "test_expired" : "test_complete",
            "test_attempt",
            (int) $attempt["id"],

            $expired
                ? "Время тестирования истекло"
                : "Студент завершил тестирование",

            null,[
                "test_id" => (int) $attempt["test_id"],
                "course_id" => $courseId,
                "earned_points" => $earnedPoints,
                "max_points" => $maxPoints,
                "score_percent" => $percent,
                "is_passed" => $isPassed
            ],

            $expired ? "warning" : "success",

            "student"
        );

        // Проверяем завершение курса
        if ($isPassed) {

            LearningProgress::checkCompletion(
                $db,
                $attempt["enrollment_id"],
                $courseId
            );
        }
    }

    // Формируем безопасный ответ для студента
    public static function result(
        $db, $attemptId, $test, $questions
    ) {
        $query = $db->prepare(
            "SELECT *,
                GREATEST(
                    0,
                    TIMESTAMPDIFF(
                        SECOND,
                        CURRENT_TIMESTAMP,
                        expires_at
                    )
                ) AS remaining_seconds
            FROM test_attempts
            WHERE id = ?"
        );

        $query->execute([$attemptId]);

        $attempt = $query->fetch();

        $answers = self::answers($db, $attemptId);

        $questionOrder = json_decode(
            $attempt["question_order"], true
        );

        $optionOrder = json_decode(
            $attempt["option_order"], true
        );

        $finished =
            $attempt["status"] !== "in_progress";

        $showCorrect = $finished &&
            (bool) $test["show_correct_answers"];

        $resultQuestions = [];

        foreach ($questionOrder as $questionId) {

            $question = $questions[$questionId];

            $answer = $answers[$questionId] ?? null;

            $item = [
                "id" => $questionId,
                "question_text" => $question["question_text"],
                "question_type" => $question["question_type"],
                "points" => (int) $question["points"],

                "selected_options" => $answer
                    ? json_decode(
                        $answer["selected_options"], true
                    )
                    : [],

                "options" => []
            ];

            foreach ($optionOrder[$questionId] as $optionId) {

                $option = $question["options"][$optionId];

                $optionData = [
                    "id" => $optionId,
                    "option_text" => $option["option_text"]
                ];

                if ($showCorrect) {

                    $optionData["is_correct"] =
                        (bool) $option["is_correct"];
                }

                $item["options"][] = $optionData;
            }

            if ($showCorrect) {

                $item["explanation"] =
                    $question["explanation"];

                $item["is_correct"] =
                    (bool) ($answer["is_correct"] ?? false);

                $item["earned_points"] =
                    (int) ($answer["earned_points"] ?? 0);
            }

            $resultQuestions[] = $item;
        }

        return [
            "attempt_id" => (int) $attempt["id"],

            "test_id" => (int) $attempt["test_id"],

            "title" => $test["title"],

            "attempt_number" =>
                (int) $attempt["attempt_number"],

            "started_at" => $attempt["started_at"],

            "expires_at" => $attempt["expires_at"],

            "finished_at" => $attempt["finished_at"],

            "remaining_seconds" => $finished
                ? 0
                : (int) $attempt["remaining_seconds"],

            "status" => $attempt["status"],

            "max_points" => (int) $attempt["max_points"],

            "passing_score" =>
                (int) $attempt["passing_score"],

            "earned_points" => $finished
                ? (int) $attempt["earned_points"]
                : null,

            "score_percent" => $finished
                ? (float) $attempt["score_percent"]
                : null,

            "is_passed" => $finished
                ? (bool) $attempt["is_passed"]
                : null,

            "questions" => $resultQuestions
        ];
    }
}
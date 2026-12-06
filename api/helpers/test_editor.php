<?php

require_once __DIR__ . "/response.php";

class TestEditor
{
    public static function fail(
        $connection,
        $message,
        $status = 400
    ) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }

        Response::error($message, $status);
    }

    public static function section(
        $connection,
        $sectionId,
        $user,
        $write = false
    ) {
        $sql = "SELECT
                    sections.id,
                    sections.course_id,
                    courses.teacher_id,
                    courses.status AS course_status
                FROM sections
                INNER JOIN courses
                    ON sections.course_id = courses.id
                WHERE sections.id = ?";

        if ($write) {
            $sql .= " FOR UPDATE";
        }

        $query = $connection->prepare($sql);
        $query->execute([$sectionId]);

        $section = $query->fetch();

        if (!$section) {
            self::fail(
                $connection,
                "Раздел не найден",
                404
            );
        }

        if ($user["role"] !== "admin" &&
            (int) $section["teacher_id"] !==
            (int) $user["id"]) {

            self::fail(
                $connection,
                "Недостаточно прав доступа",
                403
            );
        }

        if ($write &&
            $section["course_status"] === "archived") {

            self::fail(
                $connection,
                "Курс находится в архиве",
                409
            );
        }

        return $section;
    }

    public static function test(
        $connection,
        $sectionId,
        $testId,
        $write = false
    ) {
        $sql = "SELECT * FROM tests
                WHERE id = ?
                AND section_id = ?";

        if ($write) {
            $sql .= " FOR UPDATE";
        }

        $query = $connection->prepare($sql);
        $query->execute([$testId, $sectionId]);

        $test = $query->fetch();

        if (!$test) {
            self::fail(
                $connection,
                "Тест не найден",
                404
            );
        }

        return $test;
    }

    public static function requireNoAttempts(
        $connection,
        $testId
    ) {
        $query = $connection->prepare(
            "SELECT COUNT(*)
            FROM test_attempts
            WHERE test_id = ?"
        );

        $query->execute([$testId]);

        if ((int) $query->fetchColumn() > 0) {
            self::fail(
                $connection,
                "Тест уже имеет историю прохождения",
                409
            );
        }
    }

    public static function requireDraft(
        $connection,
        $test
    ) {
        if ($test["status"] !== "draft") {
            self::fail(
                $connection,
                "Редактировать можно только черновики",
                409
            );
        }

        self::requireNoAttempts(
            $connection,
            $test["id"]
        );
    }
}
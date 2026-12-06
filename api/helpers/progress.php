<?php

class LearningProgress
{
    public static function checkCompletion(
        $connection,
        $enrollmentId,
        $courseId
    ) {
        // Количество опубликованных уроков
        $query = $connection->prepare(
            "SELECT COUNT(*)
            FROM lessons
            INNER JOIN sections
                ON lessons.section_id = sections.id
            WHERE sections.course_id = ?
            AND lessons.status = 'published'"
        );

        $query->execute([$courseId]);

        $totalLessons = (int) $query->fetchColumn();

        // Количество завершённых уроков
        $query = $connection->prepare(
            "SELECT COUNT(*)
            FROM lesson_progress
            INNER JOIN lessons
                ON lesson_progress.lesson_id = lessons.id
            INNER JOIN sections
                ON lessons.section_id = sections.id
            WHERE lesson_progress.enrollment_id = ?
            AND sections.course_id = ?
            AND lesson_progress.status = 'completed'
            AND lessons.status = 'published'"
        );

        $query->execute([
            $enrollmentId,
            $courseId
        ]);

        $completedLessons = (int) $query->fetchColumn();

        // Проверяем наличие непройденных тестов
        $query = $connection->prepare(
            "SELECT COUNT(*)
            FROM tests
            INNER JOIN sections
                ON tests.section_id = sections.id
            WHERE sections.course_id = ?
            AND tests.status = 'published'
            AND NOT EXISTS (
                SELECT 1
                FROM test_attempts
                WHERE test_attempts.test_id = tests.id
                AND test_attempts.enrollment_id = ?
                AND test_attempts.is_passed = 1
                AND test_attempts.status = 'completed'
            )"
        );

        $query->execute([
            $courseId,
            $enrollmentId
        ]);

        $remainingTests = (int) $query->fetchColumn();

        $isCompleted =
            $totalLessons > 0 &&
            $completedLessons === $totalLessons &&
            $remainingTests === 0;

        if ($isCompleted) {

            $query = $connection->prepare(
                "UPDATE enrollments
                SET status = 'completed',
                    completed_at = COALESCE(
                        completed_at,
                        CURRENT_TIMESTAMP
                    )
                WHERE id = ?
                AND course_id = ?
                AND status = 'active'"
            );

            $query->execute([
                $enrollmentId,
                $courseId
            ]);
        }

        return [
            "total_lessons" => $totalLessons,
            "completed_lessons" => $completedLessons,
            "remaining_tests" => $remainingTests,
            "progress_percent" => $totalLessons > 0
                ? (int) round(
                    $completedLessons / $totalLessons * 100
                )
                : 0,
            "course_completed" => $isCompleted
        ];
    }
}
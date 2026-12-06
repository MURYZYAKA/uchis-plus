<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../helpers/response.php";
require_once __DIR__ . "/../middleware/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    Response::error("Метод не поддерживается", 405);
}

try {
    $db = (new Database())->connect();

    Auth::requireRole($db, ["admin"]);

    // Статистика пользователей
    $query = $db->query(
        "SELECT
            COUNT(*) AS total_users,

            COALESCE(SUM(
                users.status = 'active'
            ), 0) AS active_users,

            COALESCE(SUM(
                users.status = 'blocked'
            ), 0) AS blocked_users,

            COALESCE(SUM(
                roles.name = 'student'
            ), 0) AS students,

            COALESCE(SUM(
                roles.name = 'teacher'
            ), 0) AS teachers,

            COALESCE(SUM(
                roles.name = 'admin'
            ), 0) AS admins

        FROM users

        INNER JOIN roles
            ON users.role_id = roles.id"
    );

    $users = $query->fetch();

    // Статистика курсов
    $query = $db->query(
        "SELECT
            COUNT(*) AS total_courses,

            COALESCE(SUM(
                status = 'draft'
            ), 0) AS draft_courses,

            COALESCE(SUM(
                status = 'published'
            ), 0) AS published_courses,

            COALESCE(SUM(
                status = 'hidden'
            ), 0) AS hidden_courses,

            COALESCE(SUM(
                status = 'archived'
            ), 0) AS archived_courses

        FROM courses"
    );

    $courses = $query->fetch();

    // Статистика учебных материалов
    $query = $db->query(
        "SELECT
            (SELECT COUNT(*) FROM sections)
                AS total_sections,

            (SELECT COUNT(*) FROM lessons)
                AS total_lessons,

            (SELECT COUNT(*) FROM lessons
                WHERE status = 'published')
                AS published_lessons,

            (SELECT COUNT(*) FROM tests)
                AS total_tests,

            (SELECT COUNT(*) FROM tests
                WHERE status = 'published')
                AS published_tests,

            (SELECT COUNT(*) FROM questions)
                AS total_questions"
    );

    $materials = $query->fetch();

    // Статистика записей на курсы
    $query = $db->query(
        "SELECT
            COUNT(*) AS total_enrollments,

            COALESCE(SUM(
                status = 'active'
            ), 0) AS active_enrollments,

            COALESCE(SUM(
                status = 'completed'
            ), 0) AS completed_enrollments,

            COALESCE(SUM(
                status = 'cancelled'
            ), 0) AS cancelled_enrollments

        FROM enrollments"
    );

    $enrollments = $query->fetch();

    // Статистика тестирования
    $query = $db->query(
        "SELECT
            COUNT(*) AS total_attempts,

            COALESCE(SUM(
                status = 'completed'
            ), 0) AS completed_attempts,

            COALESCE(SUM(
                status = 'expired'
                OR (
                    status = 'in_progress'
                    AND expires_at <= CURRENT_TIMESTAMP
                )
            ), 0) AS expired_attempts,

            COALESCE(SUM(
                status = 'in_progress'
                AND expires_at > CURRENT_TIMESTAMP
            ), 0) AS active_attempts,

            COALESCE(SUM(
                status = 'completed'
                AND is_passed = 1
            ), 0) AS passed_attempts,

            COALESCE(SUM(
                status = 'completed'
                AND is_passed = 0
            ), 0) AS failed_attempts,

            COALESCE(AVG(
                CASE
                    WHEN status = 'completed'
                    THEN score_percent
                    ELSE NULL
                END
            ), 0) AS average_score

        FROM test_attempts"
    );

    $testing = $query->fetch();

    // Преобразуем числовые значения
    $users = array_map("intval", $users);
    $courses = array_map("intval", $courses);
    $materials = array_map("intval", $materials);
    $enrollments = array_map("intval", $enrollments);

    foreach ($testing as $key => $value) {

        $testing[$key] = $key === "average_score"
            ? round((float) $value, 2)
            : (int) $value;
    }

    // Процент завершения обучения
    $relevantEnrollments =
        $enrollments["active_enrollments"] +
        $enrollments["completed_enrollments"];

    $enrollments["completion_percent"] =
        $relevantEnrollments > 0
            ? round(
                $enrollments["completed_enrollments"] /
                $relevantEnrollments * 100,
                2
            )
            : 0;

    // Процент успешных попыток
    $finishedAttempts =
        $testing["completed_attempts"] +
        $testing["expired_attempts"];

    $testing["success_percent"] =
        $finishedAttempts > 0
            ? round(
                $testing["passed_attempts"] /
                $finishedAttempts * 100,
                2
            )
            : 0;

    // Последние зарегистрированные пользователи
    $query = $db->query(
        "SELECT
            users.id,
            users.fullname,
            users.email,
            users.status,
            users.created_at,
            roles.name AS role

        FROM users

        INNER JOIN roles
            ON users.role_id = roles.id

        ORDER BY users.created_at DESC,
                 users.id DESC

        LIMIT 5"
    );

    $recentUsers = $query->fetchAll();

    // Последние созданные курсы
    $query = $db->query(
        "SELECT
            courses.id,
            courses.title,
            courses.status,
            courses.created_at,
            users.fullname AS teacher

        FROM courses

        INNER JOIN users
            ON courses.teacher_id = users.id

        ORDER BY courses.created_at DESC,
                 courses.id DESC

        LIMIT 5"
    );

    $recentCourses = $query->fetchAll();

    // Формируем итоговый ответ
    Response::success(
        "Статистика платформы получена",
        [
            "users" => $users,
            "courses" => $courses,
            "materials" => $materials,
            "enrollments" => $enrollments,
            "testing" => $testing,
            "recent_users" => $recentUsers,
            "recent_courses" => $recentCourses
        ]
    );

} catch (Throwable $e) {

    Response::error(
        "Ошибка при получении статистики платформы",
        500
    );
}
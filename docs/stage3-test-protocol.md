# Учись+ — протокол автоматизированного тестирования, этап 3

Дата запуска (UTC): 2026-12-12T18:21:34.666Z. Node.js: v26.15.0.

Источник: [фактический отчёт](stage3-test-results.json), созданный командой `node tools/test-stage3.cjs`.

Область проверки: синтаксис JS, исходные JSON, подключения HTML, бизнес-логика на временной копии данных с имитацией localStorage и fetch. Браузер, PHP и MySQL этим скриптом не тестируются.

| Группа | Всего | Пройдено | Ошибок |
|---|---:|---:|---:|
| Синтаксис JavaScript | 20 | 20 | 0 |
| JSON | 12 | 12 | 0 |
| Подключение HTML | 16 | 16 | 0 |
| Бизнес-логика и прочие проверки | 57 | 57 | 0 |
| **Итого** | **105** | **105** | **0** |

Итог: все автоматизированные проверки пройдены.

## Подробные результаты

| № | Проверка | Результат | Ошибка |
|---:|---|---|---|
| 1 | JS syntax: js\app.js | PASS |  |
| 2 | JS syntax: js\core\config.js | PASS |  |
| 3 | JS syntax: js\core\notifications.js | PASS |  |
| 4 | JS syntax: js\core\storage.js | PASS |  |
| 5 | JS syntax: js\core\utils.js | PASS |  |
| 6 | JS syntax: js\core\validation.js | PASS |  |
| 7 | JS syntax: js\pages\admin.js | PASS |  |
| 8 | JS syntax: js\pages\auth.js | PASS |  |
| 9 | JS syntax: js\pages\catalog.js | PASS |  |
| 10 | JS syntax: js\pages\learning.js | PASS |  |
| 11 | JS syntax: js\pages\student.js | PASS |  |
| 12 | JS syntax: js\pages\teacher.js | PASS |  |
| 13 | JS syntax: js\services\admin-service.js | PASS |  |
| 14 | JS syntax: js\services\auth-service.js | PASS |  |
| 15 | JS syntax: js\services\course-service.js | PASS |  |
| 16 | JS syntax: js\services\mock-api.js | PASS |  |
| 17 | JS syntax: js\services\progress-service.js | PASS |  |
| 18 | JS syntax: js\services\student-service.js | PASS |  |
| 19 | JS syntax: js\services\teacher-service.js | PASS |  |
| 20 | JS syntax: js\services\test-service.js | PASS |  |
| 21 | JSON: users | PASS |  |
| 22 | JSON: roles | PASS |  |
| 23 | JSON: categories | PASS |  |
| 24 | JSON: courses | PASS |  |
| 25 | JSON: sections | PASS |  |
| 26 | JSON: lessons | PASS |  |
| 27 | JSON: enrollments | PASS |  |
| 28 | JSON: progress | PASS |  |
| 29 | JSON: tests | PASS |  |
| 30 | JSON: questions | PASS |  |
| 31 | JSON: attempts | PASS |  |
| 32 | JSON: logs | PASS |  |
| 33 | HTML connection: index.html | PASS |  |
| 34 | HTML connection: pages/admin-courses.html | PASS |  |
| 35 | HTML connection: pages/admin.html | PASS |  |
| 36 | HTML connection: pages/course-editor.html | PASS |  |
| 37 | HTML connection: pages/course.html | PASS |  |
| 38 | HTML connection: pages/lesson.html | PASS |  |
| 39 | HTML connection: pages/login.html | PASS |  |
| 40 | HTML connection: pages/logs.html | PASS |  |
| 41 | HTML connection: pages/register.html | PASS |  |
| 42 | HTML connection: pages/reports.html | PASS |  |
| 43 | HTML connection: pages/results.html | PASS |  |
| 44 | HTML connection: pages/roles.html | PASS |  |
| 45 | HTML connection: pages/student.html | PASS |  |
| 46 | HTML connection: pages/teacher.html | PASS |  |
| 47 | HTML connection: pages/test-editor.html | PASS |  |
| 48 | HTML connection: pages/test.html | PASS |  |
| 49 | Load 12 collections | PASS |  |
| 50 | Email validation | PASS |  |
| 51 | Password confirmation | PASS |  |
| 52 | HTML escaping | PASS |  |
| 53 | Catalog contains published courses only | PASS |  |
| 54 | Catalog search SQL | PASS |  |
| 55 | Category filter | PASS |  |
| 56 | Level filter | PASS |  |
| 57 | Empty search | PASS |  |
| 58 | Sort duration | PASS |  |
| 59 | Reject wrong password | PASS |  |
| 60 | Blocked account | PASS |  |
| 61 | Student login and session | PASS |  |
| 62 | Student cannot access admin | PASS |  |
| 63 | Student cannot access editor | PASS |  |
| 64 | Student statistics | PASS |  |
| 65 | Locked lesson | PASS |  |
| 66 | Logout | PASS |  |
| 67 | Register student | PASS |  |
| 68 | Duplicate registration | PASS |  |
| 69 | Registered user login | PASS |  |
| 70 | Teacher login | PASS |  |
| 71 | Create draft course | PASS |  |
| 72 | Draft not public | PASS |  |
| 73 | Reject empty course publication | PASS |  |
| 74 | Create section | PASS |  |
| 75 | Create lesson | PASS |  |
| 76 | Create test | PASS |  |
| 77 | Reject test without questions | PASS |  |
| 78 | Save single and multiple questions | PASS |  |
| 79 | Publish test and course | PASS |  |
| 80 | Teacher report | PASS |  |
| 81 | Enroll student | PASS |  |
| 82 | Duplicate enrollment rejected | PASS |  |
| 83 | Test locked before lesson | PASS |  |
| 84 | Complete lesson | PASS |  |
| 85 | Start and resume attempt | PASS |  |
| 86 | Reject invalid option | PASS |  |
| 87 | Save and restore answer | PASS |  |
| 88 | Score 50 percent and fail | PASS |  |
| 89 | Reject editing finished attempt | PASS |  |
| 90 | Expired attempt cannot pass | PASS |  |
| 91 | Retake and score 100 percent | PASS |  |
| 92 | Course completed | PASS |  |
| 93 | Attempt history | PASS |  |
| 94 | Other student cannot see attempt | PASS |  |
| 95 | Protect enrolled course structure | PASS |  |
| 96 | Admin login | PASS |  |
| 97 | Dashboard | PASS |  |
| 98 | Search user | PASS |  |
| 99 | Change role | PASS |  |
| 100 | Unblock and block | PASS |  |
| 101 | Protect last administrator | PASS |  |
| 102 | Student report 100 percent | PASS |  |
| 103 | Audit log | PASS |  |
| 104 | Hide course from catalog | PASS |  |
| 105 | Archive course | PASS |  |

## Ручные проверки

См. [чек-лист браузера](stage3-browser-checklist.md). Автоматические проверки не подтверждают полное прохождение ручных сценариев и безопасность реальной системы.

export const CONFIG = Object.freeze({
    APP_NAME: "Учись+",
    VERSION: "0.3.0",

    MODE: "mock",

    API_URL: "/education-platform/api/",

    DATA_URL: new URL("../../data/", import.meta.url).href,

    STORAGE_KEY: "uchis_plus_database_v1",

    SESSION_KEY: "uchis_plus_session_v1",

    ROLES: {
        STUDENT: "student",
        TEACHER: "teacher",
        ADMIN: "admin"
    },

    COLLECTIONS: [
        "users",
        "roles",
        "categories",
        "courses",
        "sections",
        "lessons",
        "enrollments",
        "progress",
        "tests",
        "questions",
        "attempts",
        "logs"
    ]
});
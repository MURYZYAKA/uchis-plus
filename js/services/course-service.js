import { MockAPI } from "./mock-api.js";
import { Utils } from "../core/utils.js";

export const CourseService = {
    async getCategories() { return MockAPI.getAll("categories"); },
    async getPublished(filters = {}) {
        const database = await MockAPI.init();
        let courses = database.courses
            .filter(course => course.status === "published")
            .map(course => {
                const teacher = database.users.find(user => user.id === course.teacher_id);
                const category = database.categories.find(item => item.id === course.category_id);
                const sectionIds = database.sections.filter(item => item.course_id === course.id).map(item => item.id);
                const lessons = database.lessons.filter(lesson => sectionIds.includes(lesson.section_id) && lesson.status === "published");
                return {
                    ...course,
                    teacher_name: teacher?.fullname || "—",
                    category_name: category?.name || "—",
                    lessons_count: lessons.length,
                    duration: lessons.reduce((sum, lesson) => sum + Number(lesson.duration), 0)
                };
            });
        if (filters.search) {
            const search = Utils.normalize(filters.search);
            courses = courses.filter(course => Utils.normalize(course.title).includes(search) || Utils.normalize(course.description).includes(search) || Utils.normalize(course.teacher_name).includes(search));
        }
        if (filters.category_id && filters.category_id !== "all") {
            courses = courses.filter(course => course.category_id === Number(filters.category_id));
        }
        if (filters.level && filters.level !== "all") {
            courses = courses.filter(course => course.level === filters.level);
        }
        switch (filters.sort) {
            case "title": courses.sort((a, b) => a.title.localeCompare(b.title, "ru")); break;
            case "oldest": courses.sort((a, b) => a.created_at.localeCompare(b.created_at)); break;
            case "duration": courses.sort((a, b) => a.duration - b.duration); break;
            default: courses.sort((a, b) => b.created_at.localeCompare(a.created_at));
        }
        return courses;
    },
    async getById(id) {
        const courses = await this.getPublished();
        return courses.find(course => course.id === Number(id)) || null;
    },
    async getProgram(courseId) {
        const database = await MockAPI.init();
        const course = await this.getById(courseId);
        if (!course) throw new Error("Курс не найден");
        return database.sections
            .filter(section => section.course_id === course.id)
            .sort((a, b) => a.sort_order - b.sort_order)
            .map(section => ({
                ...section,
                lessons: database.lessons
                    .filter(lesson => lesson.section_id === section.id && lesson.status === "published")
                    .sort((a, b) => a.sort_order - b.sort_order)
                    .map(({content, practical_task, material_url, ...lesson}) => lesson),
                tests: database.tests.filter(test => test.section_id === section.id && test.status === "published")
            }));
    }
};

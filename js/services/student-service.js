import { MockAPI } from './mock-api.js';
import { AuthService } from './auth-service.js';
import { Utils } from '../core/utils.js';

export function summarizeStudent(db, studentId) {
    const records = db.enrollments.filter(e => e.student_id === studentId && ['active','completed'].includes(e.status));
    const courses = records.flatMap(enrollment => {
        const course = db.courses.find(c => c.id === enrollment.course_id);
        if (!course) return [];
        const sections = db.sections.filter(s => s.course_id === course.id).sort((a,b) => a.sort_order-b.sort_order);
        const lessons = sections.flatMap(s => db.lessons.filter(l => l.section_id === s.id && l.status === 'published').sort((a,b) => a.sort_order-b.sort_order));
        const completed = new Set(db.progress.filter(p => p.enrollment_id === enrollment.id && p.status === 'completed').map(p => p.lesson_id));
        const completedCount = lessons.filter(l => completed.has(l.id)).length;
        const tests = db.tests.filter(t => t.status === 'published' && sections.some(s => s.id === t.section_id));
        const passed = tests.filter(t => db.attempts.some(a => a.enrollment_id === enrollment.id && a.test_id === t.id && a.status === 'completed' && a.is_passed === true)).length;
        return [{course, enrollment, completedCount, total: lessons.length, percent: lessons.length ? Math.round(completedCount / lessons.length * 100) : 0, passed, tests: tests.length, nextLesson: lessons.find(l => !completed.has(l.id)) ?? null}];
    });
    const ids = new Set(records.map(e => e.id));
    const scores = db.attempts.filter(a => ids.has(a.enrollment_id) && a.status === 'completed' && a.score_percent != null && Number.isFinite(Number(a.score_percent))).map(a => Number(a.score_percent));
    return {courses, active: records.filter(e => e.status === 'active').length, completedLessons: courses.reduce((sum,c) => sum+c.completedCount,0), average: scores.length ? Math.round(scores.reduce((sum,n) => sum+n,0)/scores.length) : null};
}
export const StudentService = {
    async getSummary() {
        const user = await AuthService.requireRole(['student']);
        return summarizeStudent(await MockAPI.init(), user.id);
    },
    async enroll(courseId) {
        const user = await AuthService.requireRole(['student']);
        const db = await MockAPI.init();
        const course = db.courses.find(c => c.id === Number(courseId) && c.status === 'published');
        if (!course) throw new Error('Курс недоступен для записи');
        const existing = db.enrollments.find(e => e.student_id === user.id && e.course_id === course.id);
        if (existing && existing.status !== 'cancelled') throw new Error('Вы уже записаны на этот курс');
        const enrollment = existing ?? {id: Utils.nextId(db.enrollments), student_id: user.id, course_id: course.id};
        Object.assign(enrollment, {status:'active', enrolled_at: Utils.now(), completed_at:null});
        if (!existing) db.enrollments.push(enrollment);
        await MockAPI.saveAll('enrollments', db.enrollments);
        try {
            const logs = await MockAPI.getAll('logs');
            logs.push({id:Utils.nextId(logs),user_id:user.id,actor_role:user.role,action:'course_enroll',entity_type:'course',entity_id:course.id,description:'Запись на курс: '+course.title,status:'success',created_at:Utils.now()});
            await MockAPI.saveAll('logs',logs);
        } catch (error) { console.warn('Не удалось сохранить событие',error); }
        return enrollment;
    }
};

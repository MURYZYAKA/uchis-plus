import { MockAPI } from './mock-api.js';
import { AuthService } from './auth-service.js';
import { Utils } from '../core/utils.js';

export function learningContext(db, userId, courseId) {
    const course = db.courses.find(c => c.id === Number(courseId));
    const enrollment = db.enrollments.find(e => e.course_id === Number(courseId) && e.student_id === userId && ['active','completed'].includes(e.status));
    if (!course || !enrollment || !['published','hidden'].includes(course.status)) throw new Error('Для обучения необходима действующая запись на доступный курс');
    const sections = db.sections.filter(s => s.course_id === course.id).sort((a,b)=>a.sort_order-b.sort_order);
    const lessons = sections.flatMap(s=>db.lessons.filter(l=>l.section_id===s.id && l.status==='published').sort((a,b)=>a.sort_order-b.sort_order));
    const completed = new Set(db.progress.filter(p=>p.enrollment_id===enrollment.id && p.status==='completed').map(p=>p.lesson_id));
    const tests = sections.flatMap(s=>db.tests.filter(t=>t.section_id===s.id && t.status==='published'));
    const passed = new Set(db.attempts.filter(a=>a.enrollment_id===enrollment.id && a.status==='completed' && a.is_passed===true).map(a=>a.test_id));
    return {course,enrollment,sections,lessons,tests,completed,passed};
}
export function lessonUnlocked(ctx, lessonId) {
    const index=ctx.lessons.findIndex(l=>l.id===Number(lessonId));
    return index>=0 && ctx.lessons.slice(0,index).every(l=>ctx.completed.has(l.id));
}
export function testUnlocked(ctx,testId) {
    const test=ctx.tests.find(t=>t.id===Number(testId));
    if(!test)return false;
    const i=ctx.sections.findIndex(s=>s.id===test.section_id);
    const ids=new Set(ctx.sections.slice(0,i+1).map(s=>s.id));
    return ctx.lessons.filter(l=>ids.has(l.section_id)).every(l=>ctx.completed.has(l.id));
}
export async function checkCompletion(userId,courseId) {
    const db=await MockAPI.init(); const ctx=learningContext(db,userId,courseId);
    if(ctx.enrollment.status==='active' && ctx.lessons.length && ctx.lessons.every(l=>ctx.completed.has(l.id)) && ctx.tests.every(t=>ctx.passed.has(t.id))) {
        ctx.enrollment.status='completed'; ctx.enrollment.completed_at=Utils.now();
        await MockAPI.saveAll('enrollments',db.enrollments);
    }
    return ctx.enrollment.status==='completed';
}
export const ProgressService={
    async getCourse(courseId){const user=await AuthService.requireRole(['student']);return learningContext(await MockAPI.init(),user.id,courseId);},
    async getLesson(lessonId){
        const user=await AuthService.requireRole(['student']);const db=await MockAPI.init();
        const lesson=db.lessons.find(l=>l.id===Number(lessonId)); const section=db.sections.find(s=>s.id===lesson?.section_id);
        if(!section)throw new Error('Урок не найден');
        const ctx=learningContext(db,user.id,section.course_id);
        if(!lessonUnlocked(ctx,lessonId))throw new Error('Урок закрыт. Завершите предыдущие уроки.');
        return {...ctx,lesson};
    },
    async mark(lessonId,action){
        if(!['start','complete'].includes(action))throw new Error('Неизвестное действие');
        const user=await AuthService.requireRole(['student']); const db=await MockAPI.init();
        const lesson=db.lessons.find(l=>l.id===Number(lessonId));const section=db.sections.find(s=>s.id===lesson?.section_id);
        if(!section)throw new Error('Урок не найден');const ctx=learningContext(db,user.id,section.course_id);
        if(!lessonUnlocked(ctx,lessonId))throw new Error('Урок закрыт');
        let record=db.progress.find(p=>p.enrollment_id===ctx.enrollment.id && p.lesson_id===lesson.id);
        if(ctx.enrollment.status==='completed' || record?.status==='completed')return {completed:true};
        if(!record){record={id:Utils.nextId(db.progress),enrollment_id:ctx.enrollment.id,lesson_id:lesson.id,status:'in_progress',started_at:Utils.now(),completed_at:null};db.progress.push(record);}
        if(action==='complete'){record.status='completed';record.completed_at=Utils.now();}
        await MockAPI.saveAll('progress',db.progress);
        if(action==='complete')await checkCompletion(user.id,ctx.course.id);
        return {completed:record.status==='completed'};
    }
};

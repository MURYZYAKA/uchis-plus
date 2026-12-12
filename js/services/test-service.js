import { MockAPI } from './mock-api.js';
import { AuthService } from './auth-service.js';
import { Utils } from '../core/utils.js';
import { learningContext,testUnlocked,checkCompletion } from './progress-service.js';

function context(db,user,testId){
    const test=db.tests.find(t=>t.id===Number(testId)); const section=db.sections.find(s=>s.id===test?.section_id);
    if(!section)throw new Error('Тест не найден');
    const ctx=learningContext(db,user.id,section.course_id);
    if(!testUnlocked(ctx,testId))throw new Error('Тест закрыт. Завершите необходимые уроки.');
    return {...ctx,test};
}
function owned(db,user,attemptId){
    const attempt=db.attempts.find(a=>a.id===Number(attemptId));
    if(!attempt || !db.enrollments.some(e=>e.id===attempt.enrollment_id && e.student_id===user.id))throw new Error('Попытка не найдена');
    return attempt;
}
const time = value=>Date.parse(String(value).replace(' ','T'));
function questions(db,attempt){
    return attempt.question_order.map(id=>{
        const q=db.questions.find(q=>q.id===id && q.test_id===attempt.test_id);
        if(!q)throw new Error('Вопросы теста были изменены');
        return {...q,options:attempt.option_order[id].map(oid=>{const o=q.options.find(o=>o.id===oid);if(!o)throw new Error('Ответы теста были изменены');return o;})};
    });
}
export function scoreAnswers(qs,answers){
    const scored=qs.map(q=>{
        const selected=answers.find(a=>a.question_id===q.id)?.selected_options??[];
        const correct=q.options.filter(o=>o.is_correct===true).map(o=>o.id);
        const unique=new Set(selected);
        const ok=unique.size===selected.length && unique.size===correct.length && correct.every(id=>unique.has(id));
        return {question_id:q.id,selected_options:[...selected],is_correct:ok,earned_points:ok?Number(q.points):0};
    });
    const earned=scored.reduce((s,a)=>s+a.earned_points,0);const max=qs.reduce((s,q)=>s+Number(q.points),0);
    return {answers:scored,earned_points:earned,max_points:max,score_percent:max?Math.round(earned/max*10000)/100:0};
}
async function finish(db,user,attempt,expired){
    if(attempt.status!=='in_progress')return attempt;
    const scored=scoreAnswers(questions(db,attempt),attempt.answers);
    Object.assign(attempt,scored,{status:expired?'expired':'completed',finished_at:Utils.now(),is_passed:!expired && scored.score_percent>=attempt.passing_score});
    await MockAPI.saveAll('attempts',db.attempts);
    const enrollment=db.enrollments.find(e=>e.id===attempt.enrollment_id);
    if(attempt.is_passed && enrollment?.status==='active')await checkCompletion(user.id,enrollment.course_id);
    const logs=await MockAPI.getAll('logs');logs.push({id:Utils.nextId(logs),user_id:user.id,actor_role:user.role,action:expired?'test_expired':'test_complete',entity_type:'attempt',entity_id:attempt.id,description:`Тест завершён: ${attempt.score_percent}%`,status:'success',created_at:Utils.now()});await MockAPI.saveAll('logs',logs);
    return attempt;
}
async function expire(db,user,a){if(a.status==='in_progress' && Date.now()>=time(a.expires_at))await finish(db,user,a,true);}
export const TestService={
    async getTest(testId){const user=await AuthService.requireRole(['student']);const db=await MockAPI.init();const ctx=context(db,user,testId);return {test:ctx.test,course:ctx.course,enrollment:ctx.enrollment,questionCount:db.questions.filter(q=>q.test_id===ctx.test.id).length};},
    async start(testId){
        const user=await AuthService.requireRole(['student']);const db=await MockAPI.init();const ctx=context(db,user,testId);
        if(ctx.enrollment.status!=='active')throw new Error('Курс уже завершён');
        const previous=db.attempts.filter(a=>a.test_id===ctx.test.id && a.enrollment_id===ctx.enrollment.id);
        for(const a of previous){await expire(db,user,a);if(a.status==='in_progress')return a.id;}
        let qs=db.questions.filter(q=>q.test_id===ctx.test.id).sort((a,b)=>a.sort_order-b.sort_order);
        if(!qs.length || qs.some(q=>!q.options?.length || !Number.isFinite(Number(q.points)) || Number(q.points)<=0 || !q.options.some(o=>o.is_correct===true)))throw new Error('В тесте нет корректных вопросов');
        if(ctx.test.shuffle_questions)qs=Utils.shuffle(qs);
        const limit=Number(ctx.test.time_limit);if(!Number.isFinite(limit)||limit<=0)throw new Error('Некорректное время теста');
        const now=Date.now();const a={id:Utils.nextId(db.attempts),enrollment_id:ctx.enrollment.id,test_id:ctx.test.id,attempt_number:Math.max(0,...previous.map(a=>a.attempt_number))+1,started_at:new Date(now).toISOString(),expires_at:new Date(now+limit*60000).toISOString(),finished_at:null,question_order:qs.map(q=>q.id),option_order:Object.fromEntries(qs.map(q=>[q.id,(ctx.test.shuffle_answers?Utils.shuffle(q.options):q.options).map(o=>o.id)])),answers:[],earned_points:0,max_points:qs.reduce((s,q)=>s+Number(q.points),0),score_percent:null,passing_score:ctx.test.passing_score,is_passed:null,status:'in_progress'};
        db.attempts.push(a);await MockAPI.saveAll('attempts',db.attempts);return a.id;
    },
    async getAttempt(id){
        const user=await AuthService.requireRole(['student']);const db=await MockAPI.init();const a=owned(db,user,id);await expire(db,user,a);
        const test=db.tests.find(t=>t.id===a.test_id);const enrollment=db.enrollments.find(e=>e.id===a.enrollment_id);
        if(a.status==='in_progress')context(db,user,a.test_id);
        const reveal=a.status!=='in_progress' && test?.show_correct_answers===true;
        const qs=questions(db,a).map(({explanation,options,...q})=>({...q,...(reveal?{explanation}:{}),options:options.map(({is_correct,...o})=>reveal?{...o,is_correct}:o)}));
        return {attempt:a,test,courseId:enrollment.course_id,questions:qs};
    },
    async saveAnswer(id,questionId,selected){
        const user=await AuthService.requireRole(['student']);const db=await MockAPI.init();const a=owned(db,user,id);await expire(db,user,a);
        if(a.status!=='in_progress')throw new Error('Попытка завершена');context(db,user,a.test_id);
        const q=questions(db,a).find(q=>q.id===Number(questionId));
        if(!q || !Array.isArray(selected) || selected.some(x=>!Number.isInteger(x)||!q.options.some(o=>o.id===x)) || new Set(selected).size!==selected.length || (q.question_type==='single'&&selected.length>1))throw new Error('Некорректный ответ');
        a.answers=a.answers.filter(x=>x.question_id!==q.id);a.answers.push({question_id:q.id,selected_options:selected});await MockAPI.saveAll('attempts',db.attempts);
    },
    async submit(id){const user=await AuthService.requireRole(['student']);const db=await MockAPI.init();const a=owned(db,user,id);await expire(db,user,a);if(a.status==='in_progress'){context(db,user,a.test_id);await finish(db,user,a,false);}return a;},
    async history(){const user=await AuthService.requireRole(['student']);const db=await MockAPI.init();const ids=new Set(db.enrollments.filter(e=>e.student_id===user.id).map(e=>e.id));const attempts=db.attempts.filter(a=>ids.has(a.enrollment_id));for(const a of attempts)await expire(db,user,a);return attempts.map(a=>({...a,test_title:db.tests.find(t=>t.id===a.test_id)?.title??'Тест',course_title:db.courses.find(c=>c.id===db.enrollments.find(e=>e.id===a.enrollment_id)?.course_id)?.title??'Курс'})).sort((a,b)=>time(b.started_at)-time(a.started_at));}
};

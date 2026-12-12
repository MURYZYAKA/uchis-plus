import { ProgressService, lessonUnlocked, testUnlocked } from '../services/progress-service.js';
import { MockAPI } from '../services/mock-api.js';
import { TestService } from '../services/test-service.js';
import { Utils } from '../core/utils.js';
import { Notifications } from '../core/notifications.js';
const base=new URL('../../',import.meta.url);
const el=(tag,cls='',text='')=>{const n=document.createElement(tag);n.className=cls;n.textContent=text;return n;};
const link=(text,path,cls='btn btn-primary')=>{const n=el('a',cls,text);n.href=new URL(path,base);return n;};
const button=(text,handler)=>{const n=el('button','btn btn-primary',text);n.type='button';n.addEventListener('click',handler);return n;};
const go=path=>location.assign(new URL(path,base));
function mount(title){
    for(const [id,file] of [['stage3-student-css','student-stage3.css'],['stage3-learning-css','learning-stage3.css']])if(!document.getElementById(id)){const css=el('link');css.id=id;css.rel='stylesheet';css.href=new URL('css/'+file,base);document.head.append(css);}
    const main=document.querySelector('main')??document.querySelector('.dashboard-main,.main-content,.page-content');
    if(!main)throw new Error('Не найдена основная область страницы');
    const root=main.querySelector('.dashboard-content,.page-content,.content-area')??main;
    const preserve=Array.from(root.children).filter(n=>n.matches('header,aside,nav,.topbar,.top-bar,.dashboard-header,.sidebar,.main-header'));
    const panel=el('div','stage3-learning stage3-study');root.replaceChildren(...preserve,panel);
    document.title=title+' | Учись+';return panel;
}
// Synchronize the original learning layout with the current course.
function updateCourseHeader(title){
    const header=document.querySelector('header');
    if(!header)return;
    const walker=document.createTreeWalker(header,NodeFilter.SHOW_TEXT);
    let node;
    while((node=walker.nextNode())){
        if(node.nodeValue.trim()==='Основы веб-разработки')node.nodeValue=title;
    }
    const auth=header.querySelector('.auth-buttons');
    if(auth && Array.from(auth.querySelectorAll('a,button')).some(n=>n.textContent.trim()==='Личный кабинет')){
        for(const n of header.querySelectorAll('a,button')){
            if(!auth.contains(n) && n.textContent.trim()==='Личный кабинет')n.remove();
        }
    }
}
function renderLessonSidebar(panel,ctx){
    const heading=Array.from(document.querySelectorAll('h1,h2,h3,h4,strong,div,p,span')).find(n=>!panel.contains(n)&&n.children.length===0&&n.textContent.trim()==='Содержание курса');
    let sidebar=heading?.closest('aside,.lesson-sidebar,.course-sidebar,.learning-sidebar,.sidebar');
    if(!sidebar&&heading){
        // Locate the existing column by its heading and progress label.
        for(let n=heading.parentElement;n&&n!==document.body;n=n.parentElement){
            if(n.contains(panel))break;
            if(n.textContent.includes('Прогресс обучения')){sidebar=n;break;}
        }
    }
    if(!sidebar||sidebar.contains(panel))return;
    const count=ctx.lessons.filter(l=>ctx.completed.has(l.id)).length;
    const total=ctx.lessons.length;
    const percent=total?Math.round(count/total*100):0;
    const content=el('div','stage3-lesson-nav');
    const title=el('h2','','Содержание курса');
    const progress=el('div','stage3-nav-progress');
    const meter=el('progress','stage3-nav-meter');meter.max=100;meter.value=percent;meter.setAttribute('aria-label','Прогресс обучения');
    const summary=el('div','stage3-nav-summary');summary.append(el('span','','Прогресс обучения'),el('strong','',percent+'%'));
    progress.append(summary,meter,el('p','stage3-muted',`${count} из ${total} уроков пройдено`));
    content.append(title,progress);
    for(const [i,section] of ctx.sections.entries()){
        const details=el('details','stage3-nav-section');details.open=true;
        details.append(el('summary','',`Раздел ${i+1}. ${section.title}`));
        for(const lesson of ctx.lessons.filter(l=>l.section_id===section.id)){
            const done=ctx.completed.has(lesson.id);const active=ctx.lesson.id===lesson.id;
            const label=(done?'✓ ':lessonUnlocked(ctx,lesson.id)?'▶ ':'🔒 ')+lesson.title;
            const n=lessonUnlocked(ctx,lesson.id)?link(label,`pages/lesson.html?id=${lesson.id}`,'stage3-nav-link'):el('span','stage3-nav-link stage3-nav-locked',label);
            if(active){n.classList.add('stage3-nav-active');n.setAttribute('aria-current','page');}
            details.append(n);
        }
        for(const test of ctx.tests.filter(t=>t.section_id===section.id)){
            const passed=ctx.passed.has(test.id);const enabled=testUnlocked(ctx,test.id);
            const label=(passed?'✓ ':enabled?'📝 ':'🔒 ')+test.title;
            details.append(enabled?link(label,`pages/test.html?id=${test.id}`,'stage3-nav-link'):el('span','stage3-nav-link stage3-nav-locked',label));
        }
        content.append(details);
    }
    sidebar.replaceChildren(content);
}

function fail(panel,error){panel.append(el('div','stage3-panel',error.message),link('Мои курсы','pages/student.html#my-courses','btn btn-outline'));}
export async function initLesson(){
    const panel=mount('Урок');try{
        const ctx=await ProgressService.getLesson(Utils.getParam('id'));await ProgressService.mark(ctx.lesson.id,'start');
        const l=ctx.lesson;document.title=l.title+' | Учись+';
        updateCourseHeader(ctx.course.title);renderLessonSidebar(panel,ctx);
        panel.append(link('← К курсу',`pages/course.html?id=${ctx.course.id}`,'btn btn-outline'));
        const card=el('section','stage3-panel');card.append(el('span','course-category',ctx.course.title),el('h1','',l.title),el('p','stage3-muted',Utils.formatDuration(l.duration)),el('div','stage3-lesson-text',l.content));
        if(l.practical_task)card.append(el('h2','','Практическое задание'),el('p','stage3-lesson-text',l.practical_task));
        if(l.material_url){try{const u=new URL(l.material_url);if(['http:','https:'].includes(u.protocol)){const a=el('a','btn btn-outline','Материалы урока');a.href=u.href;a.target='_blank';a.rel='noopener noreferrer';card.append(a);}}catch{}}
        const actions=el('div','stage3-study-actions');const completed=ctx.completed.has(l.id);
        const b=button(completed?'Урок завершён':'Завершить урок',async()=>{b.disabled=true;try{await ProgressService.mark(l.id,'complete');Notifications.success('Прогресс сохранён');await initLesson();}catch(e){b.disabled=false;Notifications.error(e.message);}});b.disabled=completed;actions.append(b);
        const next=ctx.lessons[ctx.lessons.findIndex(x=>x.id===l.id)+1];if(completed&&next)actions.append(link('Следующий урок',`pages/lesson.html?id=${next.id}`));
        actions.append(link('К программе курса',`pages/course.html?id=${ctx.course.id}`,'btn btn-outline'));card.append(actions);panel.append(card);
    }catch(error){fail(panel,error);}
}
export async function initTest(){
    const panel=mount('Тестирование');try{
        const attemptId=Utils.getParam('attempt_id');
        if(!attemptId){
            const {test,course,enrollment,questionCount}=await TestService.getTest(Utils.getParam('id'));
            updateCourseHeader(course.title);document.title=test.title+' | Учись+';
            panel.append(link('← К курсу',`pages/course.html?id=${course.id}`,'btn btn-outline'));
            const card=el('section','stage3-panel');card.append(el('h1','',test.title),el('p','',test.description??''),el('p','stage3-muted',`Вопросов: ${questionCount} · Время: ${test.time_limit} мин · Проходной балл: ${test.passing_score}%`),el('p','','Время продолжает идти после обновления страницы. Ответы сохраняются автоматически.'));
            const start=button('Начать / продолжить тест',async()=>{start.disabled=true;try{const id=await TestService.start(test.id);go(`pages/test.html?attempt_id=${id}`);}catch(e){start.disabled=false;Notifications.error(e.message);}});start.disabled=enrollment.status!=='active';card.append(start,link('История результатов','pages/results.html','btn btn-outline'));panel.append(card);return;
        }
        const data=await TestService.getAttempt(attemptId);const {attempt:a,test,questions:qs}=data;
        document.title=(test?.title??'Тест')+' | Учись+';
        const course=await MockAPI.getById('courses',data.courseId);
        if(course)updateCourseHeader(course.title);
        panel.append(link('← К курсу',`pages/course.html?id=${data.courseId}`,'btn btn-outline'));
        if(a.status!=='in_progress'){renderResult(panel,data);return;}
        const heading=el('section','stage3-panel stage3-test-heading');const timer=el('strong','stage3-timer');timer.setAttribute('role','timer');heading.append(el('h1','',test.title),timer,el('p','stage3-muted','Ответы сохраняются при выборе вариантов.'));panel.append(heading);
        const fieldsets=[];let queue=Promise.resolve();let pendingError=null;let finishing=false;let ticker;
        const status=el('p','stage3-muted');status.setAttribute('role','status');
        for(const [i,q] of qs.entries()){
            const field=el('fieldset','stage3-panel stage3-question');fieldsets.push(field);field.append(el('legend','',`${i+1}. ${q.question_text}`),el('p','stage3-muted',q.question_type==='multiple'?'Выберите все правильные ответы':'Выберите один ответ'));
            const saved=a.answers.find(x=>x.question_id===q.id)?.selected_options??[];
            for(const o of q.options){const label=el('label','stage3-option');const input=el('input');input.type=q.question_type==='multiple'?'checkbox':'radio';input.name='q'+q.id;input.value=o.id;input.checked=saved.includes(o.id);label.append(input,el('span','',o.option_text));field.append(label);}
            field.addEventListener('change',()=>{
                if(finishing)return;
                const selected=Array.from(field.querySelectorAll('input:checked'),x=>Number(x.value));status.textContent='Сохранение ответа…';
                queue=queue.then(async()=>{try{await TestService.saveAnswer(a.id,q.id,selected);status.textContent='Ответ сохранён';}catch(e){pendingError=e;status.textContent=e.message;Notifications.error(e.message);}});
            });panel.append(field);
        }
        const submit=button('Завершить тест',()=>{if(confirm('Завершить тест и посмотреть результат?'))complete(false);});
        async function complete(expired){
            if(finishing)return;finishing=true;submit.disabled=true;fieldsets.forEach(f=>f.disabled=true);clearInterval(ticker);
            try{await queue;if(pendingError&&!expired){const fresh=await TestService.getAttempt(a.id);if(fresh.attempt.status==='in_progress'){Notifications.error('Не все ответы удалось сохранить. Попытка будет открыта повторно.');await initTest();return;}}await TestService.submit(a.id);go(`pages/test.html?attempt_id=${a.id}`);}
            catch(e){Notifications.error(e.message);status.textContent=e.message;finishing=false;submit.disabled=false;fieldsets.forEach(f=>f.disabled=false);ticker=setInterval(tick,1000);}
        }
        function tick(){const remaining=Math.max(0,Math.ceil((Date.parse(a.expires_at)-Date.now())/1000));timer.textContent=`Осталось: ${Math.floor(remaining/60)}:${String(remaining%60).padStart(2,'0')}`;if(remaining===0)complete(true);}
        panel.append(status,submit);ticker=setInterval(tick,1000);tick();window.addEventListener('pagehide',()=>clearInterval(ticker),{once:true});
    }catch(error){fail(panel,error);}
}
function renderResult(panel,{attempt:a,test,questions:qs}){
    const card=el('section','stage3-panel');card.append(el('h1','',test?.title??'Результат теста'),el('h2','',`${a.score_percent}% · ${a.earned_points} из ${a.max_points} баллов`),el('p','',a.status==='expired'?'Время истекло. Тест не засчитан.':a.is_passed?'Тест успешно сдан':'Тест не сдан'),el('p','stage3-muted',`Проходной балл: ${a.passing_score}%`));
    if(!a.is_passed)card.append(link('Повторить тест',`pages/test.html?id=${a.test_id}`));card.append(link('Все результаты','pages/results.html','btn btn-outline'));panel.append(card);
    if(test?.show_correct_answers)for(const q of qs){const answer=a.answers.find(x=>x.question_id===q.id);const c=el('section','stage3-panel');c.append(el('h3','',q.question_text));for(const o of q.options)c.append(el('p',o.is_correct?'stage3-correct':'',`${o.is_correct?'✓ ':''}${o.option_text}${answer?.selected_options.includes(o.id)?' (ваш выбор)':''}`));if(q.explanation)c.append(el('p','stage3-muted',q.explanation));panel.append(c);}
}
export async function initResults(){
    const panel=mount('Результаты');try{panel.append(el('h1','','История тестирования'),link('Мои курсы','pages/student.html#my-courses','btn btn-outline'));const items=await TestService.history();if(!items.length)panel.append(el('p','stage3-panel','Вы ещё не проходили тесты.'));for(const a of items){const card=el('article','stage3-panel');card.append(el('span','course-category',a.course_title),el('h3','',a.test_title),el('p','stage3-muted',`Попытка № ${a.attempt_number} · ${Utils.formatDate(a.started_at)}`),el('p','',a.status==='in_progress'?'В процессе':`${a.score_percent}% · ${a.earned_points}/${a.max_points} баллов · ${a.status==='expired'?'Время истекло':a.is_passed?'Сдан':'Не сдан'}`),link(a.status==='in_progress'?'Продолжить':'Подробнее',`pages/test.html?attempt_id=${a.id}`));panel.append(card);}}catch(e){fail(panel,e);}
}

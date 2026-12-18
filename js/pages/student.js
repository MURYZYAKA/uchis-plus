import { ProgressService, lessonUnlocked, testUnlocked } from '../services/progress-service.js';
import { AuthService } from '../services/auth-service.js';
import { StudentService } from '../services/student-service.js';
import { CourseService } from '../services/course-service.js';
import { Notifications } from '../core/notifications.js';
import { Utils } from '../core/utils.js';
const base = new URL('../../', import.meta.url);
const url = p => new URL(p,base).href;
const el = (tag, cls='', text='') => { const n=document.createElement(tag); n.className=cls; n.textContent=text; return n; };
const link = (text,path,cls='btn btn-primary') => { const n=el('a',cls,text); n.href=url(path); return n; };
function styles() {
    if(document.getElementById('stage3-student-css')) return;
    const css=el('link'); css.id='stage3-student-css'; css.rel='stylesheet'; css.href=url('css/student-stage3.css'); document.head.append(css);
    const learningCss=el('link');learningCss.id='stage3-learning-css';learningCss.rel='stylesheet';learningCss.href=url('css/learning-stage3.css');document.head.append(learningCss);
}
function mount(dashboard=false) {
    const main=document.querySelector('main') ?? document.querySelector('.dashboard-main,.main-content,.page-content');
    if(!main) throw new Error('Не найдена основная область страницы');
    const root=dashboard ? (main.querySelector('.dashboard-content,.page-content,.content-area') ?? main) : main;
    const preserved=dashboard ? Array.from(root.children).filter(n=>n.matches('header, aside, nav, .topbar, .top-bar, .dashboard-header, .sidebar, .main-header')) : [];
    const panel=el('div','stage3-learning'); root.replaceChildren(...preserved,panel); return panel;
}
function syncIdentity(user) {
    const initials=user.fullname.trim().split(/\s+/).slice(0,2).map(s=>s[0]).join('').toUpperCase();
    const walker=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT);
    while(walker.nextNode()){
        const n=walker.currentNode, parent=n.parentElement, value=n.nodeValue.trim();
        if(!value || parent.closest('script,style,textarea,.stage3-learning,.stage3-identity')) continue;
        if(parent.matches('.user-name,[data-user-name],.profile-name') || /^(Иван Иванов|Елизавета Бараева)$/.test(value)){
            n.nodeValue=user.fullname;
        } else if(/^(ЕБ|ИИ)$/.test(value) || (parent.matches('[class*="avatar"],[data-user-initials]') && /^[А-ЯЁA-Z]{1,2}$/.test(value))){
            n.nodeValue=initials;
        }
    }
    for (const root of document.querySelectorAll('aside,.sidebar')) {
        for(const a of root.querySelectorAll('a,button')) {
            const text=a.textContent.trim();
            if(/мои курсы/i.test(text) && a.tagName==='A') a.href=url('pages/student.html#my-courses');
            else if(/результаты/i.test(text) && a.tagName==='A') a.href=url('pages/results.html');
        }
    }
}
function stat(value,label,icon){const n=el('div','stage3-stat');n.append(el('span','stage3-stat-icon',icon),el('strong','',String(value)),el('span','stage3-muted',label));return n;}
function courseCard(item){
    const n=el('article','stage3-panel stage3-my-course');
    n.append(el('span','course-category',Utils.getStatusName(item.enrollment.status)),el('h3','',item.course.title),el('p','stage3-muted',item.course.description));
    const progress=el('progress','stage3-progress');progress.max=100;progress.value=item.percent;progress.setAttribute('aria-label','Прогресс уроков');
    n.append(el('p','',`Уроки: ${item.completedCount} из ${item.total} · ${item.percent}%`),progress,el('p','stage3-muted',`Тесты сданы: ${item.passed} из ${item.tests}`),link('Открыть курс',`pages/course.html?id=${encodeURIComponent(item.course.id)}`));return n;
}
export async function initStudent(){
    styles(); const user=await AuthService.requireRole(['student']); syncIdentity(user);
    const data=await StudentService.getSummary(); const panel=mount(true);
    const hero=el('section','stage3-student-hero');hero.append(el('span','hero-label','Твоё пространство знаний'),el('h1','',`Привет, ${user.fullname.trim().split(/\s+/)[0]}! 👋`),el('p','stage3-muted','Продолжай обучение, развивай свои навыки и достигай новых целей.'));
    const active=data.courses.find(c=>c.enrollment.status==='active' && ['published','hidden'].includes(c.course.status));
    hero.append(link(active?'Продолжить обучение':'Выбрать курс',active?`pages/course.html?id=${encodeURIComponent(active.course.id)}`:'index.html#courses'));
    const stats=el('section','stage3-stats');stats.append(stat(data.active,'Активные курсы','📚'),stat(data.completedLessons,'Пройдено уроков','✓'),stat(data.average===null?'—':`${data.average}%`,'Средний балл','🏆'));
    const heading=el('div','stage3-section-head');heading.id='my-courses';heading.append(el('h2','','Мои курсы'),link('Все курсы','index.html#courses','btn btn-outline'));
    const grid=el('div','stage3-my-grid');if(data.courses.length) grid.append(...data.courses.map(courseCard));else grid.append(el('p','stage3-panel','Вы пока не записаны ни на один курс. Выберите курс в каталоге.'));
    panel.append(hero,stats,heading,grid);
    if(location.hash==='#my-courses') heading.scrollIntoView();
}
export async function initCourse(){
    styles();const panel=mount();const raw=Utils.getParam('id'); const id=Number(raw);
    const user=await AuthService.getCurrentUser();
    const course=Number.isSafeInteger(id)&&id>0?await CourseService.getById(id):null;
    panel.append(link('← К каталогу','index.html#courses','btn btn-outline'));
    if(!course){panel.append(el('div','stage3-panel','Курс не найден или недоступен.'));return;}
    document.title=course.title+' | Учись+';
    const hero=el('section','stage3-student-hero');hero.append(el('span','course-category',course.category_name),el('h1','',course.title),el('p','',course.description),el('p','stage3-muted',`Преподаватель: ${course.teacher_name} · ${Utils.getLevelName(course.level)} · ${Utils.formatDuration(course.duration)}`));
    if(!user)hero.append(link('Войти для записи','pages/login.html'));
    else if(user.role==='student'){
        const summary=await StudentService.getSummary();const own=summary.courses.find(c=>c.course.id===id);
        if(own){hero.append(el('p','',`Вы записаны на курс. Прогресс: ${own.percent}%`),link('Мои курсы','pages/student.html#my-courses'));}
        else {const button=el('button','btn btn-primary','Записаться на курс');button.type='button';button.addEventListener('click',async()=>{button.disabled=true;try{await StudentService.enroll(id);await initCourse();Notifications.success('Вы успешно записались на курс');}catch(e){Notifications.error(e.message);button.disabled=false;}});hero.append(button);}
    }else hero.append(el('p','stage3-muted','Запись на курс доступна студентам.'));
    panel.append(hero,el('h2','','Программа курса'));
    const program=await CourseService.getProgram(id);
    let learning=null;
    if(user?.role==='student'){try{learning=await ProgressService.getCourse(id);}catch{}}
    if(!program.length) panel.append(el('p','stage3-panel','Программа пока не добавлена.'));
    for(const section of program){const card=el('section','stage3-panel');card.append(el('h3','',section.title),el('p','stage3-muted',section.description??''));const list=el('ul','stage3-program');for(const lesson of section.lessons){const li=el('li');const label=`Урок: ${lesson.title} · ${Utils.formatDuration(lesson.duration)}`;if(learning && lessonUnlocked(learning,lesson.id)){li.append(link((learning.completed.has(lesson.id)?'✓ ':'')+label,`pages/lesson.html?id=${lesson.id}`,''));}else li.textContent=label+(learning?' · Закрыт':'');list.append(li);}for(const test of section.tests){const li=el('li');const label=`Тест: ${test.title} · ${test.time_limit} мин · проходной балл ${test.passing_score}%`;if(learning && testUnlocked(learning,test.id)){li.append(link((learning.passed.has(test.id)?'✓ ':'')+label,`pages/test.html?id=${test.id}`,''));}else li.textContent=label+(learning?' · Закрыт':'');list.append(li);}if(!list.children.length)list.append(el('li','','Нет опубликованных материалов'));card.append(list);panel.append(card);}
    if(learning)panel.append(link('Результаты тестирования','pages/results.html','btn btn-outline'));else panel.append(el('p','stage3-muted','Для прохождения уроков запишитесь на курс.'));
}

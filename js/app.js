import {available,attemptPage,historyPage} from './pages/attempt-live.js';
import {outline,lessonPage} from './pages/lessons-live.js';
import {initAuth} from './pages/auth-live.js?v=4031';
import {initCatalog} from './pages/catalog-live.js?v=4031';
import {request} from './services/api-client.js';
import {Utils} from './core/utils.js';
import {Notifications} from './core/notifications.js';

const url=path=>new URL('../'+path,import.meta.url).href;
const page=location.pathname.split('/').pop();
function el(tag,text='',cls=''){
    const n=document.createElement(tag);
    n.textContent=text; n.className=cls; return n;
}
function link(text,path){
    const a=el('a',text,'btn btn-outline'); a.href=url(path); return a;
}
function mount(){
    const css=el('link'); css.rel='stylesheet'; css.href=url('css/student-stage3.css'); document.head.append(css);
    const main=document.querySelector('main,.dashboard-main,.main-content,.page-content')||document.body.appendChild(el('main'));
    const root=el('div','','stage3-learning'); main.replaceChildren(root); main.hidden=false;
    root.style.padding='clamp(16px,4vw,36px)';
    return root;
}
function identity(user){
    const name=user.fullname||user.name||user.email||Utils.getRoleName(user.role);
    const initials=name.trim().split(/\s+/).slice(0,2).map(s=>s[0]).join('').toUpperCase();
    const walker=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT);
    while(walker.nextNode()){
        const n=walker.currentNode,p=n.parentElement,v=n.nodeValue.trim();
        if(!v||p.closest('script,style,textarea,.stage3-identity'))continue;
        if(p.matches('.user-name,[data-user-name],.profile-name')||/^(Иван Иванов|Елизавета Бараева|Александр Морозов|Иван Петров|Анна Смирнова)$/.test(v)) n.nodeValue=name;
        else if(/^(ЕБ|ИИ|АМ|ИП|АС)$/.test(v)||p.matches('[class*="avatar"],[data-user-initials]'))n.nodeValue=initials;
    }
    return name;
}
async function dashboard(root,user){
    const name=identity(user);
    const hero=el('section','','stage3-student-hero');
    const logout=el('button','Выйти','btn btn-outline');logout.type='button';logout.dataset.logout='true';
    hero.append(el('span',Utils.getRoleName(user.role)),el('h1',name),el('p',user.email||''),link('Каталог курсов','index.html#courses'),' ',logout);
    root.append(hero);
    if(user.role==='admin'||page==='reports.html'){
        const {management}=await import('./pages/management-live.js');
        return management(root,user,page);
    }
    if(page==='results.html')return historyPage(root);
    if(page==='test.html')return attemptPage(root);
    if(page==='lesson.html')return lessonPage(root);
    if(user.role==='teacher'){
        if(page==='course-editor.html'){
            const {editor}=await import('./pages/course-live.js?v=406');
            await editor(root);
            return;
        }
        if(page==='teacher.html'){
            const add=link('Создать курс','pages/course-editor.html');
            add.className='btn btn-primary';
            hero.append(' ',add,' ',link('Отчёты','pages/reports.html'));
        }
    }
    if(page!==user.role+'.html'){
        root.append(link('В личный кабинет','pages/'+user.role+'.html'),el('p','Этот раздел ещё подключается к API.'));
        return;
    }

    const student=user.role==='student';
    if(student)hero.append(' ',link('Результаты','pages/results.html'));
    const heading=el('h2','Мои курсы');heading.id=student?'my-courses':'teacher-courses';root.append(heading);
    const rows=await request(student?'enrollments/my.php':'courses/my.php');
    if(!rows.length)root.append(el('p',student?'Вы пока не записаны ни на один курс.':'У вас пока нет курсов.','stage3-panel'));
    for(const c of rows){
        const id=Number(student?c.course_id:c.id);
        const card=el('article','','stage3-panel');
        card.append(el('h3',c.course_title||c.title||'Курс №'+id));
        if(!student){
            card.append(el('p',Utils.getStatusName(c.status)));
            if(c.status==='draft')card.append(link('Редактировать','pages/course-editor.html?id='+id));
        }
        if(student&&c.progress_percent!=null)card.append(el('p','Прогресс — '+c.progress_percent+'%'));
        if(student||c.status==='published')card.append(link('Подробнее','pages/course.html?id='+id));
        root.append(card);
    }
    if(location.hash==='#'+heading.id)heading.scrollIntoView();
}
async function detail(root,user){
    root.append(link('К каталогу','index.html#courses'));
    const id=Number(new URLSearchParams(location.search).get('id'));
    if(!Number.isSafeInteger(id)||id<1)throw Error('Курс не выбран');
    const course=await request('courses/detail.php?id='+id);
    root.append(el('h1',course.title),el('p',course.description||''));
    if(!user){root.append(link('Войти','pages/login.html'));return outline(root,id,false);}
    if(user.role!=='student')return outline(root,id,false);
    const rows=await request('enrollments/my.php');
    if(rows.some(c=>Number(c.course_id)===id&&c.enrollment_status!=='cancelled')){
        root.append(el('p','Вы записаны на курс.'),link('Мои курсы','pages/student.html'));await outline(root,id,true);return available(root,id);
    }
    const join=el('button','Записаться на курс','btn btn-primary');join.type='button';root.append(join);
    join.onclick=async()=>{
        join.disabled=true;
        try{
            await request('enrollments/index.php',{method:'POST',body:{course_id:id}});
            location.reload();
        }catch(e){join.disabled=false;Notifications.error(e.message);}
    };
    await outline(root,id,false);
}
async function start(){
    let root;
    try{
        const auth=await initAuth();
        if(!auth||auth.isAuth)return;
        if(auth.roles){root=mount();await dashboard(root,auth.user);return;}
        if(page==='course.html'){root=mount();await detail(root,auth.user);return;}
        const catalog=document.querySelector('#courses');
        if(catalog)await initCatalog(catalog);
    }catch(error){
        if(error.status===401){location.replace(url('pages/login.html'));return;}
        if(root)root.append(el('p',error.message,'stage3-panel'));
        else Notifications.error(error.message);
    }
}
start();

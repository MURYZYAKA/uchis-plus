import {request} from '../services/api-client.js';
import {Utils} from '../core/utils.js';
const el=(tag,text='',cls='')=>{
    const n=document.createElement(tag);n.className=cls;n.textContent=text;return n;
};
const row=()=>el('div','','up-row');
const panel=()=>el('article','','stage3-panel');
const list=()=>el('div','','up-list');
const link=(text,path,active=false)=>{
    const a=el('a',text,active?'btn btn-primary':'btn btn-outline');a.href=path;return a;
};
const checkedId=value=>{
    const id=Number(value);
    if(!Number.isSafeInteger(id)||id<1)throw Error('Неверный идентификатор записи');
    return id;
};
const items=(data,key)=>{
    const rows=Array.isArray(data)?data:data?.[key];
    if(!Array.isArray(rows))throw Error('Не удалось прочитать список '+key);
    return rows;
};
const labels={
    total:'Всего',total_users:'Пользователи',total_courses:'Курсы',active:'Активные',blocked:'Заблокированы',
    students:'Студенты',teachers:'Преподаватели',admins:'Администраторы',student:'Студенты',teacher:'Преподаватели',admin:'Администраторы',
    draft:'Черновики',published:'Опубликованы',hidden:'Скрыты',archived:'В архиве',sections:'Разделы',lessons:'Уроки',tests:'Тесты',questions:'Вопросы',
    completed:'Завершено',cancelled:'Отменено',in_progress:'В процессе',attempts:'Попытки',total_attempts:'Всего попыток',passed_attempts:'Успешные попытки',
    failed_attempts:'Неудачные попытки',expired:'Время истекло',average_score:'Средний балл, %',passed:'Успешные',failed:'Неудачные',
    total_students:'Студентов',completed_students:'Завершили курс',progress_percent:'Прогресс, %',passed_tests:'Сдано тестов',
    average_progress:'Средний прогресс, %',total_enrollments:'Записей',enrollments:'Записей',total_tests:'Тестов',total_lessons:'Уроков'
};
function metrics(box,data){
    if(data==null)return;
    const entries=typeof data==='object'?Object.entries(data):[['total',data]];
    for(const [key,value] of entries){
        if(value==null||typeof value==='object'||!Number.isFinite(Number(value)))continue;
        const line=el('div','','up-pair');
        line.append(el('span',labels[key]??key.replaceAll('_',' ')),el('strong',String(value)));box.append(line);
    }
}
function select(label,options,current){
    const n=el('select');n.setAttribute('aria-label',label);
    for(const [key,title] of options)n.append(new Option(title,String(key)));
    n.value=String(current);return n;
}
function status(){
    const n=el('p','','up-status');n.setAttribute('role','status');return n;
}
function fail(n,e){
    if(e.status===401){location.replace('login.html');return;}
    n.className='up-status up-error';n.textContent=e.message;
}
function action(text,fn){
    const b=el('button',text,'btn btn-outline');b.type='button';
    b.onclick=async()=>{
        if(b.disabled)return;
        b.disabled=true;
        try{await fn();}finally{b.disabled=false;}
    };
    return b;
}
export async function change(actor,kind,entity,value){
    if(actor.role!=='admin')throw Error('Недостаточно прав');
    const id=checkedId(entity);
    if(kind!=='course'&&id===Number(actor.id??actor.user_id))throw Error('Нельзя изменить собственные права');
    const put=(url,body)=>request(url,{method:'PUT',body});
    if(kind==='role')return put('users/role.php',{id,role_id:checkedId(value)});
    if(kind==='status'&&['blocked','active'].includes(value))return put('users/status.php',{id,status:value});
    if(kind==='course'&&['published','hidden'].includes(value))return put('courses/status.php',{id,status:value});
    throw Error('Недоступная операция');
}
function controls(card,build){
    const actions=row(),message=status();card.append(actions,message);
    build(actions,async (question,fn)=>{
        if(actions.dataset.busy||!confirm(question))return;
        actions.dataset.busy='1';message.className='up-status';message.textContent='Сохранение…';
        try{await fn();location.reload();}
        catch(e){delete actions.dataset.busy;fail(message,e);}
    });
}
async function overview(root){
    const d=await request('admin/dashboard.php');
    const grid=el('div','','up-grid');
    for(const [key,label] of Object.entries({users:'Пользователи',courses:'Курсы',materials:'Материалы',enrollments:'Записи на курсы',testing:'Тестирование'})){
        const card=panel();card.append(el('h3',label));metrics(card,d[key]);grid.append(card);
    }
    root.append(grid);
}
function filterList(root,title,placeholder,rows,render,total){
    const controls=row(),search=el('input'),out=list(),count=status();
    search.type='search';search.placeholder=placeholder;search.setAttribute('aria-label',placeholder);
    controls.append(search,count);root.append(el('h2',title),controls,out);
    function draw(){
        const q=Utils.normalize(search.value);
        const found=rows.filter(x=>Utils.normalize([x.fullname,x.email,x.role,x.role_name,x.id].join(' ')).includes(q));
        count.textContent='Показано '+found.length+' из '+(total??rows.length);
        out.replaceChildren(...found.map(render));
        if(!found.length)out.append(el('p','Пользователи не найдены.'));
    }
    search.oninput=draw;draw();
}
async function users(root,user){
    const [data,rolesData]=await Promise.all([request('users/index.php'),request('users/roles.php')]);
    const roles=items(rolesData,'roles'),rows=items(data,'users');
    filterList(root,'Пользователи','Поиск по имени, почте или ID',rows,u=>{
        const c=panel(),name=u.fullname||u.email,role=u.role??u.role_name??roles.find(x=>Number(x.id)===Number(u.role_id))?.name;
        c.append(el('h3',name),el('p',u.email),el('p',Utils.getRoleName(role)+' · '+Utils.getStatusName(u.status)));
        if(Number(u.id)===Number(user.id??user.user_id)||(user.email&&u.email===user.email)){c.append(el('small','Ваша учётная запись'));return c;}
        controls(c,(bar,run)=>{
            const current=roles.find(x=>x.name===role)?.id??u.role_id;
            const r=select('Роль — '+name,roles.map(x=>[x.id,Utils.getRoleName(x.name)]),current);
            const save=action('Изменить роль',()=>run('Изменить роль для '+name+' ('+u.email+') на «'+r.selectedOptions[0].text+'»?',()=>change(user,'role',u.id,r.value)));
            save.disabled=true;r.onchange=()=>save.disabled=r.value===String(current);
            bar.append(r,save);
            if(['active','blocked'].includes(u.status)){
                const block=u.status==='active',label=block?'Заблокировать':'Разблокировать';
                bar.append(action(label,()=>run(label+' пользователя '+name+' ('+u.email+')?',()=>change(user,'status',u.id,block?'blocked':'active'))));
            }
        });
        return c;
    },data.total);
}
function filtered(root,title,fields,load){
    root.append(el('h2',title));
    const form=el('form','','up-row'),out=list(),msg=status(),submit=el('button','Показать','btn btn-primary');
    for(const [name,n] of Object.entries(fields)){n.name=name;form.append(n);}
    form.append(submit);root.append(form,msg,out);
    async function draw(){
        submit.disabled=true;msg.className='up-status';msg.textContent='Загрузка…';out.replaceChildren();
        const q=new URLSearchParams();
        for(const [k,n] of Object.entries(fields))if(n.value.trim())q.set(k,n.value.trim());
        try{await load(q,out,msg);}catch(e){fail(msg,e);}finally{submit.disabled=false;}
    }
    form.onsubmit=e=>{e.preventDefault();draw();};return draw();
}
function search(placeholder){
    const n=el('input');n.type='search';n.placeholder=placeholder;n.setAttribute('aria-label',placeholder);return n;
}
function courses(root,user){
    const state=select('Статус курса',[['','Все статусы'],...['draft','published','hidden','archived'].map(k=>[k,Utils.getStatusName(k)])],'');
    return filtered(root,'Управление курсами',{search:search('Название курса'),status:state},async(q,out,msg)=>{
        const d=await request('admin/courses.php?'+q),rows=items(d,'courses');
        msg.textContent=rows.length?'Показано '+rows.length+' из '+(d.total??rows.length):'Курсы не найдены.';
        for(const c of rows){
            const card=panel();out.append(card);
            card.append(el('h3',c.title),el('p',[c.teacher_name??c.teacher_fullname,Utils.getStatusName(c.status)].filter(Boolean).join(' · ')));
            if(['published','hidden'].includes(c.status))controls(card,(bar,run)=>{
                const hide=c.status==='published',label=hide?'Скрыть из каталога':'Вернуть в каталог';
                bar.append(action(label,()=>run(label+' «'+c.title+'»?',()=>change(user,'course',c.id,hide?'hidden':'published'))));
            });
        }
    });
}
const events={test_complete:'Завершение теста',role_update:'Смена роли',user_block:'Блокировка',user_unblock:'Разблокировка',user_login:'Вход',user_logout:'Выход',course_create:'Создание курса'};
function logs(root){
    const uid=search('ID пользователя');uid.type='number';uid.min=1;
    return filtered(root,'Журнал действий',{action:select('Событие',[['','Все события'],...Object.entries(events)],''),user_id:uid},async(q,out,msg)=>{
        q.set('limit','100');
        const d=await request('admin/logs.php?'+q),rows=items(d,'logs');
        msg.textContent=rows.length?'Показано '+rows.length+' из '+(d.total??rows.length):'Событий нет.';
        for(const l of rows){
            const c=panel();
            c.append(el('strong',events[l.action]??l.action),el('p',[l.created_at,l.fullname??l.user_name,l.user_id?'ID '+l.user_id:''].filter(Boolean).join(' · ')),el('p',l.description??''));out.append(c);
        }
    });
}
export async function report(id){
    const query='?course_id='+checkedId(id);
    return Promise.all([request('reports/students.php'+query),request('reports/results.php'+query)]);
}
async function reports(root){
    const rows=items(await request('reports/index.php'),'courses');
    root.append(el('h2','Отчёты по курсам'));
    if(!rows.length)root.append(el('p','Курсов для отчёта пока нет.'));
    for(const course of rows){
        const c=panel(),details=list(),msg=status();root.append(c);
        c.append(el('h3',course.title??course.course_title??'Курс №'+course.id));
        const {total_students,completed_students,average_score}=course;
        metrics(c,{total_students,completed_students,average_score});
        const btn=action('Студенты и попытки',async()=>{
            if(details.children.length){details.hidden=!details.hidden;btn.textContent=details.hidden?'Студенты и попытки':'Свернуть';return;}
            msg.textContent='Загрузка…';
            try{
                const [a,b]=await report(course.id??course.course_id);
                const students=items(a,'students');
                msg.textContent=students.length?'':'На курс пока никто не записан.';
                const summary=el('div');metrics(summary,b.statistics);details.append(summary);
                for(const s of students){
                    const item=panel();item.append(el('strong',s.fullname??s.student_name??s.student_fullname??s.email??'Студент №'+s.user_id));
                    metrics(item,{progress_percent:s.progress_percent,passed_tests:s.passed_tests,average_score:s.average_score});details.append(item);
                }
                btn.textContent='Свернуть';
            }catch(e){fail(msg,e);}
        });
        c.append(btn,msg,details);
    }
}
export async function management(root,user,page){
    if(user.role!=='admin'&&!(page==='reports.html'&&user.role==='teacher'))throw Error('Доступ закрыт');
    const css=el('link');css.rel='stylesheet';css.href=new URL('../../css/management-live.css',import.meta.url).href;document.head.append(css);
    const box=el('section','','up-manage'),nav=el('nav','','up-row');root.append(box);box.append(nav);
    const routes=user.role==='teacher'?{'teacher.html':'Мои курсы','reports.html':'Отчёты'}:
        {'admin.html':'Обзор','roles.html':'Пользователи и роли','admin-courses.html':'Курсы','reports.html':'Отчёты','logs.html':'Журнал'};
    for(const [path,name] of Object.entries(routes))nav.append(link(name,path,path===page));
    if(page==='reports.html')return reports(box);
    if(page==='logs.html')return logs(box);
    if(page==='admin-courses.html')return courses(box,user);
    if(page==='admin.html'){
        try{await overview(box);}catch(e){if(e.status===401)throw e;const msg=status();box.append(msg);fail(msg,e);}
    }
    return users(box,user);
}

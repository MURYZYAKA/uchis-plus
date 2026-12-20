import {testBuilder} from './test-builder.js';
import {saveLesson,publish} from './lessons-live.js';
import {request} from '../services/api-client.js';
import {Validation} from '../core/validation.js';
const node=(tag,text='',cls='')=>{
    const n=document.createElement(tag); n.textContent=text; n.className=cls; return n;
};
function field(name,title,value='',kind='input',choices=[]){
    const wrap=node('label',title,'stage3-teacher-field'), input=node(kind);
    input.name=name;
    input.required=name!=='description';
    for(const [key,text] of choices)input.append(new Option(text,key));
    input.value=value??'';
    if(name==='title')input.maxLength=150;
    if(name==='practical_task')input.required=false;
    if(name==='sort_order'||name==='duration'){input.type='number'; input.min=1;input.step=1;}
    wrap.append(input);return wrap;
}
function form(title,fields,caption,submit){
    const f=node('form','','stage3-panel stage3-teacher-form');
    const btn=node('button',caption,'btn btn-primary'),msg=node('span');
    msg.setAttribute('role','alert');btn.type='submit';
    f.append(node('h2',title),...fields,msg,btn);
    f.onsubmit=async e=>{
        e.preventDefault();if(btn.disabled)return;
        btn.disabled=true;msg.textContent='Сохранение…';
        try{
            await submit(Object.fromEntries(new FormData(f)));
            msg.textContent='Сохранено';
        }catch(error){
            if(error.status===401){location.replace('login.html');return;}
            msg.textContent=error.message;btn.disabled=false;return;
        }
        btn.disabled=false;
    };
    return f;
}
export async function saveCourse(id,data){
    const body={title:data.title.trim(),description:data.description.trim(),level:data.level,category_id:Number(data.category_id)};
    const error=Object.values(Validation.course(body))[0];
    if(error)throw Error(error);
    if(id)return request('courses/update.php',{method:'PUT',body:{...body,id}});
    return request('courses/create.php',{method:'POST',body});
}
export async function editor(root){
    root.classList.add('stage3-teacher');
    const css=node('link');css.rel='stylesheet';css.href=new URL('../../css/teacher-stage3.css',import.meta.url).href;document.head.append(css);
    const back=node('a','← Мои курсы','btn btn-outline');back.href='teacher.html#teacher-courses';root.append(back);
    const params=new URLSearchParams(location.search);
    const id=Number(params.get('id')??params.get('course_id')??0);
    if(!Number.isSafeInteger(id)||id<0)throw Error('Неверный номер курса');
    const categories=await request('courses/categories.php');
    if(!categories.length)throw Error('В базе нет категорий');
    const c=id?(await request('courses/my.php')).find(x=>Number(x.id)===id):{};
    if(!c||id&&c.status!=='draft')throw Error('Выберите свой черновик в кабинете преподавателя.');
    const info=form(id?'Настройки черновика':'Создание курса',[
        field('title','Название курса',c.title),
        field('description','Описание',c.description,'textarea'),
        field('category_id','Категория',c.category_id??categories[0].id,'select',categories.map(x=>[x.id,x.name])),
        field('level','Уровень',c.level??'beginner','select',[['beginner','Начальный'],['intermediate','Средний'],['advanced','Продвинутый']])
    ],id?'Сохранить изменения':'Создать черновик',async data=>{
        const result=await saveCourse(id,data);
        if(!id){
            const newId=Number(result?.id);
            location.replace(Number.isSafeInteger(newId)&&newId>0?'course-editor.html?id='+newId:'teacher.html');
        }
    });
    info.id='course-info';root.append(info);
    const program=node('section','','stage3-panel');program.id='course-program';root.append(program);
    program.append(node('h2','Программа курса'));
    for(const a of document.querySelectorAll('a[href*="#"]')){
        if(a.pathname!==location.pathname||root.contains(a)||/выйти|выход/i.test(a.textContent))continue;
        const key=a.hash+' '+a.textContent;
        if(/тест|test|quiz/i.test(key)&&id){a.href=location.pathname+location.search+'#course-tests';continue;}
        const target=/программ|структур|раздел|урок|тест|section|program|lesson|test|content/i.test(key)?program:info;
        a.href=location.pathname+location.search+'#'+target.id;
    }
    if(!id){program.append(node('p','Сначала сохраните черновик курса.'));return;}
    const endpoint='sections/index.php?course_id='+id;
    const sections=await request(endpoint);
    let ready=false;
    for(const section of sections){
        const sid=Number(section.id??section.section_id);
        const box=node('section','','stage3-panel');
        box.id='section-'+sid;
        box.append(node('h3',section.sort_order+'. '+section.title),node('p',section.description??''));
        program.append(box);
        const lessons=await request('lessons/index.php?section_id='+sid);
        const next=Math.max(0,...lessons.map(l=>Number(l.sort_order)||0))+1;
        function lessonForm(l={}){
            const details=node('details');
            const saved=l.id!=null;
            const label=saved?l.title+' · '+(l.status==='published'?'Опубликован':'Черновик'):'+ Добавить урок';
            details.append(node('summary',label));
            details.open=!saved&&!lessons.length;
            if(saved&&!l.content)return details;
            details.append(form(saved?'Редактирование урока':'Новый урок',[
                field('title','Название урока',l.title),
                field('content','Содержание',l.content,'textarea'),
                field('practical_task','Практическое задание',l.practical_task,'textarea'),
                field('duration','Длительность, мин',l.duration??15),
                field('sort_order','Порядок',l.sort_order??next),
                field('status','Статус урока',l.status??'published','select',[['published','Опубликован'],['draft','Черновик']])
            ],saved?'Сохранить урок':'Добавить урок',async data=>{
                await saveLesson(sid,data,l.id);
                history.replaceState(null,'','#'+box.id);location.reload();
            }));
            return details;
        }
        for(const lesson of lessons){
            ready=ready||lesson.status==='published';
            box.append(lessonForm(lesson));
        }
        box.append(lessonForm());
        try{await testBuilder(box,sid);}catch(error){box.append(node('p','Ошибка загрузки тестов — '+error.message));}
    }
    const order=Math.max(0,...sections.map(s=>Number(s.sort_order)||0))+1;
    program.append(form('Новый раздел',[field('title','Название раздела'),field('description','Описание','','textarea'),field('sort_order','Порядок',order)],'Добавить раздел',async data=>{
        if(!data.title.trim())throw Error('Введите название раздела');
        await request(endpoint,{method:'POST',body:{title:data.title.trim(),description:data.description.trim(),sort_order:Number(data.sort_order)}});
        location.reload();
    }));
    if(!document.getElementById('course-tests'))program.querySelector('h2').id='course-tests';
    if(ready){
        const btn=node('button','Опубликовать курс','btn btn-primary');
        const status=node('p','');status.setAttribute('role','alert');btn.type='button';
        btn.onclick=async()=>{
            if(!confirm('Опубликовать курс в каталоге? Сначала убедитесь, что все уроки и тесты готовы.'))return;
            btn.disabled=true;
            try{await publish(id);location.assign('teacher.html#teacher-courses');}
            catch(e){btn.disabled=false;status.textContent=e.message;}
        };
        program.append(btn,status);
    }
    const target=document.getElementById(location.hash.slice(1));
    if(target&&root.contains(target))target.scrollIntoView();
}

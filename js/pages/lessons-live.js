import {request} from '../services/api-client.js';
function el(tag,text,cls=''){
    const n=document.createElement(tag); n.textContent=text; n.className=cls; return n;
}
function link(text,path){
    const a=el('a',text,'btn btn-outline');a.href=path;return a;
}
function checkId(id){
    if(!Number.isSafeInteger(id)||id<1)throw Error('Неверный номер курса или урока');
    return id;
}
export function saveLesson(section,data,id){
    const body={title:data.title.trim(),content:data.content.trim(),practical_task:data.practical_task.trim(),
        duration:Number(data.duration),sort_order:Number(data.sort_order),status:data.status};
    if(!body.title||!body.content)throw Error('Укажите название и содержание урока');
    if(![body.duration,body.sort_order].every(n=>Number.isSafeInteger(n)&&n>0))throw Error('Укажите целые положительные значения длительности и порядка');
    if(id!=null)body.id=checkId(Number(id));
    return request('lessons/index.php?section_id='+checkId(Number(section)),{method:body.id?'PUT':'POST',body});
}
export function publish(id){
    return request('courses/status.php',{method:'PUT',body:{id:checkId(id),status:'published'}});
}
const endpoint=id=>'progress/index.php?course_id='+checkId(id);
export function mark(course,lesson,action){
    return request(endpoint(course),{method:'POST',body:{lesson_id:checkId(lesson),action}});
}
const done=l=>l.is_completed===true||Number(l.is_completed)===1||[l.lesson_status,l.progress_status,l.status].includes('completed');
const locked=l=>l.is_locked===true||Number(l.is_locked)===1;
const lessonId=l=>Number(l.lesson_id??l.id);
export async function outline(root,id,enrolled){
    const box=el('section','','stage3-panel');
    box.append(el('h2','Программа курса'));root.append(box);
    if(!enrolled){
        const data=await request('courses/program.php?course_id='+checkId(id));
        for(const s of data.sections){
            box.append(el('h3',s.title));
            for(const l of s.lessons??[])box.append(el('p',l.title));
            for(const t of s.tests??[])box.append(el('p','Тест · '+t.title));
        }
        return;
    }
    const data=await request(endpoint(id));
    box.append(el('p','Прогресс по урокам — '+data.progress_percent+'%'));
    for(const l of data.lessons){
        const title=l.title??l.lesson_title??'Урок '+lessonId(l);
        const row=el('p','');
        if(locked(l))row.textContent=title+' · Заблокирован';
        else row.append(link((done(l)?'✓ ':'')+title,'lesson.html?course_id='+id+'&lesson_id='+checkId(lessonId(l))));
        box.append(row);
    }
}
export async function lessonPage(root){
    const query=new URLSearchParams(location.search);
    const course=checkId(Number(query.get('course_id')));
    const lesson=checkId(Number(query.get('lesson_id')??query.get('id')));
    const back='course.html?id='+course;
    root.append(link('← Программа курса',back));
    const progress=await request(endpoint(course));
    const item=progress.lessons.find(l=>lessonId(l)===lesson);
    if(!item||locked(item))throw Error('Урок пока недоступен');
    const data=await request(endpoint(course)+'&lesson_id='+lesson);
    const finished=done(item)||done(data);
    const box=el('article','','stage3-panel');
    box.append(el('h1',data.title??item.title??item.lesson_title??'Урок'));
    for(const [label,text] of [['',data.content],['Практическое задание',data.practical_task]]){
        if(!text)continue;
        if(label)box.append(el('h2',label));
        const p=el('p',text);p.style.whiteSpace='pre-wrap';box.append(p);
    }
    root.append(box);
    if(finished){box.append(el('p','Урок завершён'));return;}
    const button=el('button','Завершить урок','btn btn-primary');
    const msg=el('p','');msg.setAttribute('role','status');
    if(![item.lesson_status,item.progress_status,data.lesson_status,item.status].includes('in_progress'))await mark(course,lesson,'start');
    box.append(button,msg);
    button.type='button';
    button.onclick=async()=>{
        button.disabled=true;
        try{
            await mark(course,lesson,'complete');
            location.replace(back);
        }catch(e){
            if(e.status===401)return location.replace('login.html');
            msg.textContent=e.message;button.disabled=false;
        }
    };
}

import {request} from '../services/api-client.js';
function el(tag,text='',cls=''){
    const n=document.createElement(tag);n.textContent=text;n.className=cls;return n;
}
function link(text,path){
    const n=el('a',text,'btn btn-outline');n.href=path;return n;
}
function id(value){
    const n=Number(value);
    if(!Number.isSafeInteger(n)||n<=0)throw Error('Проверьте ссылку на тест');
    return n;
}
const path=n=>'attempts/index.php?attempt_id='+id(n);
export const start=test=>request('attempts/start.php',{method:'POST',body:{test_id:id(test)}});
export const save=(n,answers)=>request(path(n),{method:'PUT',body:{answers}});
export const finish=n=>request(path(n),{method:'POST',body:{}});
export async function available(root,course){
    const data=await request('tests/available.php?course_id='+id(course));
    if(!data.tests.length)return;
    const box=el('section','','stage3-panel');root.append(box);box.append(el('h2','Тесты'));
    for(const t of data.tests){
        const test=t.test_id??t.id;
        box.append(el('h3',t.title??t.test_title??'Тест'));
        if(t.display_status==='locked'){box.append(el('p','Сначала завершите уроки раздела.'));continue;}
        if(t.can_start||t.can_resume||t.display_status==='in_progress'||t.active_attempt_id){
            const b=el('button',t.can_resume||t.active_attempt_id||t.display_status==='in_progress'?'Продолжить тест':'Начать тест','btn btn-primary');
            const msg=el('p');box.append(b,msg);
            b.onclick=async()=>{
                b.disabled=true;
                try{
                    const a=await start(test);
                    location.assign('test.html?course_id='+id(course)+'&attempt_id='+id(a.attempt_id));
                }catch(e){msg.textContent=e.message;b.disabled=false;}
            };
        }else box.append(el('p',t.display_status==='passed'?'Тест пройден':'Новая попытка недоступна'));
    }
    box.append(link('История попыток','results.html'));
}
function result(root,data){
    root.append(el('h2',data.status==='expired'?'Время истекло':Number(data.is_passed)===1?'Тест сдан':'Тест не сдан'));
    if(data.score_percent!=null)root.append(el('p','Результат — '+data.score_percent+'%'));
    if(data.earned_points!=null)root.append(el('p','Баллы — '+data.earned_points+(data.max_points!=null?' из '+data.max_points:'')));
}
export async function historyPage(root){
    root.append(el('h2','История попыток'),link('Мои курсы','student.html'));
    const rows=await request('attempts/history.php');
    if(!rows.length)root.append(el('p','Завершённых попыток пока нет.'));
    for(const t of rows){
        const card=el('section','','stage3-panel');root.append(card);
        card.append(el('h3',(t.test_title??t.title??'Тест')+' · Попытка '+(t.attempt_number??t.attempt_id??t.id)));
        if(t.status==='in_progress')card.append(el('p','В процессе'));else result(card,t);
    }
}
export async function attemptPage(root){
    const query=new URLSearchParams(location.search);
    const course=id(query.get('course_id')),attempt=id(query.get('attempt_id'));
    const back=link('К курсу','course.html?id='+course),history=link('История попыток','results.html');
    root.append(back);
    const data=await request(path(attempt));
    const box=el('section','','stage3-panel');root.append(box);
    function show(d){box.replaceChildren();result(box,d);box.append(history);}
    if(data.status!=='in_progress'){show(data);return;}
    const seconds=Number(data.remaining_seconds);
    if(!Number.isFinite(seconds))throw Error('Сервер не вернул оставшееся время');
    const end=Date.now()+seconds*1000;
    const timer=el('strong'),form=el('form'),status=el('p'),submit=el('button','Завершить тест','btn btn-primary');
    status.setAttribute('role','status');
    box.append(el('h2',data.test_title??data.title??'Тест'),timer,form,status,submit);
    const fields=data.questions.map((q,i)=>{
        const group=el('fieldset');group.style.cssText='margin:18px 0;padding:16px;border:1px solid #dcd9eb;border-radius:12px;min-width:0;overflow-wrap:anywhere';
        group.append(el('legend',(i+1)+'. '+q.question_text));
        form.append(group);
        const selected=(q.selected_options??[]).map(Number);
        for(const o of q.options){
            const label=el('label');label.style.cssText='display:flex;align-items:center;gap:10px;padding:8px;cursor:pointer';
            const input=el('input');input.type=q.question_type==='multiple'?'checkbox':'radio';
            input.name='q'+id(q.id);input.value=id(o.id);input.checked=selected.includes(Number(o.id));
            label.append(input,el('span',o.option_text));group.append(label);
        }
        return {group,q};
    });
    let pending=Promise.resolve(),closing=false,revision=0;
    function stash(){
        const answers=fields.map(({group,q})=>({question_id:id(q.id),selected_options:[...group.querySelectorAll('input:checked')].map(n=>Number(n.value))}));
        const current=++revision;
        status.textContent='Сохраняем ответы…';
        pending=pending.catch(()=>{}).then(()=>save(attempt,answers));
        pending.then(()=>{if(current===revision&&!closing)status.textContent='Ответы сохранены';},e=>{if(current===revision&&!closing)status.textContent=e.message;});
        return pending;
    }
    form.onchange=()=>{if(!closing)stash()};
    async function complete(){
        if(closing)return;
        closing=true;submit.disabled=true;
        fields.forEach(x=>x.group.disabled=true);
        try{
            if(Date.now()<end)await stash();else await pending.catch(()=>{});
            status.textContent='Получаем результат…';
            const d=await finish(attempt);
            clearInterval(interval);show(d);
        }catch(e){
            if(e.status===401)return location.replace('login.html');
            if(Date.now()>=end||e.status===409){
                clearInterval(interval);
                try{const d=await request(path(attempt));if(d.status!=='in_progress'){show(d);return;}}catch{}
            }
            closing=false;submit.disabled=false;status.textContent=e.message;
            if(Date.now()<end)fields.forEach(x=>x.group.disabled=false);
        }
    }
    function tick(){
        const left=Math.max(0,Math.ceil((end-Date.now())/1000));
        timer.textContent='Осталось '+Math.floor(left/60)+':'+String(left%60).padStart(2,'0');
        if(!left){clearInterval(interval);complete();}
    }
    submit.onclick=complete;
    const interval=setInterval(tick,500);tick();
}

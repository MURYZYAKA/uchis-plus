import {request} from '../services/api-client.js';
import {Notifications} from '../core/notifications.js';
const el=(tag,cls='',text='')=>{const n=document.createElement(tag);n.className=cls;n.textContent=text;return n};
const row=()=>el('div','stage3-teacher-row');
function button(text,fn,cls='btn btn-outline'){const b=el('button',cls,text);b.type='button';b.addEventListener('click',async()=>{b.disabled=true;try{await fn();}catch(e){Notifications.error(e.message);}finally{b.disabled=false;}});return b;}
function field(name,label,value='',type='text',options=[]){const wrap=el('label','stage3-teacher-field');wrap.append(el('span','',label));const input=el(type==='textarea'?'textarea':type==='select'?'select':'input');input.name=name;if(type==='select'){for(const [v,t] of options){const o=el('option','',t);o.value=v;input.append(o);}}else if(type!=='textarea')input.type=type;if(type==='checkbox')input.checked=!!value;else input.value=value??'';if(type==='number')input.step='1';wrap.append(input);return wrap;}
function questionEditor(q,index,removeQuestion){const p=el('section','stage3-question-edit');const h=row();h.append(el('h3','',`Вопрос ${index+1}`),button('Удалить вопрос',()=>removeQuestion(p),'btn stage3-danger'));const fields=[field('question_text','Текст вопроса',q.question_text,'textarea'),field('question_type','Тип вопроса',q.question_type??'single','select',[['single','Один правильный ответ'],['multiple','Несколько правильных ответов']]),field('points','Баллы',q.points??1,'number'),field('explanation','Пояснение к ответу',q.explanation,'textarea')];p.append(h,...fields,el('h4','','Варианты ответа'));const options=el('div','stage3-options-edit');function addOption(o={}){const r=el('div','stage3-option-edit');r.append(field('option_text','Текст варианта',o.option_text),field('is_correct','Правильный',Number(o.is_correct)===1,'checkbox'),button('Удалить',()=>r.remove(),'btn stage3-danger'));options.append(r);}for(const o of q.options??[{},{}])addOption(o);p.append(options,button('+ Добавить вариант',()=>{if(options.children.length>=20)throw new Error('Не более 20 вариантов');addOption();}));return p;}
function readQuestion(p){const value=name=>p.querySelector(`[name="${name}"]`).value;return {question_text:value('question_text'),question_type:value('question_type'),points:value('points'),explanation:value('explanation'),options:[...p.querySelectorAll('.stage3-option-edit')].map(r=>({option_text:r.querySelector('[name=option_text]').value,is_correct:r.querySelector('[name=is_correct]').checked}))};}
export function validateQuestions(questions){
    if(!questions.length)throw Error('Добавьте вопрос');
    questions.forEach((q,i)=>{
        q.points=Number(q.points);
        const correct=q.options.filter(o=>o.is_correct).length;
        if(!q.question_text.trim()||q.options.length<2||q.options.some(o=>!o.option_text.trim()))throw Error('Вопрос '+(i+1)+' — заполните текст и минимум два варианта');
        if(!Number.isSafeInteger(q.points)||q.points<1)throw Error('Укажите положительное целое число баллов');
        if(q.question_type==='single'?correct!==1:correct<2)throw Error('Вопрос '+(i+1)+' — проверьте число правильных ответов');
    });
    return questions;
}
export async function saveQuestions(section,test,questions,publish){
    const query='?section_id='+section+'&test_id='+test;
    await request('tests/questions.php'+query,{method:'PUT',body:{questions:validateQuestions(questions)}});
    if(publish)await request('tests/publish.php'+query,{method:'PUT',body:{status:'published'}});
}
function focusTest(id){
    history.replaceState(null,'','#quiz-'+id);
    location.reload();
}
async function renderTest(box,sid,t){
    const id=Number(t.id??t.test_id);
    const panel=el('details','stage3-editor-details');
    panel.id='quiz-'+id;
    const published=t.status==='published';
    panel.append(el('summary','',t.title+' · '+(published?'Опубликован':'Черновик')));
    box.append(panel);
    if(published){panel.append(el('p','','Тест опубликован. Можно вернуться к программе курса.'));return;}
    let loaded=false;
    async function load(){
        if(loaded||!panel.open)return;
        loaded=true;
        const status=el('p','','Загрузка вопросов…');panel.append(status);
        try{
            const data=await request('tests/questions.php?section_id='+sid+'&test_id='+id);
            if(!Array.isArray(data))throw Error('Не удалось прочитать вопросы');
            const list=el('div','stage3-question-list');
            const add=q=>list.append(questionEditor(q,list.children.length,p=>{
                p.remove();[...list.children].forEach((item,i)=>item.querySelector('h3').textContent='Вопрос '+(i+1));
            }));
            if(data.length)data.forEach(add);else add({});
            status.textContent='';
            const actions=row();
            async function save(publish){
                const questions=[...list.children].map(readQuestion);
                const controls=[...panel.querySelectorAll('input,textarea,button,select')];
                controls.forEach(n=>n.disabled=true);
                status.textContent='Сохранение…';
                try{
                    await saveQuestions(sid,id,questions,publish);
                    if(publish){focusTest(id);return;}
                    status.textContent='Вопросы сохранены';
                }catch(e){status.textContent=e.message;throw e;}
                finally{controls.forEach(n=>n.disabled=false);}
            }
            actions.append(button('+ Добавить вопрос',()=>add({})),button('Сохранить вопросы',()=>save(false)),button('Сохранить и опубликовать тест',()=>save(true),'btn btn-primary'));
            panel.append(list,actions,status);
        }catch(e){loaded=false;status.remove();Notifications.error(e.message);}
    }
    panel.ontoggle=load;
    if(location.hash==='#'+panel.id){panel.open=true;await load();panel.scrollIntoView();}
}
export async function testBuilder(box,sid){
    const path='tests/index.php?section_id='+sid;
    const title=el('h3','','Тесты');
    if(!document.getElementById('course-tests'))title.id='course-tests';
    box.append(title);
    const response=await request(path);
    const tests=Array.isArray(response)?response:response.tests;
    for(const test of tests)await renderTest(box,sid,test);
    const d=el('details','stage3-editor-details'),f=el('form','stage3-teacher-form');
    const submit=el('button','btn btn-primary','Создать тест'),msg=el('p');
    d.append(el('summary','','+ Создать тест'),f);box.append(d);
    f.append(field('title','Название теста'),field('description','Описание','','textarea'),field('time_limit','Время, мин',10,'number'),field('passing_score','Проходной балл, %',80,'number'),field('shuffle_questions','Перемешивать вопросы',false,'checkbox'),field('shuffle_answers','Перемешивать ответы',false,'checkbox'),msg,submit);
    f.elements.namedItem('title').required=true;
    f.elements.time_limit.min=1;f.elements.passing_score.min=1;f.elements.passing_score.max=100;
    f.onsubmit=async e=>{
        e.preventDefault();if(submit.disabled)return;
        submit.disabled=true;
        const v=f.elements;
        try{
            const created=await request(path,{method:'POST',body:{title:v.namedItem('title').value.trim(),description:v.description.value.trim(),time_limit:Number(v.time_limit.value),passing_score:Number(v.passing_score.value),shuffle_questions:v.shuffle_questions.checked,shuffle_answers:v.shuffle_answers.checked,show_correct_answers:false}});
            focusTest(created.id);
        }catch(error){msg.textContent=error.message;submit.disabled=false;}
    };
}

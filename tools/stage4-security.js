const roles={guest:'Гость',student:'Студент',teacher:'Преподаватель',admin:'Администратор'};
const key='uchis.access.v1';
const reports={};
try{
    const saved=JSON.parse(sessionStorage.getItem(key)||'{}');
    for(const role of Object.keys(roles))if(saved[role]?.checks)reports[role]=saved[role];
}catch{}
const $=id=>document.getElementById(id);
const run=$('run'),download=$('download');
function summary(){
    const available=Object.keys(roles).filter(r=>reports[r]);
    download.disabled=!available.length;
    $('saved').textContent=available.length?'В отчёте — '+available.map(r=>roles[r]).join(', '):'';
}
function render(check){
    const row=document.createElement('section'),info=document.createElement('div'),detail=document.createElement('small'),mark=document.createElement('strong');
    info.textContent=check.name;detail.textContent=check.detail;info.append(detail);
    mark.textContent={pass:'Пройдено',fail:'Ошибка',skip:'Пропущено'}[check.result];
    mark.className=check.result;row.append(info,mark);$('results').append(row);
}
async function call(path,method='GET'){
    const controller=new AbortController();
    const timer=setTimeout(()=>controller.abort(),10000);
    try{
        const res=await fetch('./api/'+path,{method,signal:controller.signal,credentials:'same-origin',cache:'no-store',redirect:'error',
          headers:method==='GET'?{Accept:'application/json'}:{Accept:'application/json','Content-Type':'application/json'},
          body:method==='GET'?undefined:'{}'});
        return {code:res.status,json:await res.json().catch(()=>null)};
    }finally{clearTimeout(timer);}
}
function clean(o){
    return !o||typeof o!=='object'||Object.entries(o).every(([k,v])=>!['password','password_hash','password_salt','is_correct','correct_options','correct_answers'].includes(k)&&clean(v));
}
function roleOf(res){
    if(res.code===401&&res.json?.success===false)return 'guest';
    const u=res.json?.data?.user??res.json?.data;
    if(res.code===200&&res.json?.success===true&&Object.hasOwn(roles,u?.role)&&u.role!=='guest')return u.role;
    throw Error('Не удалось определить роль. Проверьте auth/me.php. HTTP '+res.code);
}
async function check(){
    run.disabled=download.disabled=true;
    $('results').replaceChildren();$('role').textContent='';$('summary').textContent='Проверяем сессию…';
    const checks=[];
    function add(name,result,detail){const c={name,result,detail};checks.push(c);render(c);}
    try{
        const first=await call('auth/me.php'),role=roleOf(first);
        $('role').textContent='Текущая роль — '+roles[role];
        const gate=role==='guest'?401:403;
        const admin=role==='admin',staff=admin||role==='teacher';
        add('Сессия и отсутствие пароля в ответе',clean(first.json)?'pass':'fail','auth/me.php · HTTP '+first.code);
        async function expect(name,path,code,validate=()=>true,method='GET'){
            const label=method+' '+path.split('?')[0];
            try{
                const r=await call(path,method);
                const http=r.code===code,valid=r.json?.success===(code===200);
                const ok=http&&valid&&validate(r.json.data);
                add(name,ok?'pass':'fail',label+' · ожидался '+code+', получен '+r.code+(!valid?' · проверьте JSON и success':http&&!ok?' · проверьте содержимое ответа':''));
                return ok?r.json.data:null;
            }catch{add(name,'fail',label+' · запрос или проверка ответа не выполнены');return null;}
        }
        await expect('Получение CSRF-токена','auth/csrf.php',200,d=>/^[a-f0-9]{64}$/i.test(d?.csrf_token));
        if(role==='guest')await expect('Отказ в регистрации без CSRF-токена','auth/register.php',403,()=>true,'POST');
        const rows=await expect('Каталог содержит только опубликованные курсы','courses/index.php',200,d=>Array.isArray(d)&&d.every(c=>c.status==='published')&&clean(d));
        const firstId=Number(rows?.[0]?.id);
        if(Number.isSafeInteger(firstId)&&firstId>0){
            await expect('Программа без текстов уроков и ключей ответов','courses/program.php?course_id='+firstId,200,d=>Array.isArray(d?.sections)&&clean(d)&&d.sections.every(s=>Array.isArray(s.lessons)&&s.lessons.every(l=>!Object.hasOwn(l,'content'))));
        }else add('Публичная программа','skip','Нет доступного курса для проверки');
        await expect('Статистика администратора','admin/dashboard.php',admin?200:gate);
        await expect('Журнал действий','admin/logs.php?limit=1',admin?200:gate);
        await expect('Список пользователей','users/index.php',admin?200:gate,d=>!admin||clean(d));
        await expect('Отчёты преподавателя и администратора','reports/index.php',staff?200:gate);
        if(role==='student'||role==='guest'){
            await expect('Записи на курсы','enrollments/my.php',role==='student'?200:401);
            await expect('История попыток','attempts/history.php',role==='student'?200:401);
        }
        const last=await call('auth/me.php');
        const uid=r=>r.json?.data?.user?.id??r.json?.data?.id;
        if(roleOf(last)!==role||uid(last)!==uid(first))throw Error('Сессия изменилась во время проверки. Повторите запуск.');
        reports[role]={role,time:new Date().toISOString(),checks};
        let warning='';
        try{sessionStorage.setItem(key,JSON.stringify(reports));}catch{warning=' Скачайте отчёт до перезагрузки.';}
        const n=k=>checks.filter(c=>c.result===k).length;
        $('summary').textContent='Пройдено '+n('pass')+' · Ошибок '+n('fail')+' · Пропущено '+n('skip')+warning;
    }catch(error){$('summary').textContent=error.message+' Проверьте Apache и MySQL.';}
    finally{run.disabled=false;summary();}
}
run.onclick=check;
download.onclick=()=>{
    const blob=new Blob([JSON.stringify({stage:'4.9',reports},null,2)],{type:'application/json'});
    const a=document.createElement('a');a.href=URL.createObjectURL(blob);a.download='stage4-access-results.json';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),2000);
};
summary();

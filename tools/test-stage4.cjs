'use strict';
const fs=require('node:fs'),path=require('node:path'),os=require('node:os');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'..'),file=p=>path.join(root,p);
const read=p=>fs.readFileSync(file(p),'utf8').replace(/^\uFEFF/,'');
const report={created:new Date().toISOString(),node:process.version,checks:[]};
function record(group,name,status,detail=''){
    report.checks.push({group,name,status,detail});
    if(status!=='PASS')console.log(status,group,name,detail);
}
function test(group,name,ok,detail=''){record(group,name,ok?'PASS':'FAIL',detail);}
function walk(dir,ext){
    if(!fs.existsSync(file(dir)))return [];
    return fs.readdirSync(file(dir),{withFileTypes:true}).flatMap(e=>{
        const f=dir+'/'+e.name;
        return e.isDirectory()?walk(f,ext):e.isFile()&&f.endsWith(ext)?[f]:[];
    });
}
function run(cmd,args,input){
    return spawnSync(cmd,args,{cwd:root,encoding:'utf8',input,timeout:30000,windowsHide:true});
}
function detail(r){
    return String(r.error?.message||r.stderr||r.stdout||'').replaceAll(root,'.').slice(0,420);
}
function structure(){
    const pages=['index.html',...'login register student teacher admin admin-courses course-editor course lesson roles logs reports results test test-editor'.split(' ').map(p=>'pages/'+p+'.html')];
    for(const p of pages){
        let ok=false;
        if(fs.existsSync(file(p))){
            const scripts=read(p).replace(/<!--[\s\S]*?-->/g,'').match(/<script\b[^>]*>/gi)||[];
            const connected=scripts.filter(t=>{
                const src=t.match(/\bsrc\s*=\s*["']([^"']+)["']/i)?.[1];
                return src&&path.resolve(path.dirname(file(p)),src.split(/[?#]/)[0])===file('js/app.js');
            });
            ok=connected.length===1&&/\btype\s*=\s*["']module["']/i.test(connected[0]);
        }
        test('HTML',p,ok,ok?'':'Проверьте подключение js/app.js как модуля');
    }
    const assets=['js/app.js','tools/stage4-security.js','stage4-security.html',...'auth-stage3 student-stage3 teacher-stage3 management-live catalog'.split(' ').map(n=>'css/'+n+'.css')];
    for(const p of assets)test('Файлы',p,fs.existsSync(file(p)));
    const endpoints='index auth/csrf auth/login auth/logout auth/register auth/me courses/categories courses/index courses/create courses/detail courses/my courses/program courses/status courses/update enrollments/index enrollments/my sections/index lessons/index progress/index tests/available tests/index tests/publish tests/questions attempts/history attempts/index attempts/start users/index users/role users/roles users/status admin/courses admin/dashboard admin/logs reports/index reports/results reports/students';
    for(const url of endpoints.split(' ')){
        const p='api/'+url+'.php';test('Файлы API',p,fs.existsSync(file(p)));
    }
    for(const p of [...walk('js','.js'),'tools/stage4-security.js']){
        if(!fs.existsSync(file(p)))continue;
        const code=read(p),r=run(process.execPath,['--input-type=module','--check'],code);
        test('JS',p,r.status===0,r.status===0?'':detail(r));
        for(const m of code.matchAll(/(?:\bfrom\s*|\bimport\s*\(\s*|\bimport\s*)['"](\.[^'"]+)['"]/g)){
            const dep=m[1].split(/[?#]/)[0];
            test('Импорт',p+' → '+dep,fs.existsSync(path.resolve(path.dirname(file(p)),dep)));
        }
    }
    const xampp=path.resolve(root,'../../php/php.exe');
    const php=process.env.PHP_BIN||(fs.existsSync(xampp)?xampp:'php');
    const files=walk('api','.php');
    if(run(php,['-v']).status!==0)record('PHP','PHP CLI','SKIP','Укажите путь в PHP_BIN');
    else if(!files.length)record('PHP','Папка api','FAIL');
    else for(const p of files){
        const r=run(php,['-l',file(p)]);
        test('PHP',p,r.status===0,r.status===0?'':detail(r));
    }
}
function simulated(){
    const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'uchis-check-'));
    try{
        fs.writeFileSync(path.join(tmp,'package.json'),'{"type":"module"}');
        for(const p of walk('js','.js')){
            const dest=path.join(tmp,p);fs.mkdirSync(path.dirname(dest),{recursive:true});fs.copyFileSync(file(p),dest);
        }
        for(const [key,name] of Object.entries({checks:'Сессия и каталог',check5:'Уроки и прогресс',check6:'Вопросы и попытки',check8:'Панель, роли и отчёты'})){
            const target=path.join(tmp,key+'.mjs');
            fs.copyFileSync(file('tools/stage4/'+key+'.mjs'),target);
            const r=run(process.execPath,[target]);
            test('Имитация API',name,r.status===0,r.status===0?'':detail(r).replaceAll(tmp,'<temp>'));
        }
    }finally{fs.rmSync(tmp,{recursive:true,force:true});}
}
function access(){
    const manifest=require('./stage4/manifest.json');
    let reports={};
    const p='docs/stage4-access-results.json';
    if(fs.existsSync(file(p))){
        try{
            const doc=JSON.parse(read(p));
            if(doc.stage!=='4.9'||!doc.reports)throw Error();
            reports=doc.reports;
        }catch{record('Браузер',p,'FAIL','Неверный формат отчёта 4.9');}
    }else console.log('Нет '+p+' — выполните шаг 4.9 и повторите запуск.');
    report.accessTimes={};
    for(const [role,names] of Object.entries(manifest)){
        const data=reports[role],group='Доступ · '+role;
        if(data?.role!==role||!Array.isArray(data.checks)){
            record(group,'Нет отчёта','SKIP','Не подтверждено проверок — '+names.length);continue;
        }
        report.accessTimes[role]=data.time;
        for(const name of names){
            const matches=data.checks.filter(c=>c.name===name);
            const c=matches[0];
            const status=matches.length===0?'SKIP':matches.length>1?'FAIL':({pass:'PASS',fail:'FAIL',skip:'SKIP'}[c.result]||'FAIL');
            record(group,name,status,c?.detail||'Нет данных');
        }
    }
}
async function live(){
    const base='http://localhost/education-platform/api/';
    report.base=base;
    const cases=[
        ['index.php',200,()=>true],
        ['auth/csrf.php',200,d=>/^[a-f0-9]{64}$/i.test(d?.csrf_token)],
        ['auth/me.php',401,()=>true],
        ['courses/categories.php',200,d=>Array.isArray(d)&&d.length>0],
        ['courses/index.php',200,d=>Array.isArray(d)&&d.every(c=>c.status==='published')]
    ];
    for(const [p,expected,verify] of cases){
        try{
            const r=await fetch(base+p,{redirect:'error',signal:AbortSignal.timeout(6000)});
            const j=await r.json().catch(()=>null);
            const ok=r.status===expected&&j?.success===(expected===200)&&verify(j.data);
            test('XAMPP · GET',p,ok,'HTTP '+r.status+' / ожидается '+expected+(ok?'':' · проверьте JSON'));
        }catch{record('XAMPP · GET',p,'FAIL','Нет ответа. Проверьте Apache и адрес '+base);}
    }
}
function write(){
    const rows=report.checks;
    const counts=rs=>['PASS','FAIL','SKIP'].map(s=>rs.filter(x=>x.status===s).length);
    const [pass,fail,skip]=counts(rows);
    report.totals={pass,fail,skip};
    const md=['# Учись+ — протокол этапа 4','',report.created+' · Node '+report.node,'',
    'Локальные GET-запросы выполнены без авторизации. Результаты по ролям импортированы из отчёта 4.9. Проверки с имитацией API не обращаются к MySQL.','',
    '| Группа | Пройдено | Ошибок | Пропущено |','|---|---:|---:|---:|'];
    for(const group of new Set(rows.map(r=>r.group))){
        const numbers=counts(rows.filter(r=>r.group===group));
        md.push('| '+group+' | '+numbers.join(' | ')+' |');console.log(group,numbers.join(' / '));
    }
    md.push('','Одна пропущенная группа без отчёта означает отсутствие всех проверок этой роли.','');
    for(const [role,time] of Object.entries(report.accessTimes||{}))md.push('- '+role+' — '+time);
    md.push('','## Замечания','');
    if(!fail&&!skip)md.push('В выполненных проверках ошибок нет.');
    for(const c of rows.filter(c=>c.status!=='PASS'))md.push('- '+[c.status,c.group,c.name,c.detail].join(' · ').replace(/[\r\n]/g,' '));
    md.push('','## Отдельная проверка на реальной БД','','Отдельно приложите подтверждение создания курса, прохождения уроков, неверных и верных ответов, истечения времени, повторной отправки и запрета доступа к чужим результатам. Этот скрипт не выполняет данные сценарии в MySQL.');
    fs.mkdirSync(file('docs'),{recursive:true});
    fs.writeFileSync(file('docs/stage4-test-results.json'),JSON.stringify(report,null,2));
    fs.writeFileSync(file('docs/stage4-test-protocol.md'),md.join('\n')+'\n');
    console.log('Passed: '+pass+'\nFailed: '+fail+'\nSkipped: '+skip+'\nReport: docs/stage4-test-protocol.md');
    process.exitCode=fail?1:skip?2:0;
}
(async()=>{
    console.log('Учись+ · этап 4 · Пройдено / Ошибки / Пропущено');
    for(const step of [structure,simulated,access,live]){
        try{await step();}catch(e){record('Запуск',step.name,'FAIL',e.message);}
    }
    write();
})();

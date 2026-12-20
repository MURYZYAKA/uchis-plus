'use strict';
const fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'..');
const file=p=>path.join(root,p);
const read=p=>fs.readFileSync(file(p),'utf8').replace(/^\uFEFF/,'');
const exists=p=>fs.existsSync(file(p));
const write=(p,text)=>{if(!exists(p)||read(p)!==text)fs.writeFileSync(file(p),text,'utf8')};
function sqlPaths(dir=''){
  return fs.readdirSync(file(dir),{withFileTypes:true}).flatMap(x=>{
    if(x.name.startsWith('.')||['node_modules','vendor','uploads','storage','backups'].includes(x.name))return [];
    const key=dir?dir+'/'+x.name:x.name;
    return x.isDirectory()?sqlPaths(key):x.isFile()&&/\.sql$/i.test(key)?[key]:[];
  });
}
function prepare(){
  for(const p of ['index.html','api/index.php','docs/stage4-guide.md','docs/stage4-test-results.json','docs/stage4-test-protocol.md']){
    if(!exists(p))throw Error('Не найден '+p+'. Проверьте корень проекта и запуск шага 4.10.');
  }
  const data=JSON.parse(read('docs/stage4-test-results.json'));
  const groups=new Map(),totals=[0,0,0];
  for(const c of data.checks){
    const i=['PASS','FAIL','SKIP'].indexOf(c.status);
    if(i<0)throw Error('Неизвестный статус проверки.');
    if(!groups.has(c.group))groups.set(c.group,[0,0,0]);
    groups.get(c.group)[i]++;totals[i]++;
  }
  if(!['pass','fail','skip'].every((k,i)=>data.totals[k]===totals[i]))throw Error('Итоги отчёта расходятся с проверками. Повторите шаг 4.10.');
  const result='Пройдено — '+totals[0]+'. Ошибок — '+totals[1]+'. Пропущено — '+totals[2]+'.';
  const skip=['guest','student','teacher','admin'].filter(r=>groups.get('Доступ · '+r)?.[2]);
  const note=skip.length===4&&skip.every(r=>groups.get('Доступ · '+r)[0]===0&&groups.get('Доступ · '+r)[1]===0)
    ?'В отчёте отсутствует подтверждение четырёх групп доступа. Они охватывают 37 проверок для гостя, студента, преподавателя и администратора. Эти проверки не включены в число пройденных.'
    :'Подробности проверки прав доступа и пропусков приведены в протоколе.';
  const summary=['# Учись+ · итоги проверки интеграции','', 'Дата запуска — '+data.created+'. Среда — Node.js '+data.node+'.','',result,'',note,'',
    '| Группа | Пройдено | Ошибок | Пропущено |','|---|---:|---:|---:|',
    ...[...groups].map(([key,v])=>'| '+key+' | '+v.join(' | ')+' |'),'',
    '## Как читать результаты','',
    'Проверка HTML, синтаксиса и импортов подтверждает структуру файлов. Группа «Имитация API» проверяет клиентскую логику на тестовых ответах. Группа XAMPP обращается к локальному серверу без входа. Пропущенные группы не считаются успешными.','',
    'При ручной проверке на локальном стенде подтверждён основной сценарий обучения от записи до сохранения результата. Отдельные доказательства истечения времени, повторной отправки завершённой попытки, отсутствия ключей до завершения и запрета чтения чужого результата в этот автоматический прогон не входят.','',
    '[Подробный протокол](stage4-test-protocol.md) · [Результаты JSON](stage4-test-results.json) · [Сценарий демонстрации](stage4-guide.md)',''].join('\n');
  const sql=sqlPaths().sort();
  const sqlText=sql.length?sql.map(p=>'- ['+p+']('+p.split('/').map(encodeURIComponent).join('/')+')').join('\n'):'SQL-файлы не найдены. Для чистого развёртывания требуется добавить схему и начальные данные.';
  const open='<!-- uchis-stage4-start -->',close='<!-- uchis-stage4-end -->';
  const previous=exists('README.md')?read('README.md'):'';
  let tail=previous;
  if(previous.includes(open)||previous.includes(close)){
    if(!previous.startsWith(open)||!previous.includes(close))throw Error('Проверьте границы блока этапа 4 в README. Файл не изменён.');
    tail=previous.slice(previous.indexOf(close)+close.length).trimStart();
  }else if(previous.trim())tail='## Материалы предыдущих этапов\n\nНиже сохранена история разработки. Для запуска текущей версии используйте инструкцию этапа 4.\n\n'+previous;
  const intro=[open,'# Учись+ · образовательная платформа','',
    'Практическое задание № 5. Этап 4 — интеграция интерфейса с PHP API и MySQL/MariaDB.','',
    'Студент записывается на курс, проходит уроки и тесты. Преподаватель создаёт и публикует материалы, просматривает успеваемость. Администратор управляет пользователями и видимостью курсов, просматривает журнал действий.','',
    'Интерфейс использует HTML, CSS, JavaScript и Fetch. PHP обрабатывает запросы, проверяет сессию, рассчитывает баллы и сохраняет результаты в БД.','',
    '## Запуск','',
    'Поместите проект в `C:\\xampp\\htdocs\\education-platform`, запустите Apache и MySQL, импортируйте схему с начальными данными и настройте `api/config/database.php`. Откройте [Учись+](http://localhost/education-platform/).','',
    '**[Инструкция по установке, учебные аккаунты и сценарий демонстрации](docs/stage4-guide.md)**','',
    '### SQL-файлы в локальном проекте','',sqlText,'',
    '## Проверки этапа 4','',result,'',note,'',
    '[Сводка](docs/stage4-summary.md) · [Протокол](docs/stage4-test-protocol.md) · [Результаты JSON](docs/stage4-test-results.json)','',close,''].join('\n');
  write('docs/stage4-summary.md',summary);
  write('README.md',intro+(tail?'\n'+tail:''));
  console.log(result);
  console.log('Готово: README.md, docs/stage4-summary.md');
  if(sql.length)console.log('Проверьте наличие в Git схемы и начальных данных:',sql.join(', '));
  else console.warn('ВНИМАНИЕ: нет SQL-схемы. Чистая установка из репозитория пока не подтверждена.');
}
try{prepare();}catch(e){console.error(e.message);process.exitCode=1;}

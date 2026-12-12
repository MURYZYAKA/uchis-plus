'use strict';
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const reportPath = path.join(root, 'docs', 'stage3-test-results.json');
const readmePath = path.join(root, 'README.md');
const read = p => fs.readFileSync(p, 'utf8').replace(/^\uFEFF/, '');
const write = (p, s) => fs.writeFileSync(p, s, 'utf8');
const md = s => String(s ?? '').replace(/\|/g, '\\|').replace(/[\r\n]+/g, ' ');
try {
    const r = JSON.parse(read(reportPath));
    if (!Array.isArray(r.results) || !r.results.length || r.results.some(x => typeof x.name !== 'string' || typeof x.passed !== 'boolean')) throw new Error('Некорректный список проверок.');
    const passed = r.results.filter(x => x.passed).length;
    if (r.total !== r.results.length || r.passed !== passed || r.failed !== r.total - passed) throw new Error('Итоговые счётчики не совпадают с проверками.');
    const groups = [['Синтаксис JavaScript','JS syntax:'], ['JSON','JSON:'], ['Подключение HTML','HTML connection:'], ['Бизнес-логика и прочие проверки',null]];
    const groupRows = groups.map(([name,prefix]) => {
        const items = r.results.filter(x => prefix ? x.name.startsWith(prefix) : !groups.some(([,p])=>p && x.name.startsWith(p)));
        return `| ${name} | ${items.length} | ${items.filter(x=>x.passed).length} | ${items.filter(x=>!x.passed).length} |`;
    }).join('\n');
    const lines = r.results.map((x,i)=>`| ${i+1} | ${md(x.name)} | ${x.passed?'PASS':'FAIL'} | ${md(x.error)} |`).join('\n');
    const protocol = `# Учись+ — протокол автоматизированного тестирования, этап 3\n\nДата запуска (UTC): ${md(r.date)}. Node.js: ${md(r.node)}.\n\nИсточник: [фактический отчёт](stage3-test-results.json), созданный командой \`node tools/test-stage3.cjs\`.\n\nОбласть проверки: синтаксис JS, исходные JSON, подключения HTML, бизнес-логика на временной копии данных с имитацией localStorage и fetch. Браузер, PHP и MySQL этим скриптом не тестируются.\n\n| Группа | Всего | Пройдено | Ошибок |\n|---|---:|---:|---:|\n${groupRows}\n| **Итого** | **${r.total}** | **${r.passed}** | **${r.failed}** |\n\nИтог: ${r.failed===0?'все автоматизированные проверки пройдены':'обнаружены ошибки, требуется исправление'}.\n\n## Подробные результаты\n\n| № | Проверка | Результат | Ошибка |\n|---:|---|---|---|\n${lines}\n\n## Ручные проверки\n\nСм. [чек-лист браузера](stage3-browser-checklist.md). Автоматические проверки не подтверждают полное прохождение ручных сценариев и безопасность реальной системы.\n`;
    let readme = read(readmePath);
    // Preserve existing documentation and only update exact known obsolete phrases.
    readme = readme.replace('На данном этапе перечисленные функции реализованы на уровне API. HTML-страницы ещё предстоит подключить к серверным запросам на последующих этапах.', 'Серверные функции реализованы на втором этапе. На третьем этапе добавлен интерактивный интерфейс на демонстрационных данных; подключение к реальному API запланировано на четвёртый этап.');
    readme = readme.replace('| JavaScript | Запланированная интерактивность и интеграция интерфейса с API |','| JavaScript | Клиентская логика, ES-модули, Fetch, localStorage; интеграция с API на этапе 4 |');
    readme = readme.replace('| 3 | JavaScript, интерактивные компоненты и работа с тестовыми JSON-данными | Запланирован |', `| 3 | JavaScript, интерактивные компоненты и работа с тестовыми JSON-данными | Реализован; автоматические проверки ${r.passed}/${r.total}, ручная проверка по чек-листу |`);
    const start='<!-- STAGE3-DOCS-START -->', end='<!-- STAGE3-DOCS-END -->';
    if(readme.includes(start)!==readme.includes(end)) throw new Error('Повреждены маркеры раздела этапа 3 в README.');
    const section=`${start}\n## Этап 3 — запуск интерактивного фронтенда\n\nКлиентская часть работает в режиме mock: 12 JSON-коллекций, ES-модули JavaScript и localStorage. Серверное API второго этапа сохранено, интеграция предстоит на этапе 4.\n\nЗапустите Apache в XAMPP и откройте http://localhost/education-platform/. Для этого режима MySQL не нужен. Node.js требуется только для локального тестирования, установка npm-зависимостей не нужна.\n\nНовые директории: \`data/\` — исходные JSON; \`js/core/\` — настройки, хранилище, валидация и утилиты; \`js/services/\` — сервисы бизнес-логики; \`js/pages/\` — контроллеры страниц; \`tools/\` — скрипты; \`docs/\` — отчёты. Точка входа — \`js/app.js\`.\n\nДемонстрационные аккаунты: студент \`student@example.com\` / \`Test12345!\`, преподаватель \`teacher@example.com\` / \`Teacher12345\`, администратор \`admin@example.com\` / \`Admin12345\`. Не используйте реальные пароли.\n\nЗапуск проверок: \`node tools/test-stage3.cjs\`. Последний зафиксированный результат: **${r.passed}/${r.total}**, ошибок: **${r.failed}**. Отчёт создаётся в \`docs/stage3-test-results.json\`. Для обновления протокола и этого раздела выполните \`node tools/finalize-stage3-docs.cjs\`.\n\n- [Краткий отчёт, инструкция и демонстрация](docs/stage3-report.md)\n- [Протокол автоматизированных проверок](docs/stage3-test-protocol.md)\n- [Фактические результаты JSON](docs/stage3-test-results.json)\n- [Чек-лист браузерных проверок](docs/stage3-browser-checklist.md)\n\n**Ограничения:** mock-авторизация, клиентский таймер, ответы и localStorage не обеспечивают реальную безопасность; данные не синхронизируются между устройствами. Полная ручная проверка интерфейса остаётся по чек-листу. Для проверки чистого состояния используйте отдельный профиль браузера.\n${end}`;
    if(readme.includes(start)) {const a=readme.indexOf(start),b=readme.indexOf(end,a);if(b<0)throw new Error('Неверный порядок маркеров README.');readme=readme.slice(0,a)+section+readme.slice(b+end.length);}
    else readme=readme.trimEnd()+'\n\n'+section+'\n';
    write(path.join(root,'docs','stage3-test-protocol.md'),protocol);
    write(readmePath,readme);
    console.log(`Total: ${r.total}\nPassed: ${r.passed}\nFailed: ${r.failed}\nUpdated: README.md\nCreated: docs/stage3-test-protocol.md`);
    if(r.failed)process.exitCode=1;
} catch(e){console.error('ERROR: '+e.message);process.exitCode=1;}

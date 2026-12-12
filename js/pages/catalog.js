import { CourseService } from '../services/course-service.js';
import { Utils } from '../core/utils.js';
import { Notifications } from '../core/notifications.js';

function element(tag, className = '', text = '') {
    const node = document.createElement(tag);
    if (className) node.className = className;
    node.textContent = text;
    return node;
}

function plural(count, forms) {
    const last = count % 10;
    const lastTwo = count % 100;
    if (lastTwo >= 11 && lastTwo <= 14) return forms[2];
    if (last === 1) return forms[0];
    if (last >= 2 && last <= 4) return forms[1];
    return forms[2];
}

function createCard(course, testCount) {
    const covers = {
        1: ['programming', 'HTML / CSS'],
        2: ['programming', 'JavaScript'],
        3: ['database', 'SQL'],
        4: ['design', 'UI / UX'],
        5: ['programming', 'PHP'],
        6: ['catalog-other', 'Безопасность']
    };
    const categoryStyles = { 1: 'programming', 2: 'design', 3: 'database' };
    const [style, label] = covers[course.id] ?? [categoryStyles[course.category_id] ?? 'catalog-other', course.category_name];
    const card = element('article', 'course-card');
    card.append(element('div', 'course-image ' + style, label));
    const content = element('div', 'course-content');
    content.append(
        element('span', 'course-category', course.category_name),
        element('h3', '', course.title),
        element('p', '', course.description),
        element('div', 'catalog-teacher', 'Преподаватель: ' + course.teacher_name),
        element('div', 'catalog-level', Utils.getLevelName(course.level))
    );
    const info = element('div', 'course-info catalog-info');
    info.append(
        element('span', '', `${course.lessons_count} ${plural(course.lessons_count, ['урок', 'урока', 'уроков'])}`),
        element('span', '', `${testCount} ${plural(testCount, ['тест', 'теста', 'тестов'])}`),
        element('span', '', Utils.formatDuration(course.duration))
    );
    const link = element('a', 'btn btn-primary', 'Подробнее');
    link.href = new URL('../../pages/course.html?id=' + encodeURIComponent(course.id), import.meta.url).href;
    content.append(info, link);
    card.append(content);
    return card;
}

function selectControl(labelText, options) {
    const label = element('label', 'catalog-field', labelText);
    const select = element('select', 'catalog-select');
    for (const [value, text] of options) {
        const option = element('option', '', text);
        option.value = value;
        select.append(option);
    }
    label.append(select);
    return { label, select };
}

export async function initCatalog(root) {
    const grid = root.querySelector('.course-grid');
    const search = root.querySelector('.search-input');
    const categories = root.querySelector('.categories');
    if (!grid || !search || !categories || root.dataset.catalogReady) return;
    root.dataset.catalogReady = 'true';

    const stylesheet = element('link');
    stylesheet.rel = 'stylesheet';
    stylesheet.href = new URL('../../css/catalog.css', import.meta.url).href;
    document.head.append(stylesheet);

    const status = element('p', 'catalog-status', 'Загрузка курсов…');
    status.setAttribute('role', 'status');
    grid.before(status);
    grid.replaceChildren();
    grid.setAttribute('aria-busy', 'true');

    const level = selectControl('Уровень сложности', [
        ['all', 'Все уровни'], ['beginner', 'Начальный'],
        ['intermediate', 'Средний'], ['advanced', 'Продвинутый']
    ]);
    const sort = selectControl('Сортировка', [
        ['newest', 'Сначала новые'], ['oldest', 'Сначала старые'],
        ['title', 'По названию (А–Я)'], ['duration', 'По длительности']
    ]);
    const reset = element('button', 'btn btn-outline catalog-reset', 'Сбросить фильтры');
    reset.type = 'button';
    const toolbar = element('div', 'catalog-toolbar');
    toolbar.append(level.label, sort.label, reset);
    status.before(toolbar);
    let categoryId = 'all';
    let renderVersion = 0;
    const buttons = [];
    const testCounts = new Map();

    function updateButtons() {
        for (const button of buttons) {
            const active = button.dataset.categoryId === categoryId;
            button.classList.toggle('active', active);
            button.setAttribute('aria-pressed', String(active));
        }
    }

    async function render() {
        const version = ++renderVersion;
        grid.setAttribute('aria-busy', 'true');
        try {
            const courses = await CourseService.getPublished({
                search: search.value,
                category_id: categoryId,
                level: level.select.value,
                sort: sort.select.value
            });
            if (version !== renderVersion) return;
            status.textContent = `Найдено: ${courses.length} ${plural(courses.length, ['курс', 'курса', 'курсов'])}`;
            grid.replaceChildren(...courses.map(course => createCard(course, testCounts.get(course.id) ?? 0)));
            if (!courses.length) {
                grid.append(element('p', 'catalog-empty', 'Курсы не найдены. Измените условия поиска или сбросьте фильтры.'));
            }
        } catch (error) {
            if (version !== renderVersion) return;
            grid.replaceChildren();
            status.textContent = 'Не удалось загрузить курсы. Обновите страницу.';
            console.error(error);
            Notifications.error('Ошибка загрузки каталога');
        } finally {
            if (version === renderVersion) grid.setAttribute('aria-busy', 'false');
        }
    }

    try {
        const [items, courses] = await Promise.all([CourseService.getCategories(), CourseService.getPublished()]);
        await Promise.all(courses.map(async course => {
            const sections = await CourseService.getProgram(course.id);
            testCounts.set(course.id, sections.reduce((total, section) => total + section.tests.length, 0));
        }));
        categories.replaceChildren();
        for (const item of [{ id: 'all', name: 'Все курсы' }, ...items]) {
            const button = element('button', 'category', item.name);
            button.type = 'button';
            button.dataset.categoryId = String(item.id);
            button.addEventListener('click', () => {
                categoryId = button.dataset.categoryId;
                updateButtons();
                render();
            });
            categories.append(button);
            buttons.push(button);
        }
        updateButtons();
        search.addEventListener('input', render);
        level.select.addEventListener('change', render);
        sort.select.addEventListener('change', render);
        reset.addEventListener('click', () => {
            categoryId = 'all';
            search.value = '';
            level.select.value = 'all';
            sort.select.value = 'newest';
            updateButtons();
            render();
        });
        await render();
    } catch (error) {
        grid.setAttribute('aria-busy', 'false');
        status.textContent = 'Не удалось загрузить каталог. Проверьте JSON-файлы и обновите страницу.';
        console.error(error);
        Notifications.error('Ошибка загрузки каталога');
    }
}

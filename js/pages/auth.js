import { CONFIG } from '../core/config.js';
import { AuthService } from '../services/auth-service.js';
import { Utils } from '../core/utils.js';
import { Notifications } from '../core/notifications.js';

const base = new URL('../../', import.meta.url);
const url = path => new URL(path, base).href;
const cabinet = role => url(`pages/${role}.html`);
const protectedPages = {
    'student.html': ['student'], 'lesson.html': ['student'], 'test.html': ['student'], 'results.html': ['student'],
    'teacher.html': ['teacher'], 'course-editor.html': ['teacher', 'admin'], 'test-editor.html': ['teacher', 'admin'],
    'reports.html': ['teacher', 'admin'], 'admin.html': ['admin'], 'admin-courses.html': ['admin'],
    'roles.html': ['admin'], 'logs.html': ['admin']
};
function el(tag, className = '', text = '') {
    const node = document.createElement(tag);
    if (className) node.className = className;
    node.textContent = text;
    return node;
}
function addStyles() {
    if (document.getElementById('stage3-auth-css')) return;
    const css = el('link'); css.id = 'stage3-auth-css'; css.rel = 'stylesheet';
    css.href = url('css/auth-stage3.css'); document.head.append(css);
}
function link(text, href, classes = '') {
    const anchor = el('a', classes, text); anchor.href = href; return anchor;
}
function renderHeader(user) {
    if (!user) return;
    const header = document.querySelector('header');
    if (!header) return;
    let target = header.querySelector('.auth-buttons');
    if (!target) {
        target = el('div', 'auth-buttons');
        (header.querySelector('.header-content') ?? header).append(target);
    }
    const identity = el('span', 'stage3-identity', `${user.fullname} · ${Utils.getRoleName(user.role)}`);
    const logout = el('button', 'btn btn-outline', 'Выйти'); logout.type = 'button';
    target.replaceChildren(identity, link('Личный кабинет', cabinet(user.role), 'btn btn-primary'), logout);
}

// Делегирование работает и в редакторах без тега header.
let leaving = false;
document.addEventListener('click', async event => {
    const link = event.target.closest('a,button,[data-logout],[role="button"]');
    if (!link) return;
    const label = (link.getAttribute('aria-label') || link.textContent.trim() || link.title).replace(/^[^а-яёa-z]+/i,'').trim();
    if (!link.matches('[data-logout]') && !/^(выйти|выход)( из (аккаунта|системы|профиля))?[^а-яёa-z]*$/i.test(label)) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    if (leaving) return;
    leaving = true;
    try {
        await AuthService.logout();
        location.replace(url('pages/login.html'));
    } catch (error) {
        leaving = false;
        Notifications.error(error.message);
    }
}, true);

function watchSession(user, roles) {
    // Скрываем сохранённую страницу до проверки при возврате через «Назад».
    window.addEventListener('pagehide', e => {
        if (e.persisted) document.documentElement.style.visibility = 'hidden';
    });
    async function check() {
        try {
            const current = await AuthService.getCurrentUser();
            if (!current) return location.replace(url('pages/login.html'));
            if (current.id !== user.id || !roles.includes(current.role)) return location.replace(cabinet(current.role));
            document.documentElement.style.visibility = '';
        } catch {
            location.replace(url('pages/login.html'));
        }
    }
    window.addEventListener('pageshow', e => { if (e.persisted) check(); });
    window.addEventListener('storage', e => {
        if (e.key === null || e.key === CONFIG.SESSION_KEY || e.newValue === null) check();
    });
}
function field(name, label, type, autocomplete) {
    const wrapper = el('div', 'stage3-auth-field');
    const caption = el('label', '', label); caption.htmlFor = `auth-${name}`;
    const input = el('input'); input.id = caption.htmlFor; input.name = name; input.type = type; input.autocomplete = autocomplete;
    input.required = true;
    if (type === 'email') input.maxLength = 255;
    if (name === 'fullname') input.maxLength = 100;
    const error = el('span', 'stage3-field-error'); error.id = `auth-error-${name}`; input.setAttribute('aria-describedby', error.id);
    wrapper.append(caption, input, error); return wrapper;
}
function renderForm(register) {
    const main = document.querySelector('main') ?? document.querySelector('.auth-container') ?? document.querySelector('.auth-wrapper');
    const oldForm = document.querySelector('form');
    const panel = el('section', 'stage3-auth-panel');
    panel.append(el('h1', '', register ? 'Регистрация' : 'Вход в систему'),
        el('p', 'stage3-auth-note', 'Демонстрационный режим. Не используйте реальные пароли.'));
    const form = el('form', 'stage3-auth-form'); form.noValidate = true;
    if (register) form.append(field('fullname', 'ФИО', 'text', 'name'));
    form.append(field('email', 'Электронная почта', 'email', 'email'),
        field('password', 'Пароль', 'password', register ? 'new-password' : 'current-password'));
    if (register) form.append(field('confirm_password', 'Повторите пароль', 'password', 'new-password'));
    const status = el('p', 'stage3-auth-status'); status.setAttribute('role', 'alert');
    const submit = el('button', 'btn btn-primary', register ? 'Зарегистрироваться' : 'Войти'); submit.type = 'submit';
    form.append(status, submit); panel.append(form);
    const alternative = el('p', 'stage3-auth-alternative', register ? 'Уже есть аккаунт? ' : 'Нет аккаунта? ');
    alternative.append(link(register ? 'Войти' : 'Зарегистрироваться', url(register ? 'pages/login.html' : 'pages/register.html'))); panel.append(alternative);
    if (!register) {
        const demo = el('details', 'stage3-demo'); demo.append(el('summary', '', 'Демонстрационные аккаунты'));
        for (const [label, email, password] of [['Студент','student@example.com','Test12345!'], ['Преподаватель','teacher@example.com','Teacher12345'], ['Администратор','admin@example.com','Admin12345'], ['Заблокированный','anna@example.com','Test12345!']]) {
            const button = el('button', 'btn btn-outline stage3-demo-button', label); button.type = 'button';
            button.addEventListener('click', () => { form.elements.email.value = email; form.elements.password.value = password; }); demo.append(button);
        }
        panel.append(demo);
    }
    if (main) { main.classList.add('stage3-auth-main'); main.replaceChildren(panel); }
    else if (oldForm) { oldForm.replaceWith(panel); }
    else { document.body.append(panel); }
    form.addEventListener('submit', async event => {
        event.preventDefault(); submit.disabled = true; status.textContent = '';
        for (const item of form.querySelectorAll('.stage3-field-error')) item.textContent = '';
        for (const input of form.querySelectorAll('input')) input.removeAttribute('aria-invalid');
        try {
            const data = Object.fromEntries(new FormData(form));
            if (register) {
                await AuthService.register(data);
                sessionStorage.setItem('uchis_plus_registered', '1');
                location.assign(url('pages/login.html'));
            } else {
                const user = await AuthService.login(data);
                location.assign(cabinet(user.role));
            }
        } catch (error) {
            status.textContent = error.message;
            for (const [name, message] of Object.entries(error.fields ?? {})) {
                const input = form.elements.namedItem(name);
                if (input) { input.setAttribute('aria-invalid', 'true'); document.getElementById(`auth-error-${name}`).textContent = message; }
            }
        } finally { submit.disabled = false; }
    });
    if (!register && sessionStorage.getItem('uchis_plus_registered')) {
        sessionStorage.removeItem('uchis_plus_registered'); Notifications.success('Регистрация прошла успешно. Теперь войдите в систему.');
    }
}
export async function initAuth() {
    addStyles();
    const page = location.pathname.split('/').pop() || 'index.html';
    const roles = protectedPages[page];
    const isAuth = ['login.html', 'register.html'].includes(page);
    // Hide the static private content while the demo role is checked.
    const privateMain = roles ? document.querySelector('main') : null;
    if (privateMain) privateMain.hidden = true;
    try {
        const user = await AuthService.getCurrentUser();
        if (roles && !user) { location.replace(url('pages/login.html')); return false; }
        if (roles && !roles.includes(user.role)) { location.replace(cabinet(user.role)); return false; }
        if (isAuth && user) { location.replace(cabinet(user.role)); return false; }
        if (privateMain) privateMain.hidden = false;
        if (roles) watchSession(user, roles);
        renderHeader(user);
        if (isAuth) renderForm(page === 'register.html');
        return true;
    } catch (error) {
        Notifications.error('Ошибка инициализации авторизации: ' + error.message);
        console.error(error);
        return false;
    }
}

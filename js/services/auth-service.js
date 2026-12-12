import { CONFIG } from '../core/config.js';
import { Storage } from '../core/storage.js';
import { Utils } from '../core/utils.js';
import { Validation } from '../core/validation.js';
import { MockAPI } from './mock-api.js';

// Public demo credentials only. Never use this client-side system in production.
const DEMO_PASSWORDS = Object.freeze({
    'student@example.com': 'Test12345!',
    'teacher@example.com': 'Teacher12345',
    'admin@example.com': 'Admin12345',
    'dmitry@example.com': 'Test12345!',
    'anna@example.com': 'Test12345!'
});
const normalizeEmail = value => String(value ?? '').trim().toLowerCase();
const publicUser = ({ password_hash, password_salt, ...user }) => user;
const hex = bytes => Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
async function derive(password, salt) {
    if (!globalThis.crypto?.subtle) throw new Error('Откройте сайт через localhost или HTTPS.');
    const encoder = new TextEncoder();
    const key = await crypto.subtle.importKey('raw', encoder.encode(password), 'PBKDF2', false, ['deriveBits']);
    const bits = await crypto.subtle.deriveBits({ name: 'PBKDF2', hash: 'SHA-256', salt: encoder.encode(salt), iterations: 210000 }, key, 256);
    return hex(new Uint8Array(bits));
}
function validate(errors) {
    if (Object.keys(errors).length) {
        const error = new Error(Object.values(errors)[0]);
        error.fields = errors;
        throw error;
    }
}
async function log(user, action, description, status = 'success') {
    try {
        const logs = await MockAPI.getAll('logs');
        logs.push({ id: Utils.nextId(logs), user_id: user?.id ?? null,
            actor_role: user?.role ?? null, action, entity_type: 'user',
            entity_id: user?.id ?? null, description, status, created_at: Utils.now() });
        await MockAPI.saveAll('logs', logs);
    } catch (error) { console.warn('Не удалось сохранить событие:', error); }
}
export const AuthService = {
    async getCurrentUser() {
        const session = Storage.get(CONFIG.SESSION_KEY);
        if (!session) return null;
        const user = await MockAPI.getById('users', session.user_id);
        if (!user || user.status !== 'active' || !['student', 'teacher', 'admin'].includes(user.role)) {
            Storage.remove(CONFIG.SESSION_KEY);
            return null;
        }
        return publicUser(user);
    },
    async login(data) {
        validate(Validation.login(data));
        const email = normalizeEmail(data.email);
        const users = await MockAPI.getAll('users');
        const user = users.find(item => normalizeEmail(item.email) === email);
        let correct = false;
        if (user?.password_hash && user.password_salt) {
            correct = await derive(data.password, user.password_salt) === user.password_hash;
        } else if (user && Object.hasOwn(DEMO_PASSWORDS, email)) {
            correct = data.password === DEMO_PASSWORDS[email];
        }
        if (!user || !correct) {
            await log(user, 'user_login', 'Неудачная попытка входа', 'warning');
            throw new Error('Неверная электронная почта или пароль');
        }
        if (user.status !== 'active') {
            await log(user, 'user_login', 'Попытка входа заблокированного пользователя', 'warning');
            throw new Error('Учётная запись заблокирована');
        }
        if (!['student', 'teacher', 'admin'].includes(user.role)) throw new Error('Неизвестная роль пользователя');
        Storage.set(CONFIG.SESSION_KEY, { user_id: user.id });
        await log(user, 'user_login', 'Вход в систему');
        return publicUser(user);
    },
    async register(data) {
        validate(Validation.register(data));
        const email = normalizeEmail(data.email);
        if (email.length > 255) throw new Error('Электронная почта слишком длинная');
        if (!globalThis.crypto?.subtle) throw new Error('Откройте сайт через localhost или HTTPS.');
        const salt = hex(crypto.getRandomValues(new Uint8Array(16)));
        const hash = await derive(data.password, salt);
        const database = await MockAPI.init();
        if (database.users.some(user => normalizeEmail(user.email) === email)) {
            const error = new Error('Пользователь с такой почтой уже зарегистрирован');
            error.fields = { email: error.message };
            throw error;
        }
        const role = database.roles.find(role => role.name === 'student');
        if (!role) throw new Error('Роль студента отсутствует в демонстрационной базе');
        const user = { id: Utils.nextId(database.users), fullname: data.fullname.trim(), email,
            role: 'student', role_id: role.id, status: 'active', password_hash: hash,
            password_salt: salt, created_at: Utils.now(), updated_at: Utils.now() };
        database.users.push(user);
        await MockAPI.saveAll('users', database.users);
        await log(user, 'user_register', 'Регистрация нового пользователя');
        return publicUser(user);
    },
    async logout() {
        const user = await this.getCurrentUser();
        Storage.remove(CONFIG.SESSION_KEY);
        if (user) await log(user, 'user_logout', 'Выход из системы');
    },
    async requireRole(roles) {
        const user = await this.getCurrentUser();
        if (!user) throw new Error('Необходимо войти в систему');
        if (!roles.includes(user.role)) throw new Error('Недостаточно прав доступа');
        return user;
    }
};

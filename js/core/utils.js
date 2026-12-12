export const Utils = {
    getParam(name) {
        return new URLSearchParams(location.search).get(name);
    },
    nextId(items) {
        return items.reduce((max, item) => Math.max(max, Number(item.id) || 0), 0) + 1;
    },
    now() { return new Date().toISOString(); },
    formatDate(value) {
        if (!value) return "—";
        const date = new Date(String(value).replace(" ", "T"));
        return Number.isNaN(date.getTime()) ? "—" : date.toLocaleDateString("ru-RU");
    },
    escapeHTML(value) {
        return String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    },
    normalize(value) { return String(value ?? "").trim().toLowerCase(); },
    getRoleName(role) {
        return {student: "Студент", teacher: "Преподаватель", admin: "Администратор"}[role] || "Неизвестная роль";
    },
    getLevelName(level) {
        return {beginner: "Начальный", intermediate: "Средний", advanced: "Продвинутый"}[level] || "Не указан";
    },
    getStatusName(status) {
        return {active: "Активный", blocked: "Заблокирован", draft: "Черновик", published: "Опубликован", hidden: "Скрыт", archived: "Архивный", completed: "Завершён", in_progress: "В процессе", cancelled: "Отменён", expired: "Время истекло"}[status] || "Неизвестный статус";
    },
    shuffle(items) {
        const result = [...items];
        for (let i = result.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [result[i], result[j]] = [result[j], result[i]];
        }
        return result;
    },
    formatDuration(minutes) {
        const hours = Math.floor(minutes / 60);
        const rest = minutes % 60;
        return hours > 0 ? `${hours} ч ${rest} мин` : `${rest} мин`;
    }
};

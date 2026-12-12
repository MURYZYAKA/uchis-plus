export const Validation = {
    required(value) { return String(value ?? "").trim().length > 0; },
    email(value) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value ?? "").trim()); },
    password(value) {
        return typeof value === "string" && value.length >= 8 && new TextEncoder().encode(value).length <= 72;
    },
    length(value, min, max) {
        const length = String(value ?? "").trim().length;
        return length >= min && length <= max;
    },
    match(value, confirmation) { return value === confirmation; },
    integer(value, min = 1, max = Number.MAX_SAFE_INTEGER) {
        if (!this.required(value)) return false;
        const number = Number(value);
        return Number.isSafeInteger(number) && number >= min && number <= max;
    },
    login(data) {
        const errors = {};
        if (!this.email(data.email)) errors.email = "Введите корректную электронную почту";
        if (!this.required(data.password)) errors.password = "Введите пароль";
        return errors;
    },
    register(data) {
        const errors = {};
        if (!this.length(data.fullname, 2, 100)) errors.fullname = "Введите имя от 2 до 100 символов";
        if (!this.email(data.email)) errors.email = "Введите корректную электронную почту";
        if (!this.password(data.password)) errors.password = "Пароль должен содержать не менее 8 символов и не более 72 байт";
        if (!this.match(data.password, data.confirm_password)) errors.confirm_password = "Пароли не совпадают";
        return errors;
    },
    course(data) {
        const errors = {};
        if (!this.length(data.title, 3, 150)) errors.title = "Название должно содержать от 3 до 150 символов";
        if (!this.required(data.description)) errors.description = "Добавьте описание курса";
        if (!this.integer(data.category_id)) errors.category_id = "Выберите категорию";
        if (!["beginner", "intermediate", "advanced"].includes(data.level)) errors.level = "Выберите уровень сложности";
        return errors;
    }
};

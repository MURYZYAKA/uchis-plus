export const Storage = {

    get(key, defaultValue = null) {
        const value = localStorage.getItem(key);

        if (value === null) {
            return defaultValue;
        }

        try {
            return JSON.parse(value);
        } catch (error) {
            throw new Error(
                "Не удалось прочитать данные: " + key
            );
        }
    },

    set(key, value) {
        localStorage.setItem(
            key,
            JSON.stringify(value)
        );

        return value;
    },

    remove(key) {
        localStorage.removeItem(key);
    },

    has(key) {
        return localStorage.getItem(key) !== null;
    }
};
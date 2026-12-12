import { CONFIG } from "../core/config.js";
import { Storage } from "../core/storage.js";

let initialization = null;

function checkCollection(collection) {
    if (!CONFIG.COLLECTIONS.includes(collection)) {
        throw new Error(
            "Неизвестная коллекция: " + collection
        );
    }
}

async function loadDatabase() {
    const saved = Storage.get(CONFIG.STORAGE_KEY);

    if (saved !== null) {
        const valid = CONFIG.COLLECTIONS.every(
            name => Array.isArray(saved[name])
        );

        if (!valid) {
            throw new Error(
                "Некорректная структура сохранённых данных"
            );
        }

        return saved;
    }

    const entries = await Promise.all(
        CONFIG.COLLECTIONS.map(async name => {

            const response = await fetch(
                CONFIG.DATA_URL + name + ".json"
            );

            if (!response.ok) {
                throw new Error(
                    "Ошибка загрузки: " + name
                );
            }

            const data = await response.json();

            if (!Array.isArray(data)) {
                throw new Error(
                    "Некорректный формат: " + name
                );
            }

            return [name, data];
        })
    );

    const database = Object.fromEntries(entries);

    Storage.set(CONFIG.STORAGE_KEY, database);

    return database;
}

export const MockAPI = {

    async init() {
        if (!initialization) {
            initialization = loadDatabase()
                .finally(() => {
                    initialization = null;
                });
        }

        return initialization;
    },

    async getAll(collection) {
        checkCollection(collection);

        const database = await this.init();

        return database[collection];
    },

    async getById(collection, id) {
        const items = await this.getAll(collection);

        return items.find(
            item => Number(item.id) === Number(id)
        ) || null;
    },

    async saveAll(collection, items) {
        checkCollection(collection);

        if (!Array.isArray(items)) {
            throw new Error("Ожидается массив данных");
        }

        await this.init();

        const database = Storage.get(CONFIG.STORAGE_KEY);

        database[collection] = items;

        Storage.set(CONFIG.STORAGE_KEY, database);

        return items;
    },

    async reset() {
        if (initialization) {
            await initialization;
        }

        Storage.remove(CONFIG.STORAGE_KEY);

        return this.init();
    }
};
import {request} from './api-client.js';
import {Utils} from '../core/utils.js';
let categories, courses;
export const CourseService={
    getCategories(){return categories??=request('courses/categories.php');},
    async getPublished(filters={}){
        const [items,rows]=await Promise.all([this.getCategories(),courses??=request('courses/index.php')]);
        let coursesList=rows.filter(c=>c.status==='published').map(c=>({
            ...c,category_id:Number(c.category_id),teacher_name:c.teacher_name||c.teacher_fullname||'—',
            category_name:c.category_name||items.find(i=>Number(i.id)===Number(c.category_id))?.name||'Курс',
            created_at:String(c.created_at??''),description:c.description??''
        }));
        if (filters.search) {
            const search = Utils.normalize(filters.search);
            coursesList = coursesList.filter(course => Utils.normalize(course.title).includes(search) || Utils.normalize(course.description).includes(search) || Utils.normalize(course.teacher_name).includes(search));
        }
        if (filters.category_id && filters.category_id !== "all") {
            coursesList = coursesList.filter(course => course.category_id === Number(filters.category_id));
        }
        if (filters.level && filters.level !== "all") {
            coursesList = coursesList.filter(course => course.level === filters.level);
        }
        switch (filters.sort) {
            case "title": coursesList.sort((a, b) => a.title.localeCompare(b.title, "ru")); break;
            case "oldest": coursesList.sort((a, b) => a.created_at.localeCompare(b.created_at)); break;
            case "duration": coursesList.sort((a, b) => a.duration - b.duration); break;
            default: coursesList.sort((a, b) => b.created_at.localeCompare(a.created_at));
        }
        return coursesList;
    },
};

import { initCatalog } from './pages/catalog.js';
import { initAuth } from './pages/auth.js';
import { initStudent, initCourse } from './pages/student.js';
import { initLesson, initTest, initResults } from './pages/learning.js';
import { initTeacher, initCourseEditor, initTestEditor } from './pages/teacher.js';
import { initAdmin, initRoles, initAdminCourses, initReports, initLogs } from './pages/admin.js';
import { Notifications } from './core/notifications.js';
async function start(){
    try {
        if(!(await initAuth()))return;
        const page=location.pathname.split('/').pop();
        if(page==='admin.html'){await initAdmin();return;}
        if(page==='roles.html'){await initRoles();return;}
        if(page==='admin-courses.html'){await initAdminCourses();return;}
        if(page==='reports.html'){await initReports();return;}
        if(page==='logs.html'){await initLogs();return;}
        if(page==='teacher.html'){await initTeacher();return;}
        if(page==='course-editor.html'){await initCourseEditor();return;}
        if(page==='test-editor.html'){await initTestEditor();return;}
        if(page==='student.html'){await initStudent();return;}
        if(page==='course.html'){await initCourse();return;}
        if(page==='lesson.html'){await initLesson();return;}
        if(page==='test.html'){await initTest();return;}
        if(page==='results.html'){await initResults();return;}
        const catalog=document.querySelector('#courses');
        if(catalog && catalog.querySelector('.course-grid'))await initCatalog(catalog);
    }catch(error){console.error(error);Notifications.error('Ошибка загрузки страницы: '+error.message);}
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();

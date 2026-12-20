import assert from 'node:assert/strict';
import {management,change,report} from './js/pages/management-live.js';
const admin={id:3,role:'admin',fullname:'Admin',email:'admin@example.com',status:'active'},student={id:4,role:'student',fullname:'Мария',email:'m@example.com',status:'active'};
global.location={};global.Option=class{constructor(text,value){this.text=text;this.value=value}};
function node(tag){return {tag,value:'',dataset:{},children:[],setAttribute(){},append(...nodes){this.children.push(...nodes)},replaceChildren(...nodes){this.children=nodes}}}
global.document={createElement:node,head:node('head')};
const data={
 'admin/dashboard.php':{users:{total:4},courses:{published:1},materials:{tests:1},enrollments:{total:1},testing:{average_score:75}},
 'users/index.php':{users:[admin,student]},'users/roles.php':[{id:1,name:'student'},{id:2,name:'teacher'},{id:3,name:'admin'}],
 'admin/logs.php':{logs:[{user_id:4,action:'test_complete',description:'ok'}]},
 'admin/courses.php':{courses:[{id:2,title:'HTML',status:'published'}]},
 'reports/index.php':{courses:[{id:2,title:'HTML',completed_students:1}]},
 'reports/students.php':{students:[{fullname:'Мария',progress_percent:100,passed_tests:1}]},
 'reports/results.php':{statistics:{average_score:75,total_attempts:2,passed_attempts:1}}
};
const writes=[];
global.fetch=async (u,o)=>{
 const name=u.pathname.split('/api/')[1],ok=data=>Response.json({success:true,data});
 if(name==='auth/csrf.php')return ok({csrf_token:'token'});
 if(o.method==='PUT'){assert.equal(o.headers['X-CSRF-Token'],'token');writes.push([name,JSON.parse(o.body)]);return ok({});}
 if(!data[name])throw Error(name);
 return ok(data[name]);
};
const flatten=n=>[n,...(n.children??[]).flatMap(flatten)];
for(const [page,label] of Object.entries({admin:'Мария',roles:'Студент','admin-courses':'Скрыть из каталога',logs:'Завершение теста',reports:'HTML'})){
 const root=node('main');await management(root,admin,page+'.html');
 const all=flatten(root);
 assert.ok(all.some(n=>n.textContent?.includes(label)),page);
 if(page==='admin')assert.equal(all.filter(n=>n.textContent==='Заблокировать').length,1);
 if(page==='reports'){await all.find(n=>n.textContent==='Студенты и попытки').onclick();assert.ok(flatten(root).some(n=>n.textContent==='75'))}
 console.log('PASS',page);
}
await management(node('main'),{role:'teacher'},'reports.html');
await assert.rejects(management(node('main'),student,'admin.html'));
await assert.rejects(change(student,'role',4,3));
await assert.rejects(change(admin,'status',3,'blocked'));
await assert.rejects(change(admin,'role',3,1));
assert.equal(writes.length,0);
await change(admin,'role',4,2);await change(admin,'status',4,'blocked');await change(admin,'status',4,'active');await change(admin,'course',9,'hidden');
assert.deepEqual(writes,[['users/role.php',{id:4,role_id:2}],['users/status.php',{id:4,status:'blocked'}],['users/status.php',{id:4,status:'active'}],['courses/status.php',{id:9,status:'hidden'}]]);
console.log('PASS permissions and API requests');

import assert from 'node:assert/strict';
import {saveQuestions} from './js/pages/test-builder.js';
import {start,save,finish,attemptPage,available,historyPage} from './js/pages/attempt-live.js';
const q={question_text:'HTML?',question_type:'single',points:'1',options:[{option_text:'a',is_correct:true},{option_text:'b',is_correct:false}]};
const multi={...q,question_type:'multiple',options:[...q.options,{option_text:'c',is_correct:true}]};
const requests=[];
let closed=false,answers=[];
global.fetch=async (url,opt)=>{
 const route=url.href.split('/api/')[1];
 const ok=data=>Response.json({success:true,data});
 if(route==='auth/csrf.php')return ok({csrf_token:'abc'});
 if(opt.method!=='GET')assert.equal(opt.headers['X-CSRF-Token'],'abc');
 requests.push([route,opt.method]);
 if(route.startsWith('tests/questions'))assert.equal(JSON.parse(opt.body).questions.length,2);
 if(route==='attempts/start.php')return ok({attempt_id:12});
 if(route==='tests/available.php?course_id=1')return ok({tests:[{id:2,title:'Test',display_status:'locked'}]});
 if(route==='attempts/history.php')return ok([{test_title:'HTML',attempt_number:1,is_passed:true,score_percent:100}]);
 if(route==='attempts/index.php?attempt_id=12'){
 if(opt.method==='PUT')answers=JSON.parse(opt.body).answers;
 if(opt.method==='POST')closed=true;
 return ok(closed?{status:'completed',score_percent:100,is_passed:true}:{status:'in_progress',remaining_seconds:200,questions:[{id:1,question_text:'Q',question_type:'single',options:[{id:5,option_text:'A'}],selected_options:answers[0].selected_options}]});
 }
 return ok({});
};
await assert.rejects(saveQuestions(1,2,[],true));
await assert.rejects(saveQuestions(1,2,[{...q,question_type:'multiple'}],true));
await saveQuestions(1,2,[q,multi],true);
assert.deepEqual(requests,[['tests/questions.php?section_id=1&test_id=2','PUT'],['tests/publish.php?section_id=1&test_id=2','PUT']]);
const a=await start(2);await save(a.attempt_id,[{question_id:1,selected_options:[5]}]);
global.document={createElement(tag){return {tag,setAttribute(){},style:{},nodes:[],append(...items){this.nodes.push(...items)},replaceChildren(){this.nodes=[]}}}};
global.location={search:'?course_id=1&attempt_id=12'};
global.setInterval=()=>0;
const root=document.createElement('main');
await available(root,1);assert.match(JSON.stringify(root),/Сначала завершите/);
await attemptPage(root);assert.match(JSON.stringify(root),/"checked":true/);
await finish(12);await attemptPage(root);assert.match(JSON.stringify(root),/100%/);
await historyPage(root);assert.match(JSON.stringify(root),/Попытка 1/);
console.log('PASS');

import {SessionAPI} from '../services/session-api.js';
import {Utils} from '../core/utils.js';
const $=s=>document.querySelector(s);
const form=$('form'),profile=$('#profile'),notice=$('#notice'),retry=$('#retry');
let registering=false,busy=false;
function screen(user=null,register=false){
    registering=register;
    retry.hidden=true;
    profile.hidden=!user;
    form.hidden=!!user;
    form.reset();
    $('#identity').textContent=user?[user.fullname||user.name,user.email].filter(Boolean).join(' · '):'';
    $('#role').textContent=user?Utils.getRoleName(user.role):'';
    $('h1').textContent=user?'Личный профиль':register?'Регистрация':'Вход в систему';
    for(const input of [form.elements.fullname,form.elements.confirm_password]){
        input.disabled=!register;
        input.parentElement.hidden=!register;
    }
    form.elements.password.autocomplete=register?'new-password':'current-password';
    $('button[type=submit]').textContent=register?'Зарегистрироваться':'Войти';
    $('#toggle').textContent=register?'Уже есть аккаунт':'Создать аккаунт';
}
async function run(action){
    if(busy)return;
    busy=true;
    document.querySelectorAll('button').forEach(b=>b.disabled=true);
    notice.className='';
    notice.textContent='Проверяем…';
    try{notice.textContent=await action()||'';}
    catch(e){
        notice.className='error';
        notice.textContent=e.message;
        if(form.hidden&&profile.hidden){$('h1').textContent='Ошибка подключения';retry.hidden=false;}
    }finally{
        busy=false;
        document.querySelectorAll('button').forEach(b=>b.disabled=false);
    }
}
const check=()=>run(async()=>{
    profile.hidden=true;
    form.hidden=true;
    screen(await SessionAPI.getCurrentUser());
});
retry.onclick=check;
$('#toggle').onclick=()=>{notice.textContent='';screen(null,!registering);};
form.onsubmit=e=>{
    e.preventDefault();
    run(async()=>{
        const data=Object.fromEntries(new FormData(form));
        if(registering){
            await SessionAPI.register(data);
            const current=await SessionAPI.getCurrentUser();
            screen(current);
            if(!current)form.elements.email.value=data.email;
            return current?'Аккаунт создан.':'Аккаунт создан. Введите пароль для входа.';
        }
        screen(await SessionAPI.login(data));
    });
};
$('#leave').onclick=()=>run(async()=>{
    await SessionAPI.logout();
    screen();
    return 'Вы вышли из системы.';
});
window.addEventListener('pagehide',()=>{profile.hidden=true;form.reset();});
window.addEventListener('pageshow',e=>{if(e.persisted)check();});
document.addEventListener('visibilitychange',()=>{
    if(!document.hidden&&!profile.hidden)check();
});
check();

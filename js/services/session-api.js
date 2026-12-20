import {request} from './api-client.js';
import {Validation} from '../core/validation.js';
function validate(fields){
    if(Object.keys(fields).length) throw Object.assign(new Error(Object.values(fields)[0]),{fields});
}
const post=(name,body)=>request('auth/'+name+'.php',{method:'POST',body});
export const SessionAPI={
    async getCurrentUser(){
        try{
            const data=await request('auth/me.php');
            const user=data?.user??data;
            if(!['student','teacher','admin'].includes(user?.role)) throw new Error('Проверьте поле role в ответе auth/me.php');
            return user;
        }catch(e){if(e.status===401)return null;throw e;}
    },
    async register({fullname,email,password,confirm_password}){
        const body={fullname:fullname.trim(),email:email.trim(),password,confirm_password};
        validate(Validation.register(body));
        return post('register',body);
    },
    async login({email,password}){
        const body={email:email.trim(),password};
        validate(Validation.login(body));
        await post('login',body);
        const user=await this.getCurrentUser();
        if(!user)throw new Error('Сессия не сохранилась. Проверьте cookies для localhost.');
        return user;
    },
    async logout(){
        try{await post('logout',{});}catch(e){if(e.status!==401)throw e;}
        if(await this.getCurrentUser())throw new Error('Сессия ещё активна.');
    },
    async requireRole(roles){
        const user=await this.getCurrentUser();
        if(!user)throw new Error('Войдите в систему');
        if(!roles.includes(user.role))throw new Error('Недостаточно прав');
        return user;
    }
};

const root = new URL('../../api/',import.meta.url);
export async function request(path,{method='GET',body}={}) {
    const url=new URL(path,root);
    if(!url.href.startsWith(root.href)) throw new Error('Путь вне API');
    const headers={Accept:'application/json'};
    if(!['GET','HEAD'].includes(method.toUpperCase())){
        const {csrf_token}=await request('auth/csrf.php');
        if(!csrf_token) throw new Error('Нет CSRF-токена');
        headers['X-CSRF-Token']=csrf_token;
    }
    const form=body instanceof FormData;
    if(body!==undefined&&!form) headers['Content-Type']='application/json';
    const controller=new AbortController();
    const timer=setTimeout(()=>controller.abort(),15000);
    try {
        const res=await fetch(url,{method,headers,body:form?body:JSON.stringify(body),credentials:'same-origin',cache:'no-store',signal:controller.signal,redirect:'error'});
        const data=await res.json().catch(()=>null);
        if(!res.ok||data?.success!==true){
            const error=new Error('HTTP '+res.status+' — '+(data?.message|| (data?'Запрос отклонён':'Ожидался JSON. Проверьте адрес и журнал PHP.')));
            error.status=res.status;
            error.fields=data?.errors;
            throw error;
        }
        return data.data;
    } catch(e){
        if(e.name==='AbortError') throw new Error('Сервер не ответил за 15 секунд');
        throw e;
    } finally {clearTimeout(timer);}
}

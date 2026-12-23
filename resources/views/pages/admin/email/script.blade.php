<script>
(() => {
    const form = document.getElementById('maildesk');
    const get = selector => form.querySelector(selector);
    const all = selector => [...form.querySelectorAll(selector)];
    const ready = @json($ready);
    const examples = {{ Js::from($examples) }};
    const stats = {{ Js::from($stats) }};
    const labels = {{ Js::from(__('email_admin')) }};
    const name = {{ Js::from(auth()->user()->name ?: __('reminders.anonymous', [], $lang)) }};
    const storageKey = {{ Js::from('shrang.email.'.auth()->id()) }};
    const lang = get('#em-language');
    const list = get('#em-list');
    const choose = get('#em-choose');
    const frame = get('iframe');
    const box = get('#em-frame-box');
    const url = new URL(location.href);
    let saved = {};
    try { saved = JSON.parse(localStorage.getItem(storageKey)) || {}; } catch {}
    if (!url.searchParams.has('language') && saved.language !== lang.value &&
        [...lang.options].some(option => option.value === saved.language)) {
        url.searchParams.set('language', saved.language);
        location.replace(url);
        return;
    }

    let selected, tab = 'edit', days = '7', mode = 'desktop', dirty = false;
    const remember = language => {
        try { localStorage.setItem(storageKey, JSON.stringify({email:selected, language})); } catch {}
    };
    const pressed = (key,value) => all('[data-'+key+']').forEach(item =>
        item.setAttribute('aria-pressed',String(item.dataset[key]===value)));
    function updateStatus(){
        const row = get('[data-select="'+selected+'"]');
        const toggle = get('[data-toggle="'+selected+'"]');
        const status = toggle ? (toggle.checked?'on_label':'off_label') : 'always';
        for (const pill of [row.querySelector('.em-pill'),get('#em-pill')]){
            pill.className = 'em-pill '+status;
            pill.textContent = labels[status];
        }
    }
    function numbers(){
        pressed('days',days);
        const tracked = Boolean(get('[data-toggle="'+selected+'"]'));
        all('[data-count]').forEach(item => {
            const count = stats[selected]?.[item.dataset.count+'_'+days] ?? 0;
            item.textContent = tracked ? Number(count).toLocaleString() : '—';
        });
        get('#em-explanation').textContent = tracked ? labels.cohort : labels.untracked;
    }
    function resize(){
        if (!box.clientWidth) return;
        const phone = mode === 'phone';
        const width = phone ? 375 : Math.max(640,box.clientWidth);
        const scale = Math.min(1,box.clientWidth/width);
        frame.style.width = width+'px';
        frame.style.zoom = scale;
        frame.style.height = Math.max(680,Math.min(1200,frame.contentDocument?.body?.querySelector('table')?.offsetHeight || 680))+'px';
    }
    function preview(){
        const doc = frame.contentDocument;
        if(!doc) return;
        const address = doc.querySelector('[data-postal-address]');
        if (address) {
            address.style.whiteSpace = 'pre-line';
            address.textContent = get('[name="address"]').value;
        }
        get('[data-editor="'+selected+'"]')?.querySelectorAll('[data-field]').forEach(field=>{
            if (selected === 'purchase-thanks') {
                const target = doc.querySelector(field.dataset.field === '4' ? '[data-mail-button]' : '[data-purchase="'+field.dataset.field+'"]');
                if (target) target.textContent = field.value.replaceAll('{credits_added}', '20').replaceAll('{credits}', '35');
                return;
            }
            const node = doc.querySelector(['[data-mail-title]','[data-mail-body]','[data-mail-button]'][field.dataset.field]);
            if(node) node.textContent=field.value.replace(/\{(name|credits)\}/g,(_,key)=>key==='name'?name:@js((string) app(\App\Services\SignupBonusService::class)->amount()));
        });
        resize();
    }
    frame.addEventListener('load',()=>{
        const doc = frame.contentDocument;
        if (!doc) return;
        doc.addEventListener('click', event=>event.preventDefault());
        preview();
    });
    new ResizeObserver(resize).observe(box);
    function showTab(next){
        tab=next;
        pressed('tab',tab);
        all('[data-panel]').forEach(el=>el.hidden=el.dataset.panel!==tab);
        if(tab==='preview')preview();
        if(tab==='numbers')numbers();
    }
    function selectEmail(type){
        selected=type;
        const sample=examples[type];
        const row=get('[data-select="'+type+'"]');
        const editable=Boolean(get('[data-editor="'+type+'"]'));
        all('[data-select]').forEach(el=>el.setAttribute('aria-current',String(el===row)));
        get('#em-title').textContent=row.querySelector('strong').textContent;
        get('#em-test').value=type;
        get('#em-test').disabled=type==='verify_reminder' || (!ready && !!get('[data-toggle="'+type+'"]'));
        get('#em-actions button').name = type === 'purchase-thanks' ? 'save_purchase' : '';
        get('#em-actions button').value = '1';
        all('[data-toggle]').forEach(el=>el.hidden=el.dataset.toggle!==type);
        all('[data-editor]').forEach(el=>el.hidden=el.dataset.editor!==type);
        get('#em-away-limit').hidden=type!=='we_miss_you';
        get('#em-actions').hidden=!editable;
        get('#em-actions p').textContent = type === 'purchase-thanks' ? labels.purchase_hint : labels.hint;
        get('#em-readonly').hidden=editable;
        const doc = new DOMParser().parseFromString(sample.html,'text/html');
        // Remove navigation before the frame loads, including keyboard and middle clicks.
        doc.querySelectorAll('a[href]').forEach(link => {
            link.removeAttribute('href');
            link.setAttribute('aria-disabled','true');
        });
        if(!editable){
            const card = doc.querySelector('p')?.closest('td');
            get('#em-subject').value=sample.title;
            get('#em-body').value=[...(card||doc.body).querySelectorAll('h1,p,li,[data-mail-button]')].map(node=>node.innerText || node.textContent.trim()).filter(Boolean).join('\n\n');
        }
        frame.srcdoc='<!doctype html>'+doc.documentElement.outerHTML;
        updateStatus();
        showTab(tab);
        remember(lang.value);
        list.classList.remove('expanded');
        choose.setAttribute('aria-expanded','false');
    }
    choose.onclick=()=>choose.setAttribute('aria-expanded',String(list.classList.toggle('expanded')));
    all('[data-select]').forEach(item=>item.onclick=()=>{
        selectEmail(item.dataset.select);
        if(choose.offsetWidth)choose.focus({preventScroll:true});
    });
    all('[data-tab]').forEach(item=>item.onclick=()=>showTab(item.dataset.tab));
    all('[data-mode]').forEach(item=>item.onclick=()=>{mode=item.dataset.mode;pressed('mode',mode);resize();});
    all('[data-days]').forEach(item=>item.onclick=()=>{days=item.dataset.days;numbers();});
    all('[data-toggle]').forEach(item=>item.onchange=updateStatus);
    form.addEventListener('input',event=>{
        if(event.target===lang)return;
        dirty=true;
        get('#em-dirty').hidden=false;
        if(tab==='preview')preview();
    });
    form.addEventListener('invalid',event=>{
        if(event.target.name==='we_miss_you_cap') selectEmail('we_miss_you');
        const editor=event.target.closest('[data-editor]');
        if(editor){selectEmail(editor.dataset.editor);showTab('edit');}
    },true);
    const initial = {{ Js::from($lang) }};
    lang.onchange=()=>{
        if(dirty&&!confirm(labels.discard)){lang.value=initial;return;}
        remember(lang.value);
        url.searchParams.set('language',lang.value);
        url.searchParams.delete('test');
        url.hash=selected;
        location.assign(url);
    };
    const preferred=[url.hash.slice(1),saved.email].find(key=>Object.prototype.hasOwnProperty.call(examples,key));
    selectEmail(preferred||'verify_reminder');
    if(url.hash) history.replaceState(null,'',url.pathname+url.search);
    if(list.offsetWidth)list.scrollTop=Math.max(0,get('[aria-current="true"]').offsetTop-list.offsetTop-list.clientHeight/2);
    form.addEventListener('submit',()=>{form.action=form.action.split('#')[0]+'#'+selected;});

    const result=get('#email-result');
    if(!result)return;
    let attempts=0;
    async function check(){
        try{
            const response=await fetch(result.dataset.status,{headers:{Accept:'application/json'},cache:'no-store'});
            if(!response.ok)throw Error();
            const data=await response.json();
            result.textContent=data.message;
            if(!data.pending){
                result.className=data.ok?'success':'error';
                if(data.ok){
                    document.getElementById('email-test-help')?.remove();
                    if (ready) get('[name=sending_enabled]').disabled=false;
                }
                return;
            }
        }catch{}
        if(++attempts<60)setTimeout(check,2000);
        else result.textContent=labels.timeout;
    }
    check();
})();
</script>

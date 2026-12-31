(() => {
    const page = document.querySelector('[data-studio-preview]');
    if (!page) return;
    for (const button of document.querySelectorAll('[data-total]')) button.addEventListener('click',()=>{
        const total=Number(button.dataset.total);
        button.form.elements.namedItem('target').value=total;
        const after=button.form.querySelector('[data-length-after]');
        after.textContent=total<60?after.dataset.secondsLabel.replace('__n__',total):Math.floor(total/60)+':'+String(total%60).padStart(2,'0');
        button.form.querySelectorAll('[data-total]').forEach(item=>item.setAttribute('aria-pressed',String(item===button)));
    });
    for (const button of document.querySelectorAll('[data-instrument]')) button.addEventListener('click',()=>{
        button.form.elements[button.dataset.instrument].value = button.textContent.trim();
    });
    for (const form of document.querySelectorAll('form[data-excerpt]')) {
        const player = document.getElementById(form.dataset.excerpt);
        const start = form.elements.part_start, end = form.elements.part_end;
        const download = form.querySelector('[data-excerpt-download]');
        const fields = [...form.querySelectorAll('[data-clock]')];
        function displayTimes() {
            for (const field of fields) {
                const time = Number(form.elements['part_'+field.dataset.clock].value);
                const seconds = String(Math.floor(time)%60).padStart(2,'0');
                field.value = time<60 ? String(time) : Math.floor(time/60)+':'+seconds+String(time).slice(String(Math.floor(time)).length);
                field.setCustomValidity('');
            }
        }
        const marking = form.hasAttribute('data-mark-part');
        const gap = marking ? 0 : 1;
        function readTimes() {
            for (const field of fields) {
                const value=field.value.trim().replace(/[۰-۹٠-٩]/g,c=>String(c.charCodeAt(0)%16)).replace(/[,٫]/,'.');
                const match=/^(?:(\d):([0-5]\d)|([0-9]{1,3}))(\.\d{1,2})?$/.exec(value);
                const time=match ? Number(match[1]||0)*60+Number(match[2]||match[3])+Number(match[4]||0) : NaN;
                const min=field.dataset.clock==='start'?0:Number(start.value)+gap;
                const max=Number(end.max)-(field.dataset.clock==='start'?gap:0);
                const valid=(!marking || field.dataset.clock==="start" || time>Number(start.value)) && time>=min-0.00001 && time<=max+0.00001;
                field.setCustomValidity(valid?'':'0 – '+Math.floor(max/60)+':'+String(Math.floor(max)%60).padStart(2,'0'));
                form.elements['part_'+field.dataset.clock].value=valid?String(Number(time.toFixed(2))):'';
            }
        }
        displayTimes();
        let stop, heard = '';
        function reset() {
            if (download) download.disabled = true;
            heard = '';
            readTimes();
            if (stop) { player.pause(); player.removeEventListener('timeupdate',stop); stop=null; }
        }
        if (marking) {
            for (const btn of form.querySelectorAll('[data-from]')) btn.addEventListener('click',()=>{
                start.value=btn.dataset.from;
                end.value=btn.dataset.until;
                displayTimes();
                reset();
            });
            for (const action of form.closest('section').querySelectorAll('form[method="post"]')) {
                if (!action.elements.part_start) continue;
                action.addEventListener('submit',event=>{
                    readTimes();
                    if (!form.reportValidity()) {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        return;
                    }
                    action.elements.part_start.value=start.value;
                    action.elements.part_end.value=end.value;
                },true);
            }
        }
        form.addEventListener('input',reset);
        form.addEventListener('submit',event=>{
            if (marking || heard !== start.value+'-'+end.value) event.preventDefault();
        });
        for(const btn of form.querySelectorAll('[data-seconds],[data-lyric-second]')) btn.addEventListener('click',()=>{
            const n = Number(btn.dataset.seconds || (end.value-start.value)) || 30;
            if(btn.dataset.lyricSecond) start.value = btn.dataset.lyricSecond;
            if (btn.dataset.seconds && Number(start.value)+n>Number(end.max)) start.value=Number(end.max)-n;
            end.value=Number(Math.min(Number(end.max),Number(start.value)+Math.max(1,n)).toFixed(2));
            displayTimes();
            reset();
        });
        form.querySelector('[data-preview-excerpt]').addEventListener('click',async()=>{
            reset();
            if (!form.reportValidity()) return;
            const range = start.value+'-'+end.value;
            player.currentTime=Number(start.value);
            stop=()=>{
                if (player.currentTime>=Number(end.value)) {
                    player.pause();
                    player.removeEventListener('timeupdate',stop);
                    stop=null;
                }
            };
            player.addEventListener('timeupdate',stop);
            try {
                await player.play();
                heard=range;
                if (download) download.disabled=false;
            } catch { reset(); }
        });
    }
})();

(() => {
    const page = document.querySelector('[data-studio-preview]');
    if (!page && !document.querySelector('[data-excerpt]')) return;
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
        const picker = form.querySelector('.part-picker');
        const track = picker.querySelector('.part-track');
        const duration = Number(end.max);
        const minGap = download ? 1 : .01;
        const clamp = (x,lo,hi) => Math.min(hi,Math.max(lo,x));
        const digits = text => String(text).replace(/[0-9]/g,d=>picker.dataset.digits[d]);
        const time = value => {
            const t = Math.floor(value);
            if (t===1) return picker.dataset.second;
            return digits(t<60 ? picker.dataset.secondsLabel.replace(':n',t) :
                Math.floor(t/60)+':'+String(t%60).padStart(2,'0'));
        };
        const values = {start,end};
        const preview = picker.querySelector('[data-preview-excerpt]');
        const range = () => start.value+'-'+end.value;
        let frame, heard = '', listening = false;
        const stop = () => {
            cancelAnimationFrame(frame);
            listening = false;
            preview.setAttribute('aria-pressed','false');
        };
        const refresh = () => {
            if (listening) player.pause();
            stop();
            heard = '';
            if (download) download.disabled = true;
            for (const edge of ['start','end']) {
                const n = Number(values[edge].value);
                track.style.setProperty('--'+edge, (100*n/duration)+'%');
                picker.querySelector('[data-time="'+edge+'"]').textContent = time(n);
                const handle = track.querySelector('[data-handle="'+edge+'"]');
                handle.setAttribute('aria-valuenow',n);
                handle.setAttribute('aria-valuetext',time(n));
                handle.setAttribute('aria-valuemin',edge==='start'?0:Number(start.value)+minGap);
                handle.setAttribute('aria-valuemax',edge==='start'?Number(end.value)-minGap:duration);
            }
        };
        function select(a,b) {
            start.value = Number(clamp(a,0,duration-minGap).toFixed(2));
            end.value = Number(clamp(b,Number(start.value)+minGap,duration).toFixed(2));
            refresh();
        }
        function move(edge,to) {
            if (edge==='start') select(Math.min(to,Number(end.value)-minGap),Number(end.value));
            else select(Number(start.value),to);
        }
        select(Number(start.value),Number(end.value));
        for (const button of picker.querySelectorAll('[data-here]')) button.addEventListener('click',()=>{
            const now = player.currentTime;
            if (button.dataset.here==='start') {
                const until = Number(end.value);
                select(now,now+minGap>until ? now+Math.max(minGap,until-Number(start.value)) : until);
            } else select(Math.min(Number(start.value),now-minGap),now);
        });
        for (const button of picker.querySelectorAll('[data-step]')) button.addEventListener('click',()=>{
            const edge = button.dataset.edge;
            move(edge,Number(values[edge].value)+Number(button.dataset.step));
        });
        for (const handle of track.querySelectorAll('[data-handle]')) {
            const edge = handle.dataset.handle;
            handle.addEventListener('pointerdown',event=>{
                handle.setPointerCapture(event.pointerId);
            });
            handle.addEventListener('pointermove',event=>{
                if (!handle.hasPointerCapture(event.pointerId)) return;
                const rect = track.querySelector('.part-line').getBoundingClientRect();
                move(edge, (event.clientX-rect.left)/rect.width*duration);
            });
            handle.addEventListener('keydown',event=>{
                const delta = {ArrowLeft:-1,ArrowDown:-1,ArrowRight:1,ArrowUp:1,Home:-duration,End:duration}[event.key];
                if (!delta) return;
                event.preventDefault();
                move(edge,Number(values[edge].value)+delta);
            });
        }
        for (const button of form.querySelectorAll('[data-from]')) button.addEventListener('click',()=>{
            select(Number(button.dataset.from),Number(button.dataset.until));
        });
        for (const button of form.querySelectorAll('[data-seconds],[data-lyric-second]')) button.addEventListener('click',()=>{
            const length = Number(button.dataset.seconds || (end.value-start.value));
            const from = button.dataset.lyricSecond ? Number(button.dataset.lyricSecond) :
                Math.min(Number(start.value),duration-length);
            select(from,from+length);
        });
        if (!download) {
            for (const action of form.closest('section').querySelectorAll('form[method="post"]')) {
                if (!action.elements.part_start) continue;
                action.addEventListener('submit',()=>{
                    action.elements.part_start.value=start.value;
                    action.elements.part_end.value=end.value;
                },true);
            }
        }
        form.addEventListener('submit',event=>{
            if (!download || heard!==range()) event.preventDefault();
        });
        function boundary() {
            if (!listening) return;
            if (player.currentTime>=Number(end.value)) {
                stop();
                player.pause();
                player.currentTime=Number(end.value);
            }
        }
        function follow() {
            boundary();
            if (listening) frame=requestAnimationFrame(follow);
        }
        player.addEventListener('timeupdate',boundary);
        player.addEventListener('pause',stop);
        player.addEventListener('ended',stop);
        picker.querySelector('[data-seek]').addEventListener('input',stop);
        picker.querySelectorAll('[data-skip]').forEach(b=>b.addEventListener('click',stop));
        preview.addEventListener('click',async()=>{
            if (listening) { player.pause(); stop(); return; }
            const requested=range();
            player.currentTime=Number(start.value);
            listening=true;
            preview.setAttribute('aria-pressed','true');
            try {
                await player.play();
                if (!listening || requested!==range()) return;
                heard=requested;
                if (download) download.disabled=false;
                follow();
            } catch { stop(); }
        });
    }
})();

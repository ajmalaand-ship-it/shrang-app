(() => {
    const page = document.querySelector('[data-studio-preview]');
    if (!page) return;
    const length = document.querySelector('[data-length-after]');
    const update = input => {
        if (length && input) length.textContent = input.validity.valid ?
            Math.floor(input.value / 60) + ':' + String(input.value % 60).padStart(2,'0') : '—';
    };
    const targets = document.querySelectorAll('.preview-panel [name=target]');
    update(targets[0]);
    for (const input of targets) {
        input.addEventListener('input',()=>update(input));
        input.closest('details').addEventListener('toggle',()=>update(input));
    }
    for (const button of document.querySelectorAll('[data-instrument]')) button.addEventListener('click',()=>{
        button.form.elements[button.dataset.instrument].value = button.textContent.trim();
    });
    for (const form of document.querySelectorAll('form[data-excerpt]')) {
        const player = document.getElementById(form.dataset.excerpt);
        const start = form.elements.part_start, end = form.elements.part_end;
        const download = form.querySelector('[data-excerpt-download]');
        let stop, heard = '';
        function reset() {
            download.disabled = true;
            heard = '';
            end.min = (Number(start.value)+1).toFixed(2);
            if (stop) { player.pause(); player.removeEventListener('timeupdate',stop); stop=null; }
        }
        form.addEventListener('input',reset);
        form.addEventListener('submit',event=>{
            if (heard !== start.value+'-'+end.value) event.preventDefault();
        });
        for(const btn of form.querySelectorAll('[data-seconds],[data-lyric-second]')) btn.addEventListener('click',()=>{
            const n = Number(btn.dataset.seconds || (end.value-start.value)) || 30;
            if(btn.dataset.lyricSecond) start.value = btn.dataset.lyricSecond;
            if (btn.dataset.seconds && Number(start.value)+n>Number(end.max)) start.value=Number(end.max)-n;
            end.value=Number(Math.min(Number(end.max),Number(start.value)+Math.max(1,n)).toFixed(2));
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
                download.disabled=false;
            } catch { reset(); }
        });
    }
})();

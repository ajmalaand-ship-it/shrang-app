(() => {
    const $ = id => document.getElementById(id);
    const data = $('recorder').dataset;
    const message = $('recorder').querySelector('[role=alert]');
    const count = $('perform').querySelector('output');
    const timing = $('timing');
    if (timing) {
        fetch('?timing=1&track=' + encodeURIComponent(data.track), {
            method:'POST', signal:AbortSignal.timeout(180000),
            headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content, Accept:'application/json'}
        }).then(response => {
            if (response.status !== 204) throw Error();
            location.reload();
        }).catch(() => { timing.textContent = timing.dataset.failed; });
        return;
    }
    const lines = [...$('words').children].map(line => ({line, ranges:JSON.parse(line.dataset.ranges)}));
    let ctx, music, mic, input, backing, vocal, voice, chunks, frame, generation = 0;
    let level, wet, start, saving = false;
    function show(id) {
        for (const section of $('recorder').querySelectorAll('section')) section.hidden = section.id !== id;
        $('again').hidden = id === 'prepare';
    }
    function silence() {
        for (const source of [backing, vocal]) {
            if (source) { source.onended = null; source.stop(); source.disconnect(); }
        }
        backing = vocal = level = wet = null;
        $('play').textContent = data.listen;
    }
    function release() {
        cancelAnimationFrame(frame);
        if (input) { input.port.onmessage = null; input.disconnect(); input = null; }
        mic?.getTracks().forEach(track => track.stop());
        mic = null;
        silence();
    }
    function reset(reason = '') {
        generation++;
        release();
        chunks = voice = music = null;
        ctx?.close().catch(() => {});
        ctx = null;
        saving = false;
        $('record').disabled = $('save').disabled = $('again').disabled = false;
        show('prepare');
        $('play').disabled = false;
        message.textContent = reason;
    }
    function interrupt() {
        if (mic) reset(data.error);
    }
    window.addEventListener('pagehide', () => reset(data.error));
    document.addEventListener('visibilitychange', () => { if (document.hidden) interrupt(); });
    navigator.mediaDevices?.addEventListener?.('devicechange', interrupt);
    function source(buffer, output) {
        const node = ctx.createBufferSource();
        node.buffer = buffer;
        node.connect(output);
        return node;
    }
    function tick() {
        const elapsed = ctx.currentTime - start;
        count.textContent = elapsed < 0 ? Math.ceil(-elapsed) : '';
        $('stop').disabled = elapsed < .2;
        for (const {line,ranges} of lines) {
            const active = ranges.some(([from,to]) => elapsed >= from && elapsed < to);
            if (active && !line.classList.contains('active')) {
                $('words').scrollTop = line.offsetTop - $('words').clientHeight / 3;
            }
            line.classList.toggle('active', active);
        }
        frame = requestAnimationFrame(tick);
    }
    $('record').onclick = async () => {
        const run = ++generation;
        $('record').disabled = true;
        message.textContent = '…';
        document.querySelectorAll('audio').forEach(a => a.pause());
        try {
            const context = ctx = new AudioContext();
            await context.resume();
            if (run !== generation) return;
            const stream = await navigator.mediaDevices.getUserMedia({audio:{
                echoCancellation:false, noiseSuppression:false, autoGainControl:false, channelCount:1
            }});
            if (run !== generation) { stream.getTracks().forEach(t => t.stop()); return; }
            mic = stream;
            const track = mic.getAudioTracks()[0];
            track.onended = track.onmute = interrupt;
            context.onstatechange = () => { if (context === ctx && context.state !== 'running') interrupt(); };
            const response = await fetch(data.url, {cache:'no-store',signal:AbortSignal.timeout(30000)});
            if (!response.ok) throw Error();
            const [decoded] = await Promise.all([context.decodeAudioData(await response.arrayBuffer()),
                context.audioWorklet.addModule('/js/sing-input.js')]);
            if (run !== generation) return;
            if (document.hidden || track.muted || context.state !== 'running') throw Error();
            music = decoded;
            const latency = (context.outputLatency || context.baseLatency || .04) + (track.getSettings().latency || .02);
            $('shift').value = -Math.round(latency * 200) * 5;
            chunks = [];
            start = context.currentTime + 3;
            input = new AudioWorkletNode(context,'voice-input',{processorOptions:{start}});
            input.port.onmessage = event => chunks.push(event.data);
            context.createMediaStreamSource(mic).connect(input).connect(context.destination);
            backing = source(music,context.destination);
            backing.onended = finish;
            backing.start(start);
            message.textContent = '';
            show('perform');
            $('words').scrollTop = 0;
            tick();
        } catch (e) {
            if (run === generation) reset(e.name === 'NotAllowedError' ? data.denied : data.error);
        }
    };
    function finish() {
        release();
        if (!chunks?.length) return reset(data.error);
        voice = ctx.createBuffer(1,chunks.length*4096,ctx.sampleRate);
        chunks.forEach((part,i) => voice.copyToChannel(part,0,i*4096));
        chunks = null;
        show('listen');
    }
    $('stop').onclick = finish;
    $('again').onclick = () => { reset(); $('record').click(); };
    function adjust() {
        if (level) level.gain.value = $('gain').value / 100;
        if (wet) wet.gain.value = $('echo').checked ? .16 : 0;
    }
    function preview(offset = 0) {
        silence();
        ctx.resume();
        level = ctx.createGain();
        wet = ctx.createGain();
        const delay = ctx.createDelay();
        delay.delayTime.value = .115;
        level.connect(delay).connect(wet).connect(ctx.destination);
        level.connect(ctx.destination);
        adjust();
        backing = source(music,ctx.destination);
        vocal = source(voice,level);
        start = ctx.currentTime + .02 - offset;
        const shift = $('shift').value / 1000;
        backing.start(start + offset, offset);
        vocal.start(start + Math.max(offset,shift), Math.max(0,offset-shift));
        $('play').textContent = $('stop').textContent;
        backing.onended = silence;
    }
    $('play').onclick = () => backing ? silence() : preview();
    $('gain').oninput = $('echo').onchange = adjust;
    $('shift').onchange = () => { if (backing) preview(Math.max(0,ctx.currentTime-start)); };
    $('save').onclick = async () => {
        if (saving) return;
        const run = generation;
        saving = $('play').disabled = $('save').disabled = $('again').disabled = true;
        silence();
        message.textContent = '…';
        try {
            const offline = new OfflineAudioContext(1,Math.ceil(voice.duration*24000),24000);
            const node = offline.createBufferSource();
            node.buffer = voice;
            node.connect(offline.destination);
            node.start();
            const samples = (await offline.startRendering()).getChannelData(0);
            if (run !== generation) return;
            const pcm = Int16Array.from(samples,x => Math.max(-1,Math.min(1,x))*32767);
            const query = new URLSearchParams({track:data.track,id:crypto.randomUUID(),gain:$('gain').value,
                shift:$('shift').value,echo:Number($('echo').checked)});
            const response = await fetch('?' + query,{method:'POST',body:pcm,signal:AbortSignal.timeout(60000),
                headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,
                    'Content-Type':'application/octet-stream','Accept':'application/json'}});
            if (!response.ok || !(await response.json()).saved) throw Error();
            if (run === generation) { reset(); location.reload(); }
        } catch { if (run === generation) reset(data.error); }
    };
})();

(() => {
    const dialog = document.querySelector('#help-helper');
    if (!dialog) return;

    const labels = JSON.parse(dialog.dataset.labels);
    const log = dialog.querySelector('[role="log"]');
    const status = dialog.querySelector('[role="status"]');
    const ask = dialog.querySelector('.help-helper__ask');
    const input = ask.elements.question;
    const send = ask.querySelector('button[type="submit"]');
    const contact = dialog.querySelector('.help-helper__contact');
    const verification = dialog.querySelector('[data-helper-turnstile]');
    const csrf = ask.elements._token.value;
    let widget;
    let loadingChallenge = false;
    let proof = '';
    let last = null;

    function showStatus(message) {
        status.textContent = message;
        status.hidden = !message;
    }

    function loadChallenge() {
        verification.hidden = false;
        if (loadingChallenge || widget !== undefined) return;
        if (!dialog.dataset.siteKey) {
            showStatus(labels.unavailable);
            return;
        }
        const render = () => {
            widget = window.turnstile.render(verification, {
                sitekey: dialog.dataset.siteKey,
                action: dialog.dataset.turnstileAction,
                size: 'flexible',
                callback: (token) => { proof = token; showStatus(''); },
                'expired-callback': () => { proof = ''; showStatus(labels.verify); },
                'error-callback': () => { proof = ''; showStatus(labels.verify); },
            });
        };
        if (window.turnstile?.render) {
            render();
            return;
        }
        loadingChallenge = true;
        const script = document.createElement('script');
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.onload = render;
        script.onerror = () => showStatus(labels.unavailable);
        document.head.append(script);
    }

    async function json(url, method, body) {
        const response = await fetch(url, {
            method,
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
            body: JSON.stringify(body),
        });
        const data = await response.json();
        if (!response.ok && typeof data.answer !== 'string') throw new Error('Request failed');
        return data;
    }

    function handoff(data) {
        contact.elements.conversation.value = data.id || '';
        contact.elements.question.value = data.question;
        contact.elements.status.value = data.id ? '' : data.status;
        contact.requestSubmit();
    }

    function message(text, kind) {
        const section = document.createElement('div');
        section.className = 'help-helper__message help-helper__message--' + kind;
        const paragraph = document.createElement('p');
        if (kind === 'question') paragraph.dir = 'auto';
        paragraph.textContent = text;
        section.append(paragraph);
        log.append(section);
        log.scrollTop = log.scrollHeight;
        return section;
    }

    function feedback(section, id) {
        const votes = document.createElement('div');
        votes.className = 'help-helper__votes';
        for (const helpful of [true, false]) {
            const vote = document.createElement('button');
            vote.type = 'button';
            vote.className = 'sh-btn sh-btn--ghost';
            vote.textContent = helpful ? '👍' : '👎';
            vote.setAttribute('aria-label', helpful ? labels.yes : labels.no);
            vote.setAttribute('aria-pressed', 'false');
            vote.addEventListener('click', async () => {
                const buttons = [...votes.querySelectorAll('button')];
                buttons.forEach((button) => { button.disabled = true; });
                try {
                    await json(dialog.dataset.feedbackUrl.replace('00000000-0000-0000-0000-000000000000', id), 'PATCH', {helpful});
                    buttons.forEach((button) => button.setAttribute('aria-pressed', String(button === vote)));
                } catch {
                    showStatus(labels.unavailable);
                } finally {
                    buttons.forEach((button) => { button.disabled = false; });
                }
            });
            votes.append(vote);
        }
        section.append(votes);
    }

    function answer(data, questionDirection) {
        const section = message(data.answer, 'answer');
        if (data.status === 'answered') section.firstElementChild.dir = questionDirection;
        if (data.article) {
            const source = document.createElement('a');
            source.href = data.article.url;
            source.textContent = labels.from + dialog.dataset.labelColon + ' ' + data.article.title;
            section.append(source);
        }
        if (data.status !== 'answered') {
            const link = document.createElement('button');
            link.type = 'button';
            link.className = 'sh-btn sh-btn--ghost';
            link.textContent = labels.contact;
            link.addEventListener('click', () => handoff(data));
            section.append(link);
        }
        if (data.id) feedback(section, data.id);
        log.scrollTop = log.scrollHeight;
    }

    document.querySelectorAll('[data-helper-open]').forEach((button) => {
        button.addEventListener('click', () => {
            dialog.showModal();
            if (dialog.dataset.needsVerification === '1') loadChallenge();
            input.focus();
        });
    });

    dialog.querySelector('[data-helper-contact]').addEventListener('click', (event) => {
        if (!last) return;
        event.preventDefault();
        handoff(last);
    });

    ask.addEventListener('submit', async (event) => {
        event.preventDefault();
        const question = input.value.trim();
        if (!question || send.disabled) return;
        if (Array.from(question).length > 500) {
            showStatus(labels.too_long);
            return;
        }
        if (dialog.dataset.needsVerification === '1' && !proof) {
            showStatus(labels.verify);
            return;
        }
        const questionMessage = message(question, 'question');
        const questionDirection = getComputedStyle(questionMessage.firstElementChild).direction;
        input.value = '';
        input.disabled = send.disabled = true;
        showStatus(labels.working);
        try {
            const data = await json(dialog.dataset.askUrl, 'POST', {question, turnstile: proof});
            if (data.status === 'verify') {
                dialog.dataset.needsVerification = '1';
                loadChallenge();
                if (widget !== undefined) window.turnstile.reset(widget);
                proof = '';
                input.value = question;
            } else if (data.id || (proof && data.status === 'limit')) {
                dialog.dataset.needsVerification = '0';
                verification.hidden = true;
            }
            last = {...data, question};
        } catch {
            last = {status: 'unavailable', answer: labels.unavailable, question};
        } finally {
            showStatus('');
            answer(last, questionDirection);
            input.disabled = send.disabled = false;
            if (dialog.open) input.focus();
        }
    });
})();

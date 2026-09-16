/* One select-only combobox for product forms. The hidden select remains the
 * authoritative successful form control and retains its original change handlers. */
(function () {
    function initialize() {
        'use strict';
        const controls = [];
        let opened = null;
        class ShrangSelect {
            constructor(select, index) {
                this.select = select;
                this.active = -1;
                this.search = '';
                this.searchAt = 0;
                const id = 'sh-product-select-' + index;
                this.wrap = document.createElement('div');
                this.wrap.className = 'sh-product-select';
                this.button = document.createElement('button');
                this.button.type = 'button';
                this.button.id = id;
                select.dataset.shrangTrigger = id;
                this.button.className = select.className + ' sh-select sh-product-select__button';
                this.button.setAttribute('role', 'combobox');
                this.button.setAttribute('aria-haspopup', 'listbox');
                this.button.setAttribute('aria-expanded', 'false');
                this.button.setAttribute('aria-controls', id + '-list');
                this.value = document.createElement('span');
                this.value.className = 'sh-product-select__value';
                this.value.id = id + '-value';
                const arrow = document.createElement('span');
                arrow.className = 'sh-product-select__arrow';
                arrow.setAttribute('aria-hidden', 'true');
                this.button.append(this.value, arrow);
                this.list = document.createElement('div');
                this.list.id = id + '-list';
                this.list.className = 'sh-product-select__list';
                this.list.setAttribute('role', 'listbox');
                this.list.hidden = true;
                this.error = document.createElement('span');
                this.error.className = 'sh-field-error';
                this.error.id = id + '-error';
                this.error.setAttribute('role', 'alert');
                this.error.hidden = true;
                const labels = Array.from(select.labels || []);
                if (!labels.length) {
                    const parent = select.closest('.sh-select-wrap')?.parentElement || select.parentElement;
                    const label = parent.querySelector('label.sh-label');
                    if (label) labels.push(label);
                }
                if (labels.length) {
                    labels.forEach((label, i) => {
                        if (!label.id) label.id = id + '-label-' + i;
                        label.htmlFor = this.button.id;
                    });
                    this.button.setAttribute('aria-labelledby', labels.map(label => label.id).join(' ') + ' ' + this.value.id);
                    this.list.setAttribute('aria-labelledby', labels.map(label => label.id).join(' '));
                } else {
                    const label = select.getAttribute('aria-label') || select.name.replaceAll('_', ' ');
                    this.button.setAttribute('aria-label', label);
                    this.list.setAttribute('aria-label', label);
                }
                const description = select.getAttribute('aria-describedby');
                this.button.setAttribute('aria-describedby', [description, this.error.id].filter(Boolean).join(' '));
                select.after(this.wrap);
                this.wrap.append(this.button, this.error);
                document.body.append(this.list);
                this.button.addEventListener('click', () => this.list.hidden ? this.open() : this.close());
                this.button.addEventListener('keydown', event => this.keydown(event));
                this.list.addEventListener('click', event => {
                    const option = event.target.closest('[role="option"]');
                    if (option && this.list.contains(option)) this.choose(Number(option.dataset.index));
                });
                // Do not cancel touch/pointer defaults: long lists must scroll naturally.
                select.addEventListener('change', () => this.sync());
                select.addEventListener('input', () => this.sync());
                select.addEventListener('invalid', event => {
                    event.preventDefault();
                    this.error.textContent = select.validationMessage;
                    this.error.hidden = false;
                    this.button.setAttribute('aria-invalid', 'true');
                    this.button.focus();
                });
                select.form?.addEventListener('reset', () => setTimeout(() => this.sync(), 0));
                // updateStyles replaces the real options; render from those same values/order.
                new MutationObserver(() => this.sync()).observe(select, {
                    childList: true, subtree: true, characterData: true, attributes: true,
                    attributeFilter: ['disabled', 'required', 'selected', 'label', 'value']
                });
                const fieldset = select.closest('fieldset');
                if (fieldset) new MutationObserver(() => this.sync()).observe(fieldset, {attributes: true, attributeFilter: ['disabled']});
                this.sync();
            }
            enabled(index) {
                const option = this.select.options[index];
                return option && !option.disabled && !option.parentElement.disabled;
            }
            sync() {
                this.button.disabled = this.select.matches(':disabled');
                this.button.setAttribute('aria-required', String(this.select.required));
                this.value.textContent = this.select.selectedOptions[0]?.label || '';
                this.list.replaceChildren();
                Array.from(this.select.options).forEach((option, index) => {
                    const item = document.createElement('div');
                    item.id = this.list.id + '-' + index;
                    item.className = 'sh-product-select__option';
                    item.setAttribute('role', 'option');
                    item.setAttribute('aria-selected', String(option.selected));
                    item.setAttribute('aria-disabled', String(!this.enabled(index)));
                    item.dataset.index = index;
                    item.textContent = option.label;
                    this.list.append(item);
                });
                if (this.select.validity.valid) {
                    this.error.hidden = true;
                    this.button.removeAttribute('aria-invalid');
                }
                if (!this.list.hidden) {
                    if (this.button.disabled) this.close();
                    else { this.highlight(this.select.selectedIndex); this.position(); }
                }
            }
            open() {
                if (this.button.disabled) return;
                if (opened && opened !== this) opened.close();
                this.sync();
                opened = this;
                this.list.dir = getComputedStyle(this.button).direction;
                this.list.hidden = false;
                this.button.setAttribute('aria-expanded', 'true');
                this.position();
                this.highlight(this.enabled(this.select.selectedIndex) ? this.select.selectedIndex : this.next(-1, 1));
            }
            close(focus = false) {
                this.list.hidden = true;
                this.button.setAttribute('aria-expanded', 'false');
                this.button.removeAttribute('aria-activedescendant');
                this.search = '';
                if (opened === this) opened = null;
                if (focus) this.button.focus();
            }
            position() {
                if (this.list.hidden) return;
                const rect = this.button.getBoundingClientRect();
                const viewport = window.visualViewport;
                const left = viewport?.offsetLeft || 0, top = viewport?.offsetTop || 0;
                const width = viewport?.width || innerWidth, height = viewport?.height || innerHeight;
                if (!rect.width || rect.bottom < top || rect.top > top + height) { this.close(); return; }
                const below = Math.max(0, top + height - rect.bottom - 12);
                const above = Math.max(0, rect.top - top - 12);
                const upward = below < Math.min(240, this.list.scrollHeight) && above > below;
                const available = upward ? above : below;
                const menuWidth = Math.min(Math.max(rect.width, 260), width - 16);
                this.list.style.width = menuWidth + 'px';
                this.list.style.maxHeight = Math.min(320, available) + 'px';
                const x = this.list.dir === 'rtl' ? rect.right - menuWidth : rect.left;
                this.list.style.left = Math.max(left + 8, Math.min(x, left + width - menuWidth - 8)) + 'px';
                this.list.style.top = (upward ? rect.top - this.list.getBoundingClientRect().height - 4 : rect.bottom + 4) + 'px';
            }
            highlight(index) {
                this.active = index;
                Array.from(this.list.children).forEach((item, i) => item.classList.toggle('is-active', i === index));
                const item = this.list.children[index];
                if (!item) { this.button.removeAttribute('aria-activedescendant'); return; }
                this.button.setAttribute('aria-activedescendant', item.id);
                // Scroll only the list; never scroll the page on opening.
                if (item.offsetTop < this.list.scrollTop) this.list.scrollTop = item.offsetTop;
                else if (item.offsetTop + item.offsetHeight > this.list.scrollTop + this.list.clientHeight) {
                    this.list.scrollTop = item.offsetTop + item.offsetHeight - this.list.clientHeight;
                }
            }
            next(from, step) {
                const size = this.select.options.length;
                for (let n = 1; n <= size; n++) {
                    const index = (from + step * n + size) % size;
                    if (this.enabled(index)) return index;
                }
                return -1;
            }
            choose(index) {
                if (!this.enabled(index) || this.button.disabled) return;
                const changed = this.select.selectedIndex !== index;
                this.select.selectedIndex = index;
                this.close(true);
                this.sync();
                if (changed) {
                    this.select.dispatchEvent(new Event('input', {bubbles: true}));
                    this.select.dispatchEvent(new Event('change', {bubbles: true}));
                }
            }
            keydown(event) {
                const key = event.key;
                if (key === 'Escape') { if (!this.list.hidden) { event.preventDefault(); event.stopPropagation(); this.close(true); } return; }
                if (key === 'Tab') { this.close(); return; }
                if (['Enter', ' ', 'ArrowDown', 'ArrowUp', 'Home', 'End'].includes(key)) {
                    event.preventDefault();
                    if (this.list.hidden) { this.open(); return; }
                    if (key === 'Enter' || key === ' ') this.choose(this.active);
                    else if (key === 'Home') this.highlight(this.next(-1, 1));
                    else if (key === 'End') this.highlight(this.next(0, -1));
                    else this.highlight(this.next(this.active, key === 'ArrowDown' ? 1 : -1));
                } else if (key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
                    event.preventDefault();
                    if (this.list.hidden) this.open();
                    const now = Date.now();
                    this.search = (now - this.searchAt < 700 ? this.search : '') + key.toLocaleLowerCase();
                    this.searchAt = now;
                    const index = Array.from(this.select.options).findIndex((option, i) => this.enabled(i) && option.label.toLocaleLowerCase().startsWith(this.search));
                    if (index >= 0) this.highlight(index);
                }
            }
        }
        document.querySelectorAll('select[data-shrang-select]').forEach((select, index) => controls.push(new ShrangSelect(select, index)));
        document.addEventListener('pointerdown', event => {
            if (opened && !opened.wrap.contains(event.target) && !opened.list.contains(event.target)) opened.close();
        });
        document.addEventListener('focusin', event => {
            if (opened && !opened.wrap.contains(event.target) && !opened.list.contains(event.target)) opened.close();
        });
        function position() { opened?.position(); }
        window.addEventListener('resize', position);
        document.addEventListener('scroll', event => { if (opened && event.target !== opened.list) position(); }, true);
        window.visualViewport?.addEventListener('resize', position);
        window.visualViewport?.addEventListener('scroll', position);
        document.addEventListener('DOMContentLoaded', () => controls.forEach(control => control.sync()));
        window.addEventListener('pageshow', () => controls.forEach(control => control.sync()));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once: true});
    else initialize();
})();

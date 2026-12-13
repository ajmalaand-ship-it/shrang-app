// Run after editing public/css/shrang.css. Keep the complete sheet for other routes.
import fs from 'node:fs';
import postcss from 'postcss';

const css = postcss.parse(fs.readFileSync('public/css/shrang.css', 'utf8'));
css.walkComments(comment => comment.remove());
css.walkAtRules('import', rule => rule.remove());
const pages = ['home', 'discover', 'player'];
function group(selector) {
    // Only split positively scoped rules. Keep compound/mixed selectors shared.
    const root = selector.trim().replace(/^(?:html\[lang="[\w-]+"\]|\[dir="rtl"\])\s+/, '');
    if (/^\.studio-(details__row|dialog__actions)/.test(root)) return 'shared';
    if (/^\.(admin-|create-|dashboard-|progress-page|auth-page)/.test(root)) return 'internal';
    if (/^\.(home-|public-body--homepage)/.test(root)) return 'home';
    if (/^\.discover-/.test(root)) return 'discover';
    if (/^\.(studio-|player-|song-studio|public-song)/.test(root)) return 'player';
    return 'shared';
}
for (const name of ['shared', ...pages]) {
    const part = css.clone();
    part.walkRules(rule => {
        const groups = new Set(rule.selectors.map(group));
        const target = groups.size === 1 ? [...groups][0] : 'shared';
        if (target !== name) rule.remove();
    });
    part.walkAtRules(rule => {
        if (name !== 'shared' && /keyframes|font-face/.test(rule.name)) rule.remove();
        else if (!rule.nodes?.length) rule.remove();
    });
    part.walk(node => {
        node.raws.before = '';
        node.raws.after = '';
        if (node.type === 'decl') node.raws.between = ':';
        else node.raws.between = '';
    });
    // Keep the original font discovery order for mixed-script fallback. Browsers
    // fetch only faces used on the page. No poetry font on these four routes.
    const fonts = name === 'shared'
        ? '@import url("https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Vazirmatn:wght@300;400;500;600;700&display=swap");'
        : '';
    fs.writeFileSync('public/css/public-' + name + '.css', fonts + part.toString().trim() + '\n');
}

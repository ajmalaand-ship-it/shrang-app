import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {omissionWarning} from '../../resources/js/create-language-detector.js';

const forms = JSON.parse(execFileSync('php', ['-r', `
    foreach (glob('resources/lang/*/steps.php') as $path) {
        $forms[basename(dirname($path))] = (require $path)['omission'];
    }
    echo json_encode($forms, JSON_THROW_ON_ERROR);
`], {cwd: new URL('../../', import.meta.url)}));
assert.equal(Object.keys(forms).length, 13);
for (const [locale, copy] of Object.entries(forms)) {
    for (const count of [1, 2, 8, 11, 100]) {
        const line = omissionWarning(copy, '60 seconds', 60, count, locale);
        assert.doesNotMatch(line, /:time|:length|:count/);
        assert.match(line, /60/);
        if (count > 2) assert.ok(line.includes(String(count)), locale);
    }
}
assert.equal(omissionWarning(forms.en, '60 seconds', 60, 8, 'en'), 'With 60 seconds, 8 of your lines will be left out.');
assert.equal(omissionWarning(forms.en, '3 minutes', 180, 1, 'en'), 'With 3 minutes, 1 line will be left out.');
assert.equal(omissionWarning(forms.ps, '60 ثانیې', 60, 8, 'ps'), 'په 60 ثانیو کې به ستاسو 8 مسرې پاتې شي.');
assert.equal(omissionWarning(forms.ps, '3 دقیقې', 180, 1, 'ps'), 'په 3 دقیقو کې به ستاسو یوه مسره پاتې شي.');
assert.match(omissionWarning(forms.ar, '30 ثانية', 30, 2, 'ar'), /سطران/);
assert.match(omissionWarning(forms.ar, '30 ثانية', 30, 8, 'ar'), /8 أسطر/);
assert.match(omissionWarning(forms.ar, '30 ثانية', 30, 11, 'ar'), /11 سطرًا/);

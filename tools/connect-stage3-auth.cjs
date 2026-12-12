const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const files = ['index.html', ...fs.readdirSync(path.join(root, 'pages')).filter(name => name.endsWith('.html')).map(name => `pages/${name}`)];
const changes = [];
for (const name of files) {
    const file = path.join(root, name);
    const source = fs.readFileSync(file, 'utf8');
    const existing = /<script\b[^>]*\bsrc\s*=\s*["'][^"']*\bjs\/app\.js(?:\?[^"']*)?["'][^>]*>\s*<\/script>/i;
    if (existing.test(source)) { console.log('Already connected:', name); continue; }
    if (!/<\/body\s*>/i.test(source)) throw new Error('Missing closing body: ' + name);
    const src = name.startsWith('pages/') ? '../js/app.js' : 'js/app.js';
    changes.push([file, source.replace(/<\/body\s*>/i, `<script type="module" src="${src}"></script>\n</body>`), name]);
}
for (const [file, source, name] of changes) { fs.writeFileSync(file, source, 'utf8'); console.log('OK:', name); }
console.log(`HTML pages checked: ${files.length}; updated: ${changes.length}`);

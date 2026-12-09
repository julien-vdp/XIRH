const fs = require('node:fs');
const path = require('node:path');
const terser = require(path.resolve(__dirname, '../../../../../node_modules/terser'));
(async () => {
    const root = path.resolve(__dirname, '..');
    const source = fs.readFileSync(path.join(root, 'amd/src/attempt.js'), 'utf8')
        .replace('define([', 'define("local_xirhexpress/attempt", [');
    const result = await terser.minify({'../src/attempt.js': source}, {
        sourceMap: {filename: 'attempt.min.js', url: 'attempt.min.js.map', includeSources: true},
    });
    fs.writeFileSync(path.join(root, 'amd/build/attempt.min.js'), result.code + '\n');
    fs.writeFileSync(path.join(root, 'amd/build/attempt.min.js.map'), result.map);
})().catch(error => { console.error(error); process.exitCode = 1; });

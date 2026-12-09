from pathlib import Path
import json, re, sys, xml.etree.ElementTree as ET
root = Path(__file__).resolve().parents[1]
errors = []
for path in ['version.php', 'db/install.xml', 'db/access.php', 'db/tasks.php', 'classes/local/service.php',
             'classes/privacy/provider.php', 'index.php', 'join.php', 'attempt.php', 'save.php', 'signal.php',
             'session.php', 'project.php', 'qr.php', 'review.php', 'export.php', 'delete.php', 'tests/service_test.php']:
    if not (root/path).is_file(): errors.append('Missing '+path)
tables = ET.parse(root/'db/install.xml').getroot().findall('./TABLES/TABLE')
if len(tables) != 4: errors.append('Expected four isolated assessment tables')
keys = {}
for language in ['fr','en']:
    text = (root/f'lang/{language}/local_xirhexpress.php').read_text(encoding='utf-8-sig')
    keys[language] = re.findall(r"\$string\['([^']+)'\]", text)
    if len(set(keys[language])) != len(keys[language]): errors.append('Duplicate language keys')
if set(keys['fr']) != set(keys['en']): errors.append('Language keys differ')
for path in root.rglob('*.php'):
    text = path.read_text(encoding='utf-8-sig')
    for key in re.findall(r"get_string\('([^']+)', 'local_xirhexpress'",text):
        if key not in keys['en']: errors.append(f'Missing string {key}')
    corelang = root.parents[1] / 'lang/en/moodle.php'
    if corelang.exists():
        corekeys = set(re.findall(r"\$string\['([^']+)'\]", corelang.read_text(encoding='utf-8-sig')))
        for key in re.findall(r"get_string\('([^']+)'\)", text):
            if key not in corekeys: errors.append(f'Unknown core string {key} in {path.name}')
source = (root/'amd/src/attempt.js').read_text(encoding='utf-8-sig').replace('\r\n','\n')
compiledmap = json.loads((root/'amd/build/attempt.min.js.map').read_text(encoding='utf-8-sig'))
mapped = compiledmap['sourcesContent'][0].replace('define("local_xirhexpress/attempt", [','define([').replace('\r\n','\n')
if source != mapped: errors.append('Compiled public form source map is stale')
if errors:
    print('\n'.join(errors)); sys.exit(1)
print('PASS: isolated schema, public routes, French/English strings and compiled source map.')

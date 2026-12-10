"""WCAG 2.1 AA scan of the member screens with axe-core (run against a local server).

    php artisan serve --port=8099 &
    python3 tests/a11y/axe_scan.py --base http://127.0.0.1:8099 --email jane@cng.test --password password

Exits 1 when any serious or critical violation is found. Uses the dev sign-in code shown on screen.
"""
import argparse, json, pathlib, re, subprocess, sys
from playwright.sync_api import sync_playwright

GUEST_PAGES = ['/', '/login', '/forgot-password', '/join']
PAGES = ['/dashboard', '/team', '/team/follow-ups', '/share', '/books', '/shop', '/wallet', '/commissions', '/retail-log', '/kyc-tax',
         '/annual-fee', '/security', '/support', '/notifications', '/settings/profile', '/settings/password']
TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']

ap = argparse.ArgumentParser()
ap.add_argument('--base', default='http://127.0.0.1:8099'); ap.add_argument('--email', default='jane@cng.test'); ap.add_argument('--password', default='password')
ap.add_argument('--mobile', action='store_true'); ap.add_argument('--json')
args = ap.parse_args()
axe = (pathlib.Path(__file__).resolve().parents[2] / 'node_modules/axe-core/axe.min.js').read_text()
root = pathlib.Path(__file__).resolve().parents[2]

def login(page):
    subprocess.run(['php', 'artisan', 'cache:clear', '-q'], cwd=root)
    page.goto(args.base + '/login'); page.fill('#email', args.email); page.fill('#password', args.password); page.click('button[type=submit]')
    page.wait_for_url('**/two-factor'); page.wait_for_load_state('networkidle')
    page.fill('#code', re.search(r'(?:your code is|tu código es)\s+(\d{6})', page.inner_text('body')).group(1)); page.locator('button[type=submit]').click(); page.wait_for_url('**/dashboard')

results, bad = {}, 0
with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(bypass_csp=True, viewport={'width': 390, 'height': 844} if args.mobile else {'width': 1366, 'height': 900})
    page = ctx.new_page()
    def scan(path):
        global bad
        page.goto(args.base + path); page.wait_for_load_state('networkidle'); page.wait_for_timeout(300)
        page.add_script_tag(content=axe)
        r = page.evaluate("tags => axe.run(document, {runOnly: {type: 'tag', values: tags}, resultTypes: ['violations']})", TAGS)
        v = [{'id': x['id'], 'impact': x['impact'], 'help': x['help'], 'nodes': [n['target'] for n in x['nodes']][:6], 'count': len(x['nodes'])} for x in r['violations']]
        results[path] = v
        bad += sum(1 for x in v if x['impact'] in ('serious', 'critical'))
    for path in GUEST_PAGES:
        scan(path)
    login(page)
    for path in PAGES:
        scan(path)
    b.close()

for path, v in results.items():
    print(f"{path}: {'OK' if not v else ''}")
    for x in v:
        print(f"   [{x['impact']}] {x['id']} ×{x['count']}: {x['help']} {x['nodes'][:3]}")
if args.json:
    pathlib.Path(args.json).write_text(json.dumps(results, indent=2))
sys.exit(1 if bad else 0)

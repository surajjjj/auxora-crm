#!/usr/bin/env python3
"""python3 build/market.py <out folder> <price in rupees> [yearly support price] : the package for Auxora Market's inbox (market.json, shots/, product.zip). Price is Auxora's decision, so it has no default."""
import io, json, re, subprocess, sys, tempfile, zipfile
from pathlib import Path
from PIL import Image
R = Path(__file__).resolve().parent.parent
if len(sys.argv) < 3: sys.exit(__doc__)
out, price, support = Path(sys.argv[1]), int(sys.argv[2]), int(sys.argv[3]) if len(sys.argv) > 3 else 0
ver = re.search(r"const VERSION\s*=\s*'([^']+)'|define\('VERSION',\s*'([^']+)'", '\n'.join(f.read_text() for f in (R / 'app').glob('*.php'))); ver = ver[1] or ver[2]
SHOTS = [('web-realestate-home', 'Home: what is due today'), ('web-realestate-deals', 'Deals on a board'), ('web-realestate-deal', 'One deal with its history'), ('web-realestate-calendar', 'Calendar'), ('web-realestate-reports', 'Reports'), ('web-health-home', 'The same CRM in a clinic'), ('phone-health-home', 'Home on a phone'), ('phone-solar-deal', 'A deal on a phone'), ('phone-hindi-home', 'In Hindi')]
m = {
    'name': 'Auxora CRM', 'slug': 'auxora-crm-software', 'version': ver, 'line': 'A CRM that already knows your trade: 20 business types with their own words, stages and fields',
    'category': 'crm-and-sales', 'price': price, 'support_price': support, 'color': '#F2B110', 'tags': 'crm, leads, sales, deals, php, react, android', 'demo_url': 'https://crm.auxorasystems.com/demo/',
    'about': 'A complete CRM on your own server. Choose the business type and the words, stages, fields and next steps are ready: a clinic has patients, a builder has site visits, a coaching class has admissions. You get the full source code.',
    'blocks': [{'t': 'From enquiry to money', 'd': 'Leads with a score and its reasons, fair sharing between people, a check for doubles, then deals on a board with warnings when one stands still.', 'img': 'web-realestate-deals'}, {'t': 'A plan for the day', 'd': 'Calls, meetings and tasks with repeats, reminders and a calendar.', 'img': 'web-realestate-calendar'}, {'t': 'You decide who sees what', 'd': 'Own, team or all records per person, and a log of who added, changed and deleted what.', 'img': 'web-realestate-deal'}],
    'features': ['20 ready business types and a plain one', 'Leads, contacts, companies, deals and activities', 'Search, edit, delete, bulk upload and bulk download in the lists', 'Boards with several pipelines', 'Web forms for your website', 'Reports and targets', 'Rights per person and an activity log', 'Own fields, own stages, own logo and colours', 'Own mail account, email code at login, forgot password', 'Daily encrypted backup', 'English, Hindi and Marathi', 'Android app (APK) that works with your own address'],
    'panels': [{'t': 'Owner', 'd': 'Everything, with settings, people, rights, licence and backup'}, {'t': 'Manager', 'd': 'The team, its records and reports'}, {'t': 'Sales person', 'd': 'Own leads, deals and the plan for the day'}],
    'included': ['Full PHP and React source code', 'Installation guide', 'API document', 'Licence key for one domain'],
    'needs': ['PHP 8.1 or newer with PDO, openssl, sodium and mbstring', 'MySQL 8 or MariaDB 10.5, or SQLite', 'HTTPS', 'A cron job every hour'],
    'install': ['Upload the files and point the web root to public/', 'Copy storage/config.sample.php to storage/config.php and fill in the database', 'Open the address and make the owner login', 'Enter the licence key in Settings, Licence', 'Add the cron job'],
    'tech': ['PHP', 'MySQL', 'SQLite', 'React'], 'compat': 'PHP 8.1 to 8.3, current Chrome, Edge, Firefox and Safari',
    'faq': [{'q': 'Does it have WhatsApp, AI or quotations?', 'a': 'Not yet. They are not in this version.'}, {'q': 'Can I use it on two domains?', 'a': 'One key works on one domain. You can release the key and move it.'}, {'q': 'Is there an iPhone app?', 'a': 'No. The pages fit the phone browser, and there is an Android app.'}, {'q': 'What happens without a key?', 'a': 'You can read and download, but not add or change.'}],
    'shots': [{'img': n, 'cap': c} for n, c in SHOTS], 'demo_logins': [], 'seo_title': 'Auxora CRM source code, PHP and React', 'seo_desc': 'CRM source code with 20 ready business types, boards, reports, web forms and an Android app. Runs on your own server.',
    'notes': 'First version for sale. Not in it: WhatsApp, calls, AI, quotations, tickets, 17 more languages.'}
out.mkdir(parents=True, exist_ok=True); z = out / f"{m['slug']}-{ver}.zip"
with tempfile.TemporaryDirectory() as t, zipfile.ZipFile(z, 'w', zipfile.ZIP_DEFLATED) as o:
    subprocess.run([sys.executable, str(R / 'build/sell.py'), t + '/product.zip'], check=True)
    o.writestr('market.json', json.dumps(m, ensure_ascii=False, indent=1)); o.write(t + '/product.zip', 'product.zip')
    for n, _ in SHOTS:
        b = io.BytesIO(); Image.open(R / f'landing/screens/{n}.jpg').save(b, 'WEBP', quality=84); o.writestr(f'shots/{n}.webp', b.getvalue())
print(z, z.stat().st_size // 1024, 'KB')

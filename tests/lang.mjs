// node tests/lang.mjs <base> <code> [WxH] : which Latin words are left on each page in this language (names and data are fine)
import { chromium } from '../build/node_modules/playwright-core/index.mjs'
const [base, code, vp = '390x844'] = process.argv.slice(2), [width, height] = vp.split('x').map(Number)
const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium_headless_shell-1243/chrome-headless-shell-linux64/chrome-headless-shell' })
const p = await (await b.newContext({ viewport: { width, height }, timezoneId: 'Asia/Kolkata' })).newPage(), seen = {}
const api = (n, d) => p.evaluate(([n, d]) => fetch('/api/' + n, { method: 'POST', headers: { 'X-CRM': '1' }, body: JSON.stringify(d) }).then(r => r.json()), [n, d])
await p.goto(base); await api('login', { email: 'manager@kestrel.example', password: 'demo-login-2026' }); await api('prefs', { lang: code })
const PAGES = 'home leads leads/3 deals deals/3 activities contacts/3 companies/3 reports settings/me settings/people settings/company settings/pipelines settings/fields settings/forms settings/plan'.split(' ')
let first = 1
for (const h of PAGES) {
  await p.goto(base + '/#/' + h); if (first) { await p.reload(); first = 0 } await p.waitForTimeout(500)
  const r = await p.evaluate(() => ({ wide: Math.max(document.documentElement.scrollWidth, document.querySelector('.desk-top')?.scrollWidth || 0) - innerWidth, words: document.body.innerText.split('\n').filter(x => /[a-z]{3}/i.test(x)) }))
  if (r.wide > 0) console.log(h, r.wide + 'px too wide')
  r.words.forEach(w => { if (!seen[w]) { seen[w] = h } })
}
const by = {}; for (const w in seen) (by[seen[w]] ||= []).push(w.trim().slice(0, 50)); for (const h in by) console.log(h + ':', by[h].slice(0, 45).join(' ¦ '))
await api('prefs', { lang: 'en' }); await b.close()

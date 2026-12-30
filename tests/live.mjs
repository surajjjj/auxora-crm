// node tests/live.mjs <base> <setup key> : an unpacked live package with an empty database
import { chromium } from '../build/node_modules/playwright-core/index.mjs'
const [U, KEY] = process.argv.slice(2), b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium_headless_shell-1243/chrome-headless-shell-linux64/chrome-headless-shell' }), say = (w, x) => console.log(x ? 'ok' : 'BAD', w)
const c = await b.newContext({ viewport: { width: 1360, height: 850 }, timezoneId: 'Asia/Kolkata' }), p = await c.newPage(), bad = []; p.setDefaultTimeout(5000)
p.on('pageerror', e => bad.push(String(e))); p.on('response', r => r.status() > 399 && !r.url().includes('/api/') && bad.push(r.status() + ' ' + r.url()))
const call = (n, d = {}) => p.evaluate(([n, d]) => fetch('/api/' + n, { method: 'POST', headers: { 'X-CRM': '1' }, body: JSON.stringify(d) }).then(r => r.json()), [n, d]), who = { org: 'X', name: 'X', email: 'x@x.example', password: 'some-pass-12' }
await p.goto(U); await p.waitForTimeout(900)
say('landing page', await p.locator('h1').innerText() === 'A CRM that already knows your trade')
say('sign in link', await p.locator('.in-link').isVisible())
say('no trial button without a mail account', !(await p.locator('[data-live=signup]').first().isVisible()))
say('pictures', await p.evaluate(() => [...document.images].filter(i => i.complete && !i.naturalWidth).length === 0))
await p.goto(U + '/demo/'); await p.locator('.figures').waitFor(); say('demo', true)
await p.goto(U + '/app'); say('stranger refused', !(await call('signup', who)).ok)
await c.addCookies([{ name: 'setup', value: KEY, url: U }]); await p.goto(U + '/app#/signup'); await p.reload(); await p.waitForTimeout(500)
await p.getByLabel('Company name').fill('AUXORA'); await p.getByLabel('Your name').fill('Owner'); await p.getByLabel('Email').fill('o@a.example'); await p.getByLabel('Password').fill('some-pass-12'); await p.locator('form button[type=submit]').click(); await p.waitForTimeout(1200)
const m = await call('me'); say('first account: 5 years, all trades', m.me && m.org.ends > '2031' && Object.keys(m.industries).length === 21)
await p.goto(U + '/'); await p.waitForTimeout(700); say('signed in, / opens the program', await p.locator('.app').count() > 0)
await c.clearCookies(); await c.addCookies([{ name: 'setup', value: KEY, url: U }]); say('second account refused', !(await call('signup', who)).ok)
console.log(bad.join('\n') || 'no page errors'); await b.close()

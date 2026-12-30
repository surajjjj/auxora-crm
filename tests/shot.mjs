// node tests/shot.mjs <base> <outdir> <who> <WxH[d]> <hash>... : pictures of real screens
import { chromium } from '../build/node_modules/playwright-core/index.mjs'
const [base, out, who, vp, ...pages] = process.argv.slice(2), [w, h] = vp.replace('d', '').split('x').map(Number)
const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium_headless_shell-1243/chrome-headless-shell-linux64/chrome-headless-shell' })
const c = await b.newContext({ viewport: { width: w, height: h }, colorScheme: vp.endsWith('d') ? 'dark' : 'light', timezoneId: 'Asia/Kolkata', hasTouch: w < 700 }), p = await c.newPage(), bad = []
p.on('pageerror', e => bad.push(String(e))); p.on('console', m => m.type() === 'error' && bad.push(m.text()))
if (who !== '-') { await p.goto(base); await p.evaluate(u => fetch('/api/login', { method: 'POST', headers: { 'X-CRM': '1' }, body: JSON.stringify({ email: u + '@kestrel.example', password: 'demo-login-2026' }) }), who) }
for (const x of pages) { const [hash, act] = x.split('::'); await p.goto(base + '/#/' + hash); if (who === '-' || x === pages[0]) await p.reload(); await p.waitForTimeout(700); if (act) { await p.evaluate(a => eval(a), act); await p.waitForTimeout(600) }
  const wide = await p.evaluate(() => Math.max(document.documentElement.scrollWidth, document.querySelector('.desk-top')?.scrollWidth || 0) - innerWidth); if (wide > 0) bad.push(`${hash}: ${wide}px too wide`)
  await p.screenshot({ path: `${out}/${(hash + (act ? '-x' : '')).replace(/\W/g, '_')}-${vp}.png` }) }
console.log(bad.length ? [...new Set(bad)].join('\n') : 'no errors'); await b.close()

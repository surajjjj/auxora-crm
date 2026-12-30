// node tests/landing.mjs <base> <out> : pictures of the landing page, errors and sideways scroll
import { chromium } from '../build/node_modules/playwright-core/index.mjs'
const [base, out] = process.argv.slice(2), b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium_headless_shell-1243/chrome-headless-shell-linux64/chrome-headless-shell' })
await Promise.all((process.argv[4] ? JSON.parse(process.argv[4]) : [[1440, 900], [720, 900], [390, 844], [360, 740]]).map(async ([w, h]) => {
  const bad = [], p = await (await b.newContext({ viewport: { width: w, height: h } })).newPage(); p.on('pageerror', e => bad.push(String(e))); p.on('response', r => r.status() > 399 && bad.push(r.url()))
  await p.goto(base); await p.waitForTimeout(3600); await p.screenshot({ path: `${out}/${w}-0.png` }); const H = await p.evaluate(() => document.body.scrollHeight); let i = 1
  for (let y = h * .85; y < H - 200; y += h * .85) { await p.evaluate(y => scrollTo({ top: y, behavior: 'instant' }), y); await p.waitForTimeout(w > 1000 ? 1000 : 250); await p.screenshot({ path: `${out}/${w}-${i++}.png` }) }
  const o = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth); console.log(w, 'height', H, 'sideways', o, bad.join(' ') || 'no errors')
  if (w === 1440) { for (const k of await p.locator('.names button').all()) await k.click(); console.log('trades', await p.locator('.names button').count(), 'pictures broken', await p.evaluate(() => [...document.images].filter(i => i.complete && !i.naturalWidth).length)) }
})); await b.close()

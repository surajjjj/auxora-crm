// node tests/demo.mjs <base> [out] : the clickable demo, every business type
import { chromium } from '../build/node_modules/playwright-core/index.mjs'
const [base, out] = process.argv.slice(2), b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium_headless_shell-1243/chrome-headless-shell-linux64/chrome-headless-shell' }), bad = []; let n = 0
const run = async (vp, kinds, deep) => {
  const p = await (await b.newContext({ viewport: vp, timezoneId: 'Asia/Kolkata' })).newPage(); p.setDefaultTimeout(4000); p.on('pageerror', e => bad.push(String(e))); p.on('console', m => m.type() === 'error' && bad.push(m.text()))
  await p.goto(base); await p.locator('.figures').waitFor()
  const go = async h => { await p.evaluate(h => { location.hash = '#/' + h }, h); await p.waitForTimeout(180) }, ok = async (w, f) => { n++; try { if (await f() === false) bad.push(w) } catch (e) { bad.push(w + ': ' + e.message.split('\n')[0]) } }
  const fit = async w => ok(w, async () => (await p.evaluate(() => Math.max(document.documentElement.scrollWidth, document.querySelector('.desk-top')?.scrollWidth || 0) - innerWidth)) <= 0 && !(await p.locator('.fault').count()))
  for (const k of kinds || await p.locator('#kind option').evaluateAll(a => a.map(o => o.value))) {
    await p.selectOption('#kind', k); await p.waitForTimeout(350); await ok(k + ' home', () => p.locator('.figures').waitFor()); await fit(k + ' home fits')
    for (const h of ['leads', 'deals', 'contacts', 'reports']) { await go(h); await fit(`${k} ${h}`) }
    if (out && deep) { await go('deals'); await p.screenshot({ path: `${out}/${k}.png` }) }
  }
  if (deep) {
    await p.selectOption('#kind', 'education'); await go('leads')
    await ok('add', async () => { await p.getByRole('button', { name: 'Add enquiry' }).first().click(); await p.getByLabel('Name', { exact: false }).first().fill('Demo Visitor'); await p.getByRole('button', { name: 'Save', exact: true }).click(); await p.getByText('Demo Visitor').first().waitFor() })
    await ok('open and convert', async () => { await p.getByRole('link', { name: 'Demo Visitor' }).first().click(); await p.getByRole('button', { name: 'Convert' }).first().click(); await p.locator('.veil').getByRole('button', { name: 'Convert' }).click(); await p.locator('.track').waitFor() })
    await ok('note', async () => { await p.getByPlaceholder('Write a note, or drop a file here').fill('Hello note'); await p.getByRole('button', { name: 'Save note' }).click(); await p.getByText('Hello note').waitFor() })
    await ok('calendar', async () => { await go('activities'); await p.getByRole('button', { name: 'Calendar' }).click(); await p.locator('.cal-box').waitFor() })
    await ok('hindi', async () => { await go('settings/kind'); await p.getByText('Real estate').last().waitFor() })
    await ok('switch in settings', async () => { await p.locator('.kinds button').filter({ hasText: 'IT and software' }).click(); await p.locator('.veil').getByRole('button', { name: 'Change' }).click(); await p.getByText('Opportunities').first().waitFor() })
    for (const s of ['me', 'company', 'look', 'mail', 'plan', 'people', 'targets', 'log', 'pipelines', 'fields', 'scoring', 'assign', 'forms']) { await go('settings/' + s); await fit('settings ' + s) }
  }
}
await Promise.all([run({ width: 1360, height: 850 }, null, 1), run({ width: 390, height: 844 }, ['realestate', 'health', 'it', 'hospitality'])])
console.log(`demo: ${n - bad.length} of ${n} good`); bad.slice(0, 15).forEach(x => console.log(' ', x)); await b.close()

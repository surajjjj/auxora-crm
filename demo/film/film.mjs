import { chromium } from '/home/user/auxora-crm/build/node_modules/playwright-core/index.mjs'
import fs from 'fs'
const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium_headless_shell-1243/chrome-headless-shell-linux64/chrome-headless-shell' })
const p = await (await b.newContext({ viewport: { width: 1920, height: 1080 }, timezoneId: 'Asia/Kolkata' })).newPage(); p.setDefaultTimeout(6000); p.on('pageerror', e => console.log('ERR', String(e)))
await p.goto('http://127.0.0.1:8301/film/stage.html'); await p.evaluate(() => document.fonts.ready)
let i = 0, list = '', total = 0, x = 1500, y = 900
const dir = '/tmp/film/f', snap = async (sec = .04) => { const f = `${dir}/${String(i++).padStart(5, '0')}.jpg`; await p.screenshot({ path: f, type: 'jpeg', quality: 93 }); list += `file '${f}'\nduration ${sec}\n`; total += sec }
// voice: seconds of each scene's sentence. A scene stays until its sentence is over.
const V = JSON.parse(fs.readFileSync(process.argv[2])), marks = {}; let now = ''
const say = async k => { if (now) { const rest = marks[now] + V[now] + .5 - total; if (rest > 0) await snap(rest) } now = k; marks[k] = total + .3 }
const fade = async () => { const o = fs.readFileSync(`${dir}/${String(i - 1).padStart(5, '0')}.jpg`).toString('base64'); await p.evaluate(async o => { const m = document.createElement('img'); m.id = 'old'; m.src = 'data:image/jpeg;base64,' + o; m.style.cssText = 'position:absolute;inset:0;z-index:9'; document.body.append(m); await m.decode() }, o); for (const v of [.9, .72, .52, .33, .16, .05]) { await p.evaluate(v => { document.querySelector('#old').style.opacity = v }, v); await snap() } await p.evaluate(() => document.querySelector('#old').remove()) }
const cap = (h, s = '') => p.evaluate(([h, s]) => { document.querySelector('#cap b').textContent = h; document.querySelector('#cap span').textContent = s }, [h, s])
const cur = (on = 1) => p.evaluate(([x, y, on]) => { const c = document.querySelector('#cur'); c.style.display = on ? 'block' : 'none'; c.style.transform = `translate(${x - 6}px,${y - 3}px)` }, [x, y, on])
const to = async (tx, ty, n = 14) => { const x0 = x, y0 = y; for (let k = 1; k <= n; k++) { const t = k / n, e = t * t * (3 - 2 * t); x = x0 + (tx - x0) * e; y = y0 + (ty - y0) * e; await p.mouse.move(x, y); await cur(); await snap() } }
const F = p.frameLocator('#w'), fr = () => p.frames().find(f => f.parentFrame() && f.url().includes('demo'))
const mid = async l => { await l.waitFor(); const r = await l.boundingBox(); return [r.x + r.width / 2, r.y + r.height / 2] }
const ring = on => p.evaluate(([x, y, on]) => { const r = document.querySelector('#ring'); r.style.display = on ? 'block' : 'none'; r.style.left = x - 28 + 'px'; r.style.top = y - 28 + 'px' }, [x, y, on])
const click = async (l, n) => { await to(...await mid(l), n); await ring(1); await snap(.12); await p.mouse.down(); await p.mouse.up(); await ring(0); await p.waitForTimeout(350); await snap(.3) }
const go = async (h, k) => { if (k) { await F.locator('#kind').selectOption(k); await p.waitForTimeout(500) } await fr().evaluate(h => { location.hash = '#/' + h }, h); await p.waitForTimeout(700) }
const card = (h, s, t) => p.evaluate(([h, s, t]) => { const c = document.querySelector('#card'); c.hidden = !h; c.innerHTML = h ? `<h1>${h}</h1><h2>${s}</h2><p>${t}</p>` : '' }, [h, s, t])
const type = async (l, s) => { await click(l, 9); for (let k = 0; k < s.length; k += 2) { await p.keyboard.type(s.slice(k, k + 2)); await snap(.07) } }

await F.locator('.figures').waitFor()
await say('intro'); await card('Auxora CRM', 'Har industry ke liye ek CRM', 'Real estate, education, clinic, IT, manufacturing, finance, retail, agency, hotel, logistics, automobile, travel, events, construction, recruitment, legal, fitness, solar, telecom, NGO'); await snap(1); await say('home'); await card()
await go('home', 'realestate'); await cap('Real estate', 'Kitna bika, kitna pipeline mein hai, aaj kya karna hai'); await fade(); await snap(2)
await say('lead'); await go('leads'); await cap('Nayi enquiry', 'Bas naam aur number daalo'); await fade(); await snap(1.2)
await click(F.getByRole('button', { name: 'Add enquiry' }).first())
const sheet = F.locator('.veil')
await type(sheet.getByLabel('Name', { exact: false }).first(), 'Meera Joshi'); await type(sheet.getByLabel('Phone', { exact: false }).first(), '9000012345'); await snap(.5)
await click(sheet.getByRole('button', { name: 'Save' }).first()); await p.waitForTimeout(500); await snap(2); await p.waitForTimeout(5000)
await say('board'); await go('deals'); await cap('Bookings board', 'Card ko agle stage par kheench do'); await fade(); await snap(1.4)
const col = F.locator('.board > *'), c1 = F.locator('[draggable=true]').nth(1), [ax, ay] = await mid(c1); await to(ax, ay); const colr = await F.locator('[draggable=true]').evaluateAll(a => [...new Set(a.map(e => Math.round(e.getBoundingClientRect().x)))])
await ring(1); await snap(.15); await p.mouse.down(); const dx = (colr[1] - colr[0]) * 1.2
await c1.evaluate(e => { e.dataset.me = 1 }); const g = await c1.boundingBox()
await p.evaluate(([r, h, css]) => { const d = document.createElement('div'); d.id = 'gh'; d.style.cssText = `position:absolute;left:${r.x}px;top:${r.y}px;width:${r.width}px;height:${r.height}px;background:#fff;color:#17202b;border-radius:8px;box-shadow:0 14px 34px #0006;padding:14px;font-size:21px;font-weight:620;pointer-events:none;transform:rotate(1.500deg)`; d.textContent = h; document.body.insertBefore(d, document.querySelector('#ring')) }, [g, (await c1.innerText()).split('\n')[0]])
for (let k = 1; k <= 16; k++) { const t = k / 16, e = t * t * (3 - 2 * t); x = ax + dx * e; y = ay + 30 * e; await p.mouse.move(x, y); await cur(); await p.evaluate(([l, t]) => { const d = document.querySelector('#gh'); d.style.left = l + 'px'; d.style.top = t + 'px' }, [g.x + dx * e, g.y + 30 * e]); await ring(0); await snap() }
await p.mouse.up(); await p.evaluate(() => document.querySelector('#gh').remove()); await p.waitForTimeout(500); await snap(2.6); await cur(0); await p.waitForTimeout(5000)
for (const [k, h, s] of [['education', 'Education', 'Admissions: counselling se fee tak'], ['health', 'Clinic', 'Treatment plans: appointment se ilaaj tak'], ['manufacturing', 'Manufacturing', 'Orders: sample se purchase order tak'], ['it', 'IT company', 'Projects ke apne stages'], ['ngo', 'NGO', 'Donations: pehli baat se paisa milne tak']]) { await say(k); await go('deals', k); await cap(h, s); await fade(); await snap(1.5) }
await say('fields'); await go('deals', 'automobile'); const h = await F.locator('[draggable=true] a').first().getAttribute('href'); await go(h.replace(/^#\//, '')); await cap('Apne fields', 'Vehicle showroom ko gaadi ki jaankari, clinic ko ilaaj ki'); await fade(); await snap(1.5)
await say('reports'); await go('reports'); await cap('Reports', 'Enquiry se paise tak, aur deal kyun haari'); await fade(); await snap(1.5)
await say('phone'); await cap('Phone par bhi', 'English, Hindi aur Marathi. Android app bhi hai'); await p.evaluate(async () => { document.querySelector('#w').hidden = true; const h = document.querySelector('#phones'); h.hidden = false; h.innerHTML = [150, 750, 1350].map((x, i) => `<iframe class="win ph" style="left:${x}px" id="p${i}" src="/demo/index.html"></iframe>`).join('') })
const P = [['health', 'home'], ['education', 'leads'], ['realestate', 'home', 'hi']]
for (let k = 0; k < 3; k++) { const f = await (await p.waitForSelector('#p' + k)).contentFrame(); await f.waitForSelector('.dock'); await f.selectOption('#kind', P[k][0]); await p.waitForTimeout(500); if (P[k][2]) { await f.locator('.me').first().click(); await f.getByText('हिन्दी').first().click(); await p.waitForTimeout(900) } await f.evaluate(h => { location.hash = '#/' + h }, P[k][1]) }
await p.waitForTimeout(1200); await fade(); await snap(1.5)
await say('end'); await card('Ab khud chala ke dekho', 'crm.auxorasystems.com', 'Film ka saara data made-up hai aur awaaz AI ki hai. WhatsApp, calling aur AI features abhi CRM mein nahi hain.'); await fade(); await snap(2); await say('')
list += `file '${dir}/${String(i - 1).padStart(5, '0')}.jpg'\n`; fs.writeFileSync('/tmp/film/list.txt', list); fs.writeFileSync('/tmp/film/marks.json', JSON.stringify(marks)); console.log('seconds', total.toFixed(1), 'frames', i); await b.close()

// node tests/api.mjs [sqlite|mysql]  : starts its own server and mail catcher, uses made-up data only.
import { spawn, execFileSync } from 'node:child_process'
import net from 'node:net'
import fs from 'node:fs'
import path from 'node:path'
const kind = process.argv[2] || 'sqlite', port = kind === 'mysql' ? 8192 : 8191, smtp = port + 100
const root = path.resolve(import.meta.dirname, '..'), store = `/tmp/crm-test-${kind}`
fs.rmSync(store, { recursive: true, force: true }); fs.mkdirSync(store, { recursive: true })
const my = kind === 'mysql' ? `,'db_name'=>'crmtest','db_user'=>'crm','db_pass'=>'testonly'` : ''
if (my) execFileSync('mariadb', ['-e', 'DROP DATABASE IF EXISTS crmtest; CREATE DATABASE crmtest'])
const conf = extra => fs.writeFileSync(store + '/config.php', `<?php return ['dev'=>true${my}${extra}];`)
conf('')
const env = { ...process.env, CRM_STORAGE: store, PHP_CLI_SERVER_WORKERS: '4' }
const mails = []
const mailer = net.createServer(s => {
  let data = false, buf = ''; s.write('220 test\r\n')
  s.on('data', d => { buf += d
    for (;;) {
      if (data) { const i = buf.indexOf('\r\n.'); if (i < 0) return; const raw = buf.slice(0, i); mails.push({ raw, text: Buffer.from(raw.split('\r\n\r\n')[1].replace(/\s/g, ''), 'base64').toString() }); buf = ''; data = false; s.write('250 ok\r\n'); return }
      const i = buf.indexOf('\r\n'); if (i < 0) return
      const l = buf.slice(0, i); buf = buf.slice(i + 2)
      if (/^DATA/.test(l)) { data = true; s.write('354 go\r\n') } else if (/^QUIT/.test(l)) { s.end('221 bye\r\n') } else s.write('250 ok\r\n')
    } })
  s.on('error', () => {})
}).listen(smtp)
const setKind = (who, k) => execFileSync('php', [root + '/bin/kind.php', who, k], { env })
const code = () => mails.at(-1).text.match(/>(\d{6})</)[1]
const srv = spawn('php', ['-d', 'upload_max_filesize=20M', '-d', 'post_max_size=22M', '-S', `127.0.0.1:${port}`, '-t', root + '/public', root + '/public/index.php'], { env, stdio: ['ignore', 'ignore', 'pipe'] })
let errs = ''; srv.stderr.on('data', d => { const s = String(d); if (/PHP (Warning|Fatal|Notice|Deprecated)|Stack trace|Exception/.test(s)) errs += s })
await new Promise(r => setTimeout(r, 700))
const U = `http://127.0.0.1:${port}`
class Client {
  constructor() { this.cookie = '' }
  async call(name, body = {}, head = {}) {
    const form = body instanceof FormData
    const r = await fetch(`${U}/api/${name}`, { method: 'POST', headers: { 'X-CRM': '1', 'X-TZ': 'Asia/Kolkata', ...(form ? {} : { 'Content-Type': 'application/json' }), Cookie: this.cookie, ...head }, body: form ? body : JSON.stringify(body) })
    const c = r.headers.get('set-cookie'); if (c) this.cookie = c.split(';')[0]
    const j = await r.json(); j.status_code = r.status; if (r.status === 500) console.log(name, j.trace?.slice(0, 700)); return j
  }
  get(q) { return fetch(`${U}/api/${q}`, { headers: { Cookie: this.cookie } }) }
}
let n = 0, bad = 0
const ok = (what, c, more) => { n++; if (!c) { bad++; console.log('FAIL', what, more === undefined ? '' : JSON.stringify(more)?.slice(0, 400)) } }
try {
  const a = new Client(), b = new Client(), out = new Client()
  // sign-up and sign-in
  ok('weak password refused', (await a.call('signup', { org: 'Alpha', name: 'Asha', email: 'asha@alpha.example', password: 'short' })).field === 'password')
  ok('signup', (await a.call('signup', { org: 'Alpha', name: 'Asha', email: 'asha@alpha.example', password: 'alpha-pass-1' })).step === 'in')
  ok('second org', (await b.call('signup', { org: 'Beta', name: 'Bilal', email: 'bilal@beta.example', password: 'beta-pass-11' })).step === 'in')
  ok('same email refused', (await out.call('signup', { org: 'X', name: 'X', email: 'ASHA@alpha.example', password: 'alpha-pass-1' })).ok === false)
  const me = await a.call('me'); ok('me', me.me.name === 'Asha' && me.pipelines[0].stages.length === 6 && me.org.open, me)
  // business types
  const kinds = Object.keys((await out.call('me')).industries); ok('21 business types', kinds.length === 21, kinds)
  { const sc = new Client(); await sc.call('signup', { org: 'School', name: 'Sara', email: 'sara@school.example', password: 'school-pass-1', industry: 'education' })
    const m = await sc.call('me'), w = (await sc.call('words', { lang: 'en' })).words
    ok('school setup', m.org.industry === 'education' && !m.org.companies && !m.modules.companies && m.pipelines.length === 1 && m.pipelines[0].name === 'Admissions' && m.pipelines[0].stages.at(-2).name === 'Admitted', m.pipelines)
    ok('school fields', m.modules.leads.fields.some(f => f.k === 'x_i_course') && !m.modules.leads.fields.some(f => f.k === 'company'))
    ok('school words', w['Add deal'] === 'Add admission' && w['Also open a deal'] === 'Also open an admission' && w['Write the name of your company.'] === 'Write the name of your company.', w['Also open a deal'])
    const l = await sc.call('save', { module: 'leads', data: { name: 'Student One', phone: '9111111111', value: 50000, x_i_course: 'BBA' } }); ok('school lead', l.row?.x_i_course === 'BBA' && l.row.score === 40, l)
    const cv = await sc.call('lead_convert', { id: l.id, deal: { name: 'BBA', value: 50000 } }); ok('converts without a company', cv.deal_id > 0 && !cv.company_id, cv)
    ok('only its own type is shown', Object.keys(m.industries).join() === 'education' && m.org.industry === 'education', m.industries)
    ok('another type refused', !(await sc.call('settings_save', { part: 'industry', data: { industry: 'it' } })).ok)
    ok('client cannot open more', !(await sc.call('settings_save', { part: 'kinds', data: { kinds: ['it'] } })).ok && Object.keys((await sc.call('me')).industries).length === 1)
    setKind('sara@school.example', 'education,it'); ok('two types opened by Auxora', Object.keys((await sc.call('me')).industries).join() === 'education,it')
    ok('another type', (await sc.call('settings_save', { part: 'industry', data: { industry: 'it' } })).ok); const m2 = await sc.call('me')
    ok('old records stay', m2.pipelines.length === 2 && m2.org.companies && (await sc.call('get', { module: 'leads', id: l.id })).row.x_i_course === 'BBA', m2.pipelines)
    const e = new Client(); await e.call('signup', { org: 'E', name: 'E', email: 'e@empty.example', password: 'empty-pass-1' }); setKind('e@empty.example', 'all'); const bad = []
    for (const k of kinds) { const r = await e.call('settings_save', { part: 'industry', data: { industry: k } }), x = await e.call('me'), st = x.pipelines[0]?.stages || []; if (!r.ok || x.pipelines.length !== 1 || st.filter(s => s.kind === 'won').length !== 1 || st.filter(s => s.kind === 'lost').length !== 1 || st.length < 5 || (k !== 'other' && !x.modules.leads.fields.some(f => f.k.startsWith('x_i_')))) bad.push(k, r.error, x.pipelines.length, st.length) }
    ok('every business type can be set', !bad.length, bad)
    setKind('e@empty.example', 'health'); { const x = await e.call('me'); ok('moved to one type from the server', x.org.industry === 'health' && Object.keys(x.industries).join() === 'health' && x.pipelines.some(p => p.name === 'Treatment plans'), x.industries) }
    conf(",'kinds'=>['health']"); await new Promise(r => setTimeout(r, 3200)); { const c = new Client(), m = await c.call('me'); await c.call('signup', { org: 'One', name: 'One', email: 'o@one.example', password: 'one-pass-123', industry: 'it' }); ok('an installation for one type', Object.keys(m.industries).join() === 'health' && (await c.call('me')).org.industry === 'health', m.industries) } conf(''); await new Promise(r => setTimeout(r, 3200))
    ok('unknown type refused', !(await e.call('settings_save', { part: 'industry', data: { industry: 'zzz' } })).ok)
  }
  ok('not signed in', (await out.call('list', { module: 'leads' })).status_code === 401)
  ok('no header refused', (await a.call('list', { module: 'leads' }, { 'X-CRM': '0' })).status_code === 404)
  ok('unknown module', (await a.call('list', { module: 'users' })).status_code === 404)
  ok('internal function closed', (await a.call('user_perms')).status_code === 404)

  // leads
  const lead = async (c, d, more = {}) => c.call('save', { module: 'leads', data: d, ...more })
  const l1 = await lead(a, { name: 'Ravi Test', company: 'Ravi Works', phone: '+91 98200 11111', email: 'Ravi@Works.example', source: 'referral', value: '1,50,000', tags: ['Hot', 'Pune'] })
  ok('lead saved', l1.row?.email === 'ravi@works.example' && l1.row.value == 150000 && l1.row.tags.length === 2, l1)
  ok('score by rules', l1.row.score === 15 + 10 + 10 + 15 + 20, l1.row.score)
  ok('duplicate found', (await lead(a, { name: 'Ravi 2', phone: '098200-11111' })).dup?.length === 1)
  ok('duplicate forced', !!(await lead(a, { name: 'Ravi 2', phone: '098200-11111' }, { force: 1 })).id)
  ok('other org has no duplicate', !!(await lead(b, { name: 'Ravi B', phone: '9820011111' })).id)
  ok('name needed', (await lead(a, { name: ' ' })).field === 'name')
  ok('bad email', (await lead(a, { name: 'x', email: 'nope' })).field === 'email')
  ok('bad choice', (await lead(a, { name: 'x', source: 'zzz' })).field === 'source')
  ok('score cannot be sent', (await lead(a, { name: 'Zero', score: 99 })).row.score === 0)
  ok('converted cannot be set by hand', (await lead(a, { name: 'Zero2', status: 'converted' })).field === 'status')
  const ch = await a.call('save', { module: 'leads', id: l1.id, rev: 1, data: { status: 'qualified' } }); ok('edit', ch.row.status === 'qualified' && ch.row.score === 90, ch)
  ok('stale edit refused', (await a.call('save', { module: 'leads', id: l1.id, rev: 1, data: { status: 'new' } })).status_code === 409)

  // tenant wall
  ok('B cannot open', (await b.call('get', { module: 'leads', id: l1.id })).status_code === 404)
  ok('B cannot edit', (await b.call('save', { module: 'leads', id: l1.id, data: { name: 'hack' } })).status_code === 404)
  ok('B cannot delete', (await b.call('delete', { module: 'leads', ids: [l1.id] })).status_code === 404)
  ok('B cannot read timeline', (await b.call('timeline', { module: 'leads', id: l1.id })).status_code === 404)
  ok('B list is its own', (await b.call('list', { module: 'leads' })).rows.every(r => r.name === 'Ravi B'))
  ok('B search is its own', (await b.call('search', { q: 'Ravi' })).found.length === 1)
  ok('B cannot use owner of A', (await lead(b, { name: 'y', owner_id: me.me.id })).field === 'owner_id')

  // filters
  const L = async (f, more = {}) => (await a.call('list', { module: 'leads', filters: f, ...more }))
  ok('filter tag', (await L([{ f: 'tags', op: 'is', v: ['Hot'] }])).total === 1)
  ok('filter more', (await L([{ f: 'value', op: 'more', v: 100000 }])).total === 1)
  ok('filter when', (await L([{ f: 'created_at', op: 'when', v: 'today' }])).total === 3)
  ok('filter empty', (await L([{ f: 'phone', op: 'empty' }])).total === 1)
  ok('filter mine', (await L([{ f: 'owner_id', op: 'is', v: ['me'] }])).total === 3)
  ok('bad field name', (await L([{ f: "id) OR 1=1 --", op: 'is', v: 1 }])).ok === false)
  ok('bad sort', (await a.call('list', { module: 'leads', sort: 'pass' })).ok === false)
  ok('search phone', (await a.call('list', { module: 'leads', q: '98200 11111' })).total === 2)
  ok('percent is a plain letter', (await a.call('list', { module: 'leads', q: '%' })).total === 0)

  // own fields
  const f = await a.call('field_save', { module: 'leads', label: 'Seats', type: 'int' }); ok('own field', !!f.id, f)
  const fm = (await a.call('me')).modules.leads.fields.find(x => x.label === 'Seats').k
  ok('own field value', (await a.call('save', { module: 'leads', id: l1.id, data: { [fm]: '40' } })).row[fm] == 40)
  ok('own field filter', (await L([{ f: fm, op: 'more', v: 9 }])).total === 1)
  ok('own field sort', (await a.call('list', { module: 'leads', sort: fm, dir: 'desc' })).rows[0].id == l1.id)
  ok('own field checked', (await a.call('save', { module: 'leads', id: l1.id, data: { [fm]: 'abc' } })).field === fm)

  // notes, files, activities, timeline
  { // phone app: repeats and changes
    const id = '5f0c1a52-1111-4222-8333-944444444444', H = { 'X-Request-Id': id }, body = { module: 'leads', data: { name: 'Twice Sent', phone: '9222222222' } }
    const [x, y] = await Promise.all([a.call('save', body, H), a.call('save', body, H)]), z = await a.call('save', body, H)
    ok('same request runs once', x.id > 0 && x.id === y.id && z.id === x.id && z.again === 1 && (await a.call('list', { module: 'leads', q: 'Twice Sent' })).total === 1, [x.id, y.id, z.id])
    ok('a doubt is not remembered', !!(await a.call('save', body, { 'X-Request-Id': id + 'a' })).dup && (await a.call('save', { ...body, force: 1 }, { 'X-Request-Id': id + 'a' })).id > x.id)
    { const o = await b.call('save', body, H); ok('key of another person', o.id > 0 && o.id !== x.id); await b.call('delete', { module: 'leads', ids: [o.id] }) }
    const all = { leads: new Map(), contacts: new Map(), companies: new Map(), deals: new Map(), activities: new Map() }; let cur = '', turns = 0, r
    const pull = async (who, map, since) => { let c = since, k = 0, res; do { res = await who.call('changes', { since: c, per: 3 }); for (const m in res.rows) { res.rows[m].forEach(q => map[m]?.set(q.id, q)); res.gone[m].forEach(i => map[m]?.delete(i)) } c = res.cursor; k++ } while (res.more && k < 200); return [c, k, res] }
    ;[cur, turns, r] = await pull(a, all, ''); const want = {}; for (const m in all) want[m] = (await a.call('list', { module: m, per: 200 })).total
    ok('changes: first read is complete', turns < 200 && Object.keys(all).every(m => all[m].size === want[m]), [turns, want]); ok('changes: only own organisation', ![...all.leads.values()].some(q => q.name === 'Student One'))
    const like = (await a.call('list', { module: 'leads', q: 'Twice Sent' })).rows[0]; ok('changes: rows like list', JSON.stringify(Object.keys(all.leads.get(like.id)).sort()) === JSON.stringify(Object.keys(like).sort()))
    await a.call('delete', { module: 'leads', ids: [x.id] }); await a.call('save', { module: 'leads', id: like.id === x.id ? x.id + 1 : like.id, data: { city: 'Pune' } })
    ;[cur, turns, r] = await pull(a, all, cur); ok('changes: deleted and changed', !all.leads.has(x.id) && [...all.leads.values()].some(q => q.city === 'Pune') && !r.reset)
    for (const q of (await a.call('list', { module: 'leads', q: 'Twice Sent' })).rows) await a.call('delete', { module: 'leads', ids: [q.id] })
  }
  ok('note', !!(await a.call('note_save', { module: 'leads', record_id: l1.id, body: 'Met at expo' })).id)
  const up = (name, body, c = a, id = l1.id) => { const d = new FormData(); d.set('module', 'leads'); d.set('record_id', id); d.set('file', new Blob([body]), name); return c.call('file_add', d) }
  const fl = await up('plan.pdf', '%PDF-1.4 test'); ok('file added', !!fl.id, fl)
  ok('php file refused', (await up('x.php', '<?php')).ok === false)
  ok('B cannot add file', (await up('a.pdf', 'x', b)).status_code === 404)
  const g = await a.get('file?id=' + fl.id); ok('file comes back', (await g.text()) === '%PDF-1.4 test' && /attachment/.test(g.headers.get('content-disposition')))
  ok('B cannot open file', (await b.get('file?id=' + fl.id)).status === 404)
  const past = new Date(Date.now() - 3600e3).toISOString(), soon = new Date(Date.now() + 600e3).toISOString()
  const act = await a.call('save', { module: 'activities', data: { kind: 'call', subject: 'Call Ravi', due_at: soon, module: 'leads', record_id: l1.id, remind: 15, recur: 'weekly' } }); ok('activity', act.row?.names.record_id === 'Ravi Test', act)
  ok('activity on foreign record refused', (await b.call('save', { module: 'activities', data: { subject: 'x', module: 'leads', record_id: l1.id } })).status_code === 404)
  ok('end before start', (await a.call('save', { module: 'activities', data: { subject: 'x', due_at: soon, end_at: past } })).field === 'end_at')
  const no = await a.call('notices'); ok('reminder made once', no.rows.length === 1 && (await a.call('notices')).rows.length === 1, no)
  const dn = await a.call('activity_done', { id: act.id, outcome: 'Wants a quote' }); ok('repeats', !!dn.next)
  const nx = await a.call('get', { module: 'activities', id: dn.next }); ok('next week', Math.round((Date.parse(nx.row.due_at.replace(' ', 'T') + 'Z') - Date.parse(soon)) / 864e5) === 7)
  const tl = await a.call('timeline', { module: 'leads', id: l1.id }); ok('timeline', ['note', 'file', 'done', 'log'].every(t => tl.past.some(x => x.t === t)) && tl.open.length === 1, tl)

  // convert
  const cv = await a.call('lead_convert', { id: l1.id, deal: { name: 'Ravi fit-out', value: 150000 } }); ok('convert', cv.contact_id && cv.company_id && cv.deal_id, cv)
  ok('convert once', (await a.call('lead_convert', { id: l1.id })).ok === false)
  ok('history moved', (await a.call('timeline', { module: 'contacts', id: cv.contact_id })).past.some(x => x.body === 'Met at expo'))
  const co = await a.call('get', { module: 'companies', id: cv.company_id }); ok('company page', co.rel.deals.length === 1 && co.rel.contacts.length === 1 && co.row.health.score > 0, co)

  // deals
  const st = me.pipelines[0].stages, s = k => st.find(x => x.kind === k).id
  ok('stage only by moving', (await a.call('save', { module: 'deals', id: cv.deal_id, data: { stage_id: st[1].id } })).field === 'stage_id')
  await a.call('deal_move', { id: cv.deal_id, stage_id: st[2].id })
  const d1 = await a.call('get', { module: 'deals', id: cv.deal_id }); ok('moved', d1.row.stage_id == st[2].id && d1.row.chance == 50 && d1.row.risk.includes('No next step planned'), d1)
  ok('lost needs a reason', (await a.call('deal_move', { id: cv.deal_id, stage_id: s('lost') })).field === 'lost_reason')
  ok('B cannot move', (await b.call('deal_move', { id: cv.deal_id, stage_id: st[1].id })).status_code === 404)
  const bd = await a.call('board', {}); ok('board sums', bd.stages[2].value === 150000 && bd.stages[2].weighted === 75000, bd.stages[2])
  await a.call('deal_move', { id: cv.deal_id, stage_id: s('won') })
  const d2 = await a.call('get', { module: 'deals', id: cv.deal_id }); ok('won', d2.row.status === 'won' && d2.row.closed_at)
  ok('company becomes customer', (await a.call('get', { module: 'companies', id: cv.company_id })).row.kind === 'customer')
  const nd = await a.call('save', { module: 'deals', data: { name: 'No value' } }); ok('won needs a value', (await a.call('deal_move', { id: nd.id, stage_id: s('won') })).field === 'value')
  const db = await a.call('dashboard', { range: 'month' }); ok('dashboard', db.tiles.won.now === 150000 && db.tiles.leads.now === 3 && db.tiles.rate.now === 33.3 && db.months.length === 15, db.tiles)
  const rp = await a.call('reports', { range: 'month' }); ok('reports', rp.funnel.won === 1 && rp.closed[0].value === 150000, rp)
  ok('circle refused', await (async () => { const x = await a.call('save', { module: 'companies', data: { name: 'Child', parent_id: cv.company_id } }); return (await a.call('save', { module: 'companies', id: cv.company_id, data: { parent_id: x.id } })).field === 'parent_id' })())

  // import and export
  const imp = (name, body) => { const d = new FormData(); d.set('module', 'leads'); d.set('file', new Blob([body]), name); return a.call('import_read', d) }
  const r1 = await imp('l.csv', 'Full Name,Mobile,Email ID,Source,Expected value\n"Kiran, Rao",9811111111,kiran@k.example,Referral,"2,00,000"\nBad One,abc,,,\nRavi again,9820011111,,,\n'); ok('import guess', r1.map?.join() === 'name,phone,email,source,value', r1)
  const r2 = await a.call('import_run', { module: 'leads', ticket: r1.ticket, map: r1.map, dup: 'skip' }); ok('import', r2.added === 1 && r2.skipped === 1 && r2.bad.length === 1 && r2.bad[0].line === 3, r2)
  ok('import value', (await a.call('list', { module: 'leads', q: 'Kiran' })).rows[0].value == 200000)
  await lead(a, { name: '=HYPERLINK("x")', phone: '+91 97000 00000' })
  const csv = await (await a.get('export?module=leads&type=csv')).text(); ok('csv safe', csv.includes(`"'=HYPERLINK`) && csv.includes('+91 97000 00000') && !csv.includes('Ravi B'), csv.slice(0, 300))
  const x = Buffer.from(await (await a.get('export?module=leads')).arrayBuffer()); ok('xlsx', x.slice(0, 2).toString() === 'PK')
  const r3 = await imp('back.xlsx', x); ok('xlsx reads back', r3.total === 5 && r3.map.includes('name') && r3.map.includes('owner_id'), r3)
  ok('all data', (await a.get('export_all')).status === 200)
  ok('temp files gone', fs.readdirSync(store + '/tmp').filter(f => /xlsx|csv/.test(f)).length === 0)

  // rights
  const pp = await a.call('people'), role = k => pp.roles.find(r => r.name === k).id
  const mk = (nm, r, more = {}) => a.call('user_save', { name: nm, email: nm.toLowerCase() + '@alpha.example', role_id: role(r), active: 1, password: 'person-pass-1', ...more })
  const sale = await mk('Sam', 'Sales person'), mgr = await mk('Mia', 'Sales manager'); await a.call('user_save', { id: sale.id, name: 'Sam', email: 'sam@alpha.example', role_id: role('Sales person'), active: 1, manager_id: mgr.id })
  const sam = new Client(), mia = new Client()
  ok('sam in', (await sam.call('login', { email: 'sam@alpha.example', password: 'person-pass-1' })).step === 'in'); await mia.call('login', { email: 'mia@alpha.example', password: 'person-pass-1' })
  ok('sam sees nothing of others', (await sam.call('list', { module: 'leads' })).total === 0)
  const sl = await lead(sam, { name: 'Sam lead', phone: '9000012345' }); ok('sam own lead', (await sam.call('list', { module: 'leads' })).total === 1)
  ok('mia sees the team', (await mia.call('list', { module: 'leads' })).total === 1)
  ok('sam cannot delete', (await sam.call('delete', { module: 'leads', ids: [sl.id] })).status_code === 403)
  ok('sam cannot export', (await sam.get('export?module=leads')).status === 403)
  ok('sam cannot give away', (await lead(sam, { name: 'q', owner_id: me.me.id })).status_code === 403)
  const tw = await lead(sam, { name: 'q', phone: '9811111111' }); ok('hidden duplicate shows only name', tw.dup[0].open === 0 && tw.dup[0].email === undefined, tw)
  ok('sam no settings', (await sam.call('settings')).status_code === 403 && (await sam.call('people')).status_code === 403 && (await sam.call('log')).status_code === 403)
  ok('mia cannot add people', (await mia.call('user_save', { name: 'z', email: 'z@z.example', role_id: role('Viewer'), active: 1, password: 'person-pass-1' })).status_code === 403)
  await a.call('user_save', { id: mgr.id, name: 'Mia', email: 'mia@alpha.example', role_id: role('Sales manager'), active: 1, perms: { leads: { acts: ['see', 'edit'], scope: 'team' }, people: { acts: ['see', 'edit'] } } })
  ok('own rights replace role', (await mia.call('list', { module: 'deals' })).status_code === 403)
  { // sharing rules on, and a person who sees only the own records adds a lead
    await a.call('settings_save', { part: 'assign', data: { mode: 'turn', users: [(await a.call('me')).me.id] } })
    await a.call('user_save', { id: mgr.id, name: 'Mia', email: 'mia@alpha.example', role_id: role('Sales manager'), active: 1, perms: { leads: { acts: ['see', 'add', 'edit'], scope: 'own' } } }); const r = await mia.call('save', { module: 'leads', data: { name: 'Mine Alone' } }); ok('own lead stays with the person', r.ok && r.row.owner_id == mgr.id, r); await a.call('delete', { module: 'leads', ids: [r.id] })
    await a.call('settings_save', { part: 'assign', data: { mode: 'off', users: [] } }); await a.call('user_save', { id: mgr.id, name: 'Mia', email: 'mia@alpha.example', role_id: role('Sales manager'), active: 1, perms: { leads: { acts: ['see', 'edit'], scope: 'team' }, people: { acts: ['see', 'edit'] } } })
  }
  { // a person who sees only the team: records handed away are gone, a change of rights starts again
    let c = '', r; const seen = new Set(); do { r = await mia.call('changes', { since: c, per: 50 }); (r.rows.leads || []).forEach(q => seen.add(q.id)); c = r.cursor } while (r.more)
    ok('changes: only what the rights show', seen.size === (await mia.call('list', { module: 'leads', per: 200 })).total && !r.rows.deals, [seen.size, Object.keys(r.rows)])
    const l = (await a.call('save', { module: 'leads', data: { name: 'Moves Away', owner_id: mgr.id } })).id; r = await mia.call('changes', { since: c }); c = r.cursor; const came = r.rows.leads.some(q => q.id === l), boss = (await a.call('me')).me.id
    await a.call('save', { module: 'leads', id: l, data: { owner_id: boss } }); r = await mia.call('changes', { since: c }); ok('changes: handed away', came && r.gone.leads.includes(l) && !r.rows.leads.some(q => q.id === l), [came, r.gone])
    await a.call('delete', { module: 'leads', ids: [l] })
    await a.call('user_save', { id: mgr.id, name: 'Mia', email: 'mia@alpha.example', role_id: role('Sales manager'), active: 1, perms: { leads: { acts: ['see', 'edit'], scope: 'own' }, people: { acts: ['see', 'edit'] } } }); r = await mia.call('changes', { since: r.cursor }); ok('changes: other rights start again', r.reset === 1)
    await a.call('user_save', { id: mgr.id, name: 'Mia', email: 'mia@alpha.example', role_id: role('Sales manager'), active: 1, perms: { leads: { acts: ['see', 'edit'], scope: 'team' }, people: { acts: ['see', 'edit'] } } })
  }
  ok('cannot give more than you have', (await mia.call('role_save', { name: 'Boss', perms: { deals: { acts: ['see'], scope: 'all' } } })).status_code === 403)
  ok('cannot make an owner', (await mia.call('user_save', { name: 'z', email: 'z@z.example', role_id: role('Owner'), active: 1, password: 'person-pass-1' })).status_code === 403)
  ok('cannot take over the owner', (await mia.call('user_save', { id: me.me.id, name: 'z', email: 'z@z.example', role_id: role('Owner'), active: 1, password: 'person-pass-1' })).status_code === 403)
  ok('cannot raise a person by role', (await mia.call('user_save', { id: sale.id, name: 'Sam', email: 'sam@alpha.example', role_id: role('Viewer'), active: 1 })).status_code === 403)
  ok('owner cannot switch off self', (await a.call('user_save', { id: me.me.id, name: 'Asha', email: 'asha@alpha.example', role_id: role('Owner'), active: 0 })).ok === false)
  await a.call('user_save', { id: sale.id, name: 'Sam', email: 'sam@alpha.example', role_id: role('Sales person'), active: 0 }); ok('switched off at once', (await sam.call('list', { module: 'leads' })).status_code === 401)

  // bulk, bin
  const two = (await a.call('list', { module: 'leads' })).rows.slice(0, 2).map(r => r.id)
  ok('bulk', (await a.call('bulk', { module: 'leads', ids: two, set: { source: 'event' }, tags: ['Batch'] })).done === 2 && (await L([{ f: 'tags', op: 'is', v: ['Batch'] }])).total === 2)
  const bin0 = (await a.call('list', { module: 'leads', bin: 1 })).total; await a.call('delete', { module: 'leads', ids: two }); ok('in the bin', (await a.call('list', { module: 'leads', bin: 1 })).total === bin0 + 2)
  await a.call('restore', { module: 'leads', ids: two }); ok('back again', (await a.call('list', { module: 'leads', bin: 1 })).total === bin0)

  // settings
  ok('sharing in turns', await (async () => { await a.call('settings_save', { part: 'assign', data: { mode: 'turn', users: [me.me.id, mgr.id] } }); const o = []; for (let i = 0; i < 3; i++) o.push((await lead(a, { name: 'turn' + i })).row.owner_id); return o[0] !== o[1] && o[0] === o[2] })())
  ok('currency locked', (await a.call('settings_save', { part: 'org', data: { name: 'Alpha', email: 'a@alpha.example', currency: 'USD', tz: 'Asia/Kolkata', country: 'IN' } })).field === 'currency')
  const pl = (await a.call('me')).pipelines[0]
  ok('stage with deals stays', (await a.call('pipeline_save', { id: pl.id, name: pl.name, stages: pl.stages.filter(x => x.kind !== 'won').concat({ name: 'Won 2', kind: 'won' }) })).ok === false && (await a.call('me')).pipelines[0].stages.length === 6)
  ok('B cannot touch pipeline', (await b.call('pipeline_save', { id: pl.id, name: 'x', stages: pl.stages })).status_code === 404)
  ok('view', !!(await a.call('view_save', { module: 'leads', name: 'Hot', conf: { filters: [{ f: 'status', op: 'is', v: ['new'] }] } })).id)
  ok('mail', (await a.call('settings_save', { part: 'mail', data: { host: '127.0.0.1', port: smtp, user: '', from: 'crm@alpha.example', name: 'Alpha' } })).ok && mails.length === 1)
  ok('mail password never sent back', (await a.call('settings')).mail.pass === undefined)

  // web form
  const fo = await a.call('form_save', { name: 'Site', active: 1, conf: { fields: [{ k: 'phone', req: 1 }, { k: 'about' }], consent: 'I agree' } }), tk = (await a.call('settings')).forms.find(z => z.id == fo.id).token
  const pg = await fetch(`${U}/f/${tk}`); ok('form page', pg.status === 200 && (await pg.text()).includes('name="phone"'))
  ok('form needs consent', (await out.call('form_submit', { token: tk, data: { name: 'Web Person', phone: '9777700000' } })).field === 'consent')
  ok('form makes a lead', (await out.call('form_submit', { token: tk, consent: 1, data: { name: 'Web Person', phone: '9777700000', status: 'converted' } })).ok && (await a.call('list', { module: 'leads', q: 'Web Person' })).rows[0]?.source === 'website')
  await out.call('form_submit', { token: tk, consent: 1, data: { name: 'Web Person', phone: '+91 97777 00000', about: 'Again' } }); ok('same person, one lead', (await a.call('list', { module: 'leads', q: 'Web Person' })).total === 1)
  ok('closed form', (await out.call('form_submit', { token: 'f'.repeat(24) })).status_code === 404)

  // 2-step and forgot password
  const t2 = await a.call('two_step', { on: 1 }); ok('wrong code', (await a.call('two_step', { on: 1, ticket: t2.ticket, code: code() === '111111' ? '222222' : '111111' })).ok === false); ok('2-step on', (await a.call('two_step', { on: 1, ticket: t2.ticket, code: code() })).on)
  const a2 = new Client(), li = await a2.call('login', { email: 'asha@alpha.example', password: 'alpha-pass-1' }); ok('asks for a code', li.step === 'code' && !a2.cookie)
  ok('code works', (await a2.call('login_code', { ticket: li.ticket, code: code() })).step === 'in' && (await a2.call('me')).me.name === 'Asha')
  ok('code works once', (await a2.call('login_code', { ticket: li.ticket, code: code() })).ok === false)
  const li2 = await out.call('login', { email: 'asha@alpha.example', password: 'alpha-pass-1' }), real = code(); for (let i = 0; i < 5; i++) await out.call('login_code', { ticket: li2.ticket, code: real === '000000' ? '1' : '000000' }); ok('five tries only', (await out.call('login_code', { ticket: li2.ticket, code: real })).ok === false)
  const fg = await out.call('forgot', { email: 'asha@alpha.example' }), fx = await out.call('forgot', { email: 'nobody@alpha.example' }); ok('forgot does not tell', fg.ticket.length === fx.ticket.length && mails.length === 5, mails.length)
  ok('reset', (await out.call('reset', { ticket: fg.ticket, code: code(), password: 'alpha-pass-2' })).ok); ok('old logins closed', (await a.call('list', { module: 'leads' })).status_code === 401)
  const li3 = await a.call('login', { email: 'asha@alpha.example', password: 'alpha-pass-2' }); await a.call('login_code', { ticket: li3.ticket, code: code() })
  // phone app
  const ap = await new Client().call('login', { email: 'bilal@beta.example', password: 'beta-pass-11' }, { 'X-CRM-App': 'android' }); ok('app token', ap.token?.length === 64)
  ok('app call', (await new Client().call('list', { module: 'leads' }, { Authorization: 'Bearer ' + ap.token })).total === 1)
  let last; for (let i = 0; i < 11; i++) last = await out.call('login', { email: 'mia@alpha.example', password: 'wrong' + i }); ok('login slows down', last.status_code === 429)

  // languages
  ok('own words', (await a.call('translations', { lang: 'en', set: { 'Leads': 'Enquiries' } })).ok)
  ok('log', (await a.call('log', { act: 'won' })).total === 1)

  // plan over: read only
  const sql = q => my ? execFileSync('mariadb', ['crmtest', '-e', q]) : execFileSync('php', ['-r', `(new PDO('sqlite:${store}/crm.sqlite'))->exec("${q}");`])
  sql("UPDATE orgs SET trial_ends='2020-01-01 00:00:00' WHERE name='Beta'")
  ok('over: no new records', (await lead(b, { name: 'late' })).status_code === 402)
  ok('over: reading and download stay', (await b.call('list', { module: 'leads' })).total === 1 && (await b.get('export?module=leads')).status === 200)
  ok('over: targets closed', (await b.call('targets', { amounts: {} })).status_code === 402 && (await b.call('targets')).ok)

  // backup, reminder mail, restore
  conf(`,'mail'=>['host'=>'127.0.0.1','port'=>${smtp},'user'=>'','from'=>'support@aux.example']`)
  const d3 = new Date(Date.now() + 3 * 864e5).toISOString().slice(0, 19).replace('T', ' '); sql(`UPDATE orgs SET trial_ends='${d3}' WHERE name='School'`)
  const run = f => new Promise(r => { let o = ''; const p = spawn('php', f, { env }); p.stdout.on('data', d => o += d); p.stderr.on('data', d => o += d); p.on('close', c => r([c, o])) })
  const m0 = mails.length; await run([root + '/cron.php']); ok('reminder mail', mails.length === m0 + 1 && mails.at(-1).text.includes('Nothing is deleted'), mails.at(-1)?.text); await run([root + '/cron.php']); ok('mail once', mails.length === m0 + 1)
  const bk = fs.readdirSync(store + '/backup'); ok('one backup a day', bk.length === 1); ok('backup is sealed', !fs.readFileSync(`${store}/backup/${bk[0]}`).includes('Ravi'))
  ok('restore refuses full database', (await run([root + '/bin/restore.php', `${store}/backup/${bk[0]}`]))[0] === 1)
  const s3 = store + '-back'; fs.rmSync(s3, { recursive: true, force: true }); fs.mkdirSync(s3); fs.copyFileSync(store + '/app.key', s3 + '/app.key'); env.CRM_STORAGE = s3
  const rs = await run([root + '/bin/restore.php', `${store}/backup/${bk[0]}`]); ok('restore', rs[0] === 0 && /1 files/.test(rs[1]), rs)
  ok('no PHP warnings', !errs, errs.slice(0, 900))
} catch (e) { bad++; console.log('STOPPED', e) }
console.log(`${kind}: ${n - bad} of ${n} passed`)
srv.kill(); mailer.close(); process.exit(bad ? 1 : 0)

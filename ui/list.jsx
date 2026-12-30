// The list screen: search, filters, saved views, columns, bulk changes, import, export, bin.
import React, { useEffect, useRef, useState } from 'react'
import { ArrowDown, ArrowUp, Columns3, Download, FileUp, Filter, MoreHorizontal, Pencil, Plus, RotateCcw, Search, Star, Trash2, UserRound, X } from 'lucide-react'
import { Bad, Blank, Btn, Load, Menu, Pick, Row, Sheet, State, Tags, Text, Tick, api, cx, download, go, money, num, t, L, useApp, useAsk, useLoad, useUsers, when, at, short } from './core.jsx'
import { Editor, Show, choices, label } from './form.jsx'

const WHEN = { overdue: L('Before now'), today: L('Today'), tomorrow: L('Tomorrow'), next7: L('Next 7 days'), last7: L('Last 7 days'), last30: L('Last 30 days'), month: L('This month'), lastmonth: L('Last month'), nextmonth: L('Next month') }
const OPS = { is: L('is'), not: L('is not'), has: L('contains'), more: L('at least'), less: L('at most'), when: L('is in'), filled: L('is filled'), empty: L('is empty') }
const opsFor = f => ['select', 'user', 'pipeline', 'stage'].includes(f.type) ? ['is', 'not', 'filled', 'empty'] : f.type === 'tags' ? ['is', 'filled', 'empty'] : ['money', 'int'].includes(f.type) ? ['more', 'less', 'is', 'empty'] : ['date', 'datetime'].includes(f.type) ? ['when', 'filled', 'empty'] : f.type === 'bool' ? ['is'] : ['has', 'is', 'filled', 'empty']
const optsFor = (f, boot) => f.type === 'user' ? [['me', t('Me')], ...boot.users.map(u => [u.id, u.name])] : f.type === 'stage' ? boot.pipelines.flatMap(p => p.stages.map(s => [s.id, boot.pipelines.length > 1 ? `${p.name}: ${s.name}` : s.name])) : f.type === 'pipeline' ? boot.pipelines.map(p => [p.id, p.name]) : choices(f, boot)

/** A few ready lists per module, so the first click is already useful. */
const READY = {
  leads: [[L('All leads'), []], [L('My open leads'), [{ f: 'owner_id', op: 'is', v: ['me'] }, { f: 'status', op: 'is', v: ['new', 'working', 'qualified'] }]], [L('New'), [{ f: 'status', op: 'is', v: ['new'] }]], [L('Hot'), [{ f: 'score', op: 'more', v: 60 }, { f: 'status', op: 'not', v: ['converted', 'unfit'] }]]],
  contacts: [[L('All contacts'), []], [L('Mine'), [{ f: 'owner_id', op: 'is', v: ['me'] }]]],
  companies: [[L('All companies'), []], [L('Customers'), [{ f: 'kind', op: 'is', v: ['customer'] }]], [L('Mine'), [{ f: 'owner_id', op: 'is', v: ['me'] }]]],
  deals: [[L('Open deals'), [{ f: 'status', op: 'is', v: ['open'] }]], [L('Closing this month'), [{ f: 'status', op: 'is', v: ['open'] }, { f: 'close_date', op: 'when', v: 'month' }]], [L('Won'), [{ f: 'status', op: 'is', v: ['won'] }]], [L('Lost'), [{ f: 'status', op: 'is', v: ['lost'] }]], [L('All deals'), []]],
  activities: [[L('Open'), [{ f: 'status', op: 'is', v: ['open'] }]], [L('Late'), [{ f: 'status', op: 'is', v: ['open'] }, { f: 'due_at', op: 'when', v: 'overdue' }]], [L('Done'), [{ f: 'status', op: 'is', v: ['done'] }]], [L('All activities'), []]],
}
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b)
const KEEP = {} // what the person was looking at, per module, while the app is open

export function filterWords(x, m, boot) {
  const f = m.fields.find(f => f.k === x.f); if (!f) return ''
  const o = ['select', 'user', 'pipeline', 'stage'].includes(f.type) ? optsFor(f, boot) : null
  const v = ['filled', 'empty'].includes(x.op) ? '' : x.op === 'when' ? t(WHEN[x.v]) : f.type === 'bool' ? (+x.v ? t('Yes') : t('No')) : o ? [].concat(x.v).map(i => o.find(([k]) => k == i)?.[1]).filter(Boolean).join(', ') : f.type === 'money' ? money(x.v) : [].concat(x.v).join(', ')
  return `${label(f)} ${t(OPS[x.op])} ${v}`.trim()
}

function FilterSheet({ m, value, onClose, onSet }) {
  const { boot } = useApp(), [rows, set] = useState(value.length ? value : [{ f: m.fields[0].k, op: 'has', v: '' }])
  const fs = m.fields.filter(f => !['ref', 'link', 'module', 'long'].includes(f.type))
  const put = (i, x) => set(rows.map((r, j) => j === i ? { ...r, ...x } : r))
  const done = rows.filter(r => ['filled', 'empty'].includes(r.op) || (Array.isArray(r.v) ? r.v.length : r.v !== ''))
  return <Sheet side title={t('Filter')} onClose={onClose} foot={<><Btn onClick={() => { onSet([]); onClose() }}>{t('Clear all')}</Btn><Btn kind="main" onClick={() => { onSet(done); onClose() }}>{t('Show results')}</Btn></>}>
    <div className="filters">{rows.map((r, i) => { const f = m.fields.find(f => f.k === r.f), many = ['select', 'user', 'pipeline', 'stage'].includes(f.type)
      return <fieldset key={i}><legend className="hear">{t('Rule {n}', { n: i + 1 })}</legend>
        <Pick aria-label={t('Field')} value={r.f} onChange={k => { const nf = m.fields.find(f => f.k === k), op = opsFor(nf)[0]; put(i, { f: k, op, v: op === 'when' ? 'today' : nf.type === 'bool' ? 1 : ['select', 'user', 'stage', 'pipeline', 'tags'].includes(nf.type) ? [] : '' }) }} options={fs.map(f => [f.k, label(f)])} />
        <Pick aria-label={t('Rule')} value={r.op} onChange={op => put(i, { op })} options={opsFor(f).map(o => [o, t(OPS[o])])} />
        <Btn kind="quiet" icon={X} aria-label={t('Remove')} onClick={() => set(rows.filter((_, j) => j !== i))} />
        {!['filled', 'empty'].includes(r.op) && (r.op === 'when' ? <Pick aria-label={t('Period')} value={r.v} onChange={v => put(i, { v })} options={Object.entries(WHEN).map(([k, v]) => [k, t(v)])} />
          : many ? <div className="ticks">{optsFor(f, boot).map(([k, w]) => <Tick key={k} value={r.v.some(z => z == k)} onChange={on => put(i, { v: on ? [...r.v, k] : r.v.filter(z => z != k) })}>{w}</Tick>)}</div>
          : f.type === 'tags' ? <Tags value={r.v} onChange={v => put(i, { v })} /> : f.type === 'bool' ? <Pick aria-label={t('Value')} value={r.v} onChange={v => put(i, { v })} options={[[1, t('Yes')], [0, t('No')]]} />
          : <Text aria-label={t('Value')} value={r.v} inputMode={['money', 'int'].includes(f.type) ? 'decimal' : undefined} onChange={v => put(i, { v })} />)}
      </fieldset> })}</div>
    <Btn kind="link" icon={Plus} onClick={() => set([...rows, { f: 'name' in m.fields ? 'name' : m.fields[0].k, op: opsFor(m.fields[0])[0], v: '' }])}>{t('Add a rule')}</Btn>
  </Sheet>
}

function ColSheet({ m, value, onClose, onSet }) {
  const [c, set] = useState(value), fs = m.fields.filter(f => !['long', 'module'].includes(f.type) && f.k !== m.fields[0].k || f.k === 'kind')
  return <Sheet side title={t('Columns')} onClose={onClose} foot={<Btn kind="main" onClick={() => { onSet(c); onClose() }}>{t('Save')}</Btn>}><div className="ticks one">{fs.map(f => <Tick key={f.k} value={c.includes(f.k)} onChange={on => set(on ? [...c, f.k] : c.filter(x => x !== f.k))}>{label(f)}</Tick>)}</div></Sheet>
}

function BulkSheet({ module, ids, onClose, onDone }) {
  const { boot, toast } = useApp(), m = boot.modules[module], [d, set] = useState({}), [tags, setTags] = useState([]), [busy, setBusy] = useState(false)
  const fs = m.fields.filter(f => ['owner_id', 'source', 'kind', 'priority', 'industry'].includes(f.k) || (f.k === 'status' && module === 'leads'))
  const run = () => { setBusy(true); api('bulk', { module, ids, set: Object.fromEntries(Object.entries(d).filter(([, v]) => v)), tags }).then(r => { toast(t('{n} changed', { n: num(r.done) })); onDone(); onClose() }, e => { toast(e.message, 1); setBusy(false) }) }
  return <Sheet side title={t('Change {n} records', { n: num(ids.length) })} onClose={onClose} foot={<><Btn onClick={onClose}>{t('Cancel')}</Btn><Btn kind="main" busy={busy} disabled={!Object.values(d).some(Boolean) && !tags.length} onClick={run}>{t('Change')}</Btn></>}>
    {fs.map(f => <Row key={f.k} label={label(f)}><Pick none={t('Leave as it is')} value={d[f.k]} onChange={v => set({ ...d, [f.k]: v })} options={(f.type === 'user' ? boot.users.filter(u => u.active).map(u => [u.id, u.name]) : choices(f, boot)).filter(([k]) => k !== 'converted')} /></Row>)}
    {m.fields.some(f => f.k === 'tags') && <Row label={t('Add tags')}><Tags value={tags} onChange={setTags} /></Row>}
  </Sheet>
}

function ImportSheet({ module, onClose, onDone }) {
  const { boot, reload } = useApp(), m = boot.modules[module], [s, set] = useState(null), [map, setMap] = useState([]), [dup, setDup] = useState('skip'), [res, setRes] = useState(null), [busy, setBusy] = useState(false), [err, setErr] = useState(''), pick = useRef()
  const read = f => { if (!f) return; const d = new FormData(); d.set('module', module); d.set('file', f); setBusy(true); setErr(''); api('import_read', d).then(r => { set(r); setMap(r.map) }, e => setErr(e.message)).finally(() => setBusy(false)) }
  const run = () => { setBusy(true); setErr(''); api('import_run', { module, ticket: s.ticket, map, dup }).then(r => { setRes(r); onDone() }, e => setErr(e.message)).finally(() => setBusy(false)) }
  const fs = m.fields.filter(f => !f.ro && !['module', 'link'].includes(f.type)), first = m.fields.find(f => f.req).k === 'kind' ? 'subject' : 'name'
  return <Sheet wide title={t('Bring in {what} from a file', { what: t(m.many) })} onClose={onClose} foot={res ? <Btn kind="main" onClick={onClose}>{t('Done')}</Btn> : s ? <><Btn onClick={() => set(null)}>{t('Back')}</Btn><Btn kind="main" busy={busy} disabled={!map.includes(first)} onClick={run}>{t('Bring in {n} lines', { n: num(s.total) })}</Btn></> : null}>
    {err && <p className="note bad" role="alert">{err}</p>}
    {res ? <div className="result"><p><b>{num(res.added)}</b> {t('added')}</p><p><b>{num(res.updated)}</b> {t('updated')}</p><p><b>{num(res.skipped)}</b> {t('skipped, already there')}</p><p><b>{num(res.bad.length)}</b> {t('not brought in')}</p>
      {res.bad.length > 0 && <ul className="plain">{res.bad.map(b => <li key={b.line}><b>{t('Line {n}', { n: b.line })}</b> {b.why}</li>)}</ul>}</div>
    : s ? <><p>{t('Choose where each column of your file goes.')}</p>
      <table className="map"><thead><tr><th>{t('In your file')}</th><th>{t('Example')}</th><th>{t('Goes to')}</th></tr></thead><tbody>{s.head.map((h, i) => <tr key={i}><td>{h}</td><td className="dim">{s.sample.map(r => r[i]).filter(Boolean).slice(0, 2).join(', ')}</td><td><Pick aria-label={h} none={t('Leave out')} value={map[i]} onChange={v => setMap(map.map((x, j) => j === i ? v : x === v ? '' : x))} options={fs.map(f => [f.k, label(f)])} /></td></tr>)}</tbody></table>
      {['leads', 'contacts', 'companies'].includes(module) && <Row label={t('When the email or phone is already there')}><Pick value={dup} onChange={setDup} options={[['skip', t('Skip the line')], ['update', t('Update the record')], ['add', t('Add it again')]]} /></Row>}</>
    : <div className="drop" onDragOver={e => e.preventDefault()} onDrop={e => { e.preventDefault(); read(e.dataTransfer.files[0]) }}><FileUp size={30} /><h3>{t('Drop an Excel or CSV file here')}</h3><p className="dim">{t('Up to {n} lines. The first line holds the headings.', { n: num(5000) })}</p><input ref={pick} type="file" accept=".csv,.xlsx" hidden onChange={e => read(e.target.files[0])} /><Btn kind="main" busy={busy} onClick={() => pick.current.click()}>{t('Choose a file')}</Btn><Btn kind="link" onClick={() => download('sample', { module })}>{t('Download an empty sheet with the right headings')}</Btn></div>}
  </Sheet>
}

export function ListPage({ module, head }) {
  const app = useApp(), { boot, toast, setPrefs } = app, m = boot.modules[module], can = a => m.acts.includes(a) && (a === 'see' || a === 'download' || boot.org.open)
  const [s, setS] = useState(() => KEEP[module] || { q: '', filters: READY[module][0][1], sort: undefined, dir: undefined, page: 1, bin: 0 })
  const [q, setQ] = useState(s.q), [sel, setSel] = useState([]), [open, setOpen] = useState(null), [ask, askBox] = useAsk()
  const set = x => { setS(o => KEEP[module] = { ...o, page: 1, ...x }); setSel([]) }
  useEffect(() => { if (q === s.q) return; const h = setTimeout(() => set({ q }), 250); return () => clearTimeout(h) }, [q])
  const L_ = useLoad(() => api('list', { module, ...s }), [module, s, app.tick])
  const cols = boot.me.prefs.cols?.[module] || m.fields.filter(f => f.show).map(f => f.k), first = module === 'activities' ? 'subject' : 'name'
  const fields = [first, ...cols.filter(c => c !== first)].map(k => m.fields.find(f => f.k === k)).filter(Boolean)
  const views = boot.views.filter(v => v.module === module), sortK = s.sort || m.sort, dir = s.dir || (['created_at', 'score', 'value'].includes(sortK) ? 'desc' : 'asc')
  const isReady = f => READY[module].some(r => same(r[1], f)) || views.some(v => same(v.conf.filters || [], f))
  const del = async ids => { if (await ask({ title: t('Move {n} to the bin?', { n: num(ids.length) }), text: t('You can bring them back from the bin.'), yes: t('Move to bin'), bad: 1 })) api('delete', { module, ids }).then(r => { toast(t('{n} moved to the bin', { n: num(r.done) })); setSel([]); L_.reload() }, e => toast(e.message, 1)) }
  const back = ids => api('restore', { module, ids }).then(r => { toast(t('{n} brought back', { n: num(r.done) })); setSel([]); L_.reload() }, e => toast(e.message, 1))
  const out = (type, ids) => download('export', { module, type, q: s.q, filters: JSON.stringify(s.filters), ...(ids ? { ids: ids.join(',') } : {}) })
  const saveView = async () => { setOpen('view') }
  return <div className="page list">
    <div className="bar top"><h1>{t(m.many)}</h1>{head}<span className="grow" />
      {can('add') && !s.bin && <Btn kind="main" icon={Plus} onClick={() => setOpen('new')}>{t(m.add)}</Btn>}
      <Menu end label={t('More')} icon={MoreHorizontal} items={[can('add') && !boot.org.off?.includes('bulk') && { icon: FileUp, text: t('Bring in from a file'), run: () => setOpen('import') }, can('download') && { icon: Download, text: t('Download as Excel'), run: () => out('xlsx') }, can('download') && { icon: Download, text: t('Download as CSV'), run: () => out('csv') }, { icon: Columns3, text: t('Columns'), run: () => setOpen('cols') }, can('delete') && '-', can('delete') && { icon: Trash2, text: s.bin ? t('Leave the bin') : t('Open the bin'), run: () => set({ bin: s.bin ? 0 : 1, filters: s.bin ? READY[module][0][1] : [] }) }]} />
    </div>
    {!s.bin && <div className="views" role="group" aria-label={t('Views')}>{READY[module].map(([n, f]) => <button key={n} aria-pressed={same(s.filters, f)} onClick={() => set({ filters: f })}>{t(n)}</button>)}
      {views.map(v => <button key={v.id} aria-pressed={same(s.filters, v.conf.filters || [])} onClick={() => set({ filters: v.conf.filters || [], sort: v.conf.sort, dir: v.conf.dir })}><Star size={13} />{v.name}</button>)}</div>}
    {s.bin === 1 && <p className="note">{t('This is the bin. Open records are not shown here.')}</p>}
    <div className="bar tools"><span className="find"><Search size={16} aria-hidden /><input value={q} onChange={e => setQ(e.target.value)} placeholder={t('Search in {what}', { what: t(m.many) })} aria-label={t('Search in {what}', { what: t(m.many) })} />{q && <button aria-label={t('Clear')} onClick={() => setQ('')}><X size={15} /></button>}</span>
      <Btn icon={Filter} onClick={() => setOpen('filter')}>{t('Filter')}{s.filters.length > 0 && <em>{s.filters.length}</em>}</Btn>
      {s.filters.length > 0 && !isReady(s.filters) && <Btn kind="link" icon={Star} onClick={saveView}>{t('Save this view')}</Btn>}
      {views.some(v => v.mine && same(v.conf.filters || [], s.filters)) && <Btn kind="link" onClick={() => { const v = views.find(v => v.mine && same(v.conf.filters || [], s.filters)); api('view_delete', { id: v.id }).then(() => { toast(t('View removed')); set({ filters: READY[module][0][1] }); app.reload() }, e => toast(e.message, 1)) }}>{t('Remove this view')}</Btn>}
      <span className="grow" />{L_.data && <span className="dim count">{t('{n} records', { n: num(L_.data.total) })}{L_.data.sum > 0 && <> · <b>{short(L_.data.sum)}</b></>}</span>}
    </div>
    {s.filters.length > 0 && !READY[module].some(r => same(r[1], s.filters)) && <div className="chips">{s.filters.map((x, i) => <span key={i} className="tag">{filterWords(x, m, boot)}<button aria-label={t('Remove')} onClick={() => set({ filters: s.filters.filter((_, j) => j !== i) })}><X size={12} /></button></span>)}</div>}
    <State s={L_} rows={9}>{data => !data.rows.length ? <Blank title={s.q || s.filters.length || s.bin ? t('Nothing matches.') : t('Nothing here yet.')}>{!s.q && !s.filters.length && !s.bin && can('add') ? <div className="bar"><Btn kind="main" icon={Plus} onClick={() => setOpen('new')}>{t(m.add)}</Btn><Btn icon={FileUp} onClick={() => setOpen('import')}>{t('Bring in from a file')}</Btn></div> : (s.q || s.filters.length > 0) && <Btn onClick={() => { setQ(''); set({ q: '', filters: [] }) }}>{t('Clear all')}</Btn>}</Blank>
      : <><div className="scroll"><table className="grid-t"><thead><tr><th className="ck"><Tick aria-label={t('Choose all')} value={sel.length === data.rows.length} onChange={on => setSel(on ? data.rows.map(r => r.id) : [])} /></th>
        {fields.map(f => <th key={f.k} aria-sort={sortK === f.k ? (dir === 'asc' ? 'ascending' : 'descending') : undefined} className={cx(['money', 'int'].includes(f.type) && f.k !== 'score' && 'r')}>{['tags', 'ref', 'link'].includes(f.type) ? label(f) : <button onClick={() => set({ sort: f.k, dir: sortK === f.k && dir === 'asc' ? 'desc' : 'asc' })}>{label(f)}{sortK === f.k && (dir === 'asc' ? <ArrowUp size={13} /> : <ArrowDown size={13} />)}</button>}</th>)}
        {['leads', 'contacts', 'companies'].includes(module) && <th>{t('Next step')}</th>}{module === 'deals' && <th>{t('Needs attention')}</th>}{module === 'activities' && <th>{t('Linked to')}</th>}</tr></thead>
        <tbody>{data.rows.map(r => <tr key={r.id} className={cx(sel.includes(r.id) && 'on')} onClick={e => { if (!s.bin && !e.target.closest('.ck') && !getSelection().toString()) go(`${module}/${r.id}`) }}>
          <td className="ck"><Tick aria-label={r[first]} value={sel.includes(r.id)} onChange={on => setSel(on ? [...sel, r.id] : sel.filter(x => x !== r.id))} /></td>
          {fields.map((f, i) => <td key={f.k} data-l={label(f)} data-k={f.k} className={cx(i === 0 && 'first', ['money', 'int'].includes(f.type) && f.k !== 'score' && 'r', f.type === 'datetime' && f.k === 'due_at' && r.status === 'open' && at(r.due_at) < Date.now() && 'late')}>{i === 0 ? (s.bin ? r[first] : <a href={`#/${module}/${r.id}`} onClick={e => e.stopPropagation()}>{r[first]}</a>) : <Show f={f} r={r} boot={boot} />}</td>)}
          {['leads', 'contacts', 'companies'].includes(module) && <td data-l={t('Next step')} data-k="next" className={cx(r.next && at(r.next.due_at) < Date.now() && 'late')}>{r.next ? <><span className="cut">{r.next.subject}</span> <small>{when(r.next.due_at)}</small></> : <span className="dim">–</span>}</td>}
          {module === 'deals' && <td data-l={t('Needs attention')} data-k="risk">{r.risk?.length ? <span className="late">{t(r.risk[0])}{r.risk.length > 1 && ` +${r.risk.length - 1}`}</span> : <span className="dim">–</span>}</td>}
          {module === 'activities' && <td data-l={t('Linked to')} data-k="link">{r.module ? <a href={`#/${r.module}/${r.record_id}`} onClick={e => e.stopPropagation()}>{r.names?.record_id}</a> : <span className="dim">–</span>}</td>}
        </tr>)}</tbody></table></div>
        {data.total > data.per && <div className="bar pages"><Btn disabled={data.page < 2} onClick={() => set({ page: data.page - 1 })}>{t('Back')}</Btn><span>{t('{a} to {b} of {n}', { a: num((data.page - 1) * data.per + 1), b: num(Math.min(data.page * data.per, data.total)), n: num(data.total) })}</span><Btn disabled={data.page * data.per >= data.total} onClick={() => set({ page: data.page + 1 })}>{t('Next')}</Btn></div>}</>}</State>
    {sel.length > 0 && <div className="float" role="toolbar" aria-label={t('For the chosen records')}><b>{t('{n} chosen', { n: num(sel.length) })}</b>
      {s.bin ? <Btn icon={RotateCcw} onClick={() => back(sel)}>{t('Bring back')}</Btn> : <>{can('edit') && <Btn icon={Pencil} onClick={() => setOpen('bulk')}>{t('Change')}</Btn>}{can('download') && <Btn icon={Download} onClick={() => out('xlsx', sel)}>{t('Download')}</Btn>}{can('delete') && <Btn icon={Trash2} onClick={() => del(sel)}>{t('Delete')}</Btn>}</>}
      <Btn kind="quiet" icon={X} aria-label={t('Clear')} onClick={() => setSel([])} /></div>}
    {open === 'new' && <Editor module={module} onClose={() => setOpen(null)} onSaved={() => app.bump()} />}
    {open === 'filter' && <FilterSheet m={m} value={s.filters} onClose={() => setOpen(null)} onSet={f => set({ filters: f })} />}
    {open === 'cols' && <ColSheet m={m} value={cols} onClose={() => setOpen(null)} onSet={c => setPrefs({ cols: { ...boot.me.prefs.cols, [module]: c } })} />}
    {open === 'bulk' && <BulkSheet module={module} ids={sel} onClose={() => setOpen(null)} onDone={() => { setSel([]); L_.reload() }} />}
    {open === 'import' && <ImportSheet module={module} onClose={() => setOpen(null)} onDone={() => app.bump()} />}
    {open === 'view' && <ViewSheet module={module} s={s} onClose={() => setOpen(null)} />}
    {askBox}
  </div>
}
function ViewSheet({ module, s, onClose }) {
  const { toast, reload } = useApp(), [n, set] = useState(''), [sh, setSh] = useState(false)
  const save = () => api('view_save', { module, name: n, shared: sh, conf: { filters: s.filters, sort: s.sort, dir: s.dir } }).then(() => { toast(t('View saved')); reload(); onClose() }, e => toast(e.message, 1))
  return <Sheet title={t('Save this view')} onClose={onClose} foot={<Btn kind="main" disabled={!n.trim()} onClick={save}>{t('Save')}</Btn>}><Row label={t('Name')}><Text value={n} onChange={set} maxLength={80} /></Row><Tick value={sh} onChange={setSh}>{t('Everybody in the company can use it')}</Tick></Sheet>
}

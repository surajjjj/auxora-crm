// One record: facts you can change in place, everything that happened, and what hangs on it.
import React, { useEffect, useRef, useState } from 'react'
import { AlarmClock, ArrowRight, Building2, CalendarPlus, Check, FileText, Handshake, Mail, MessageCircle, MoreHorizontal, Paperclip, Pencil, Phone, Pin, Plus, StickyNote, Trash2, Undo2, UserRound, Users, CheckCircle2, History, Download } from 'lucide-react'
import { Area, Blank, Btn, Face, Load, Menu, Pick, Pill, Row, Score, Sheet, State, Tag, Text, Tick, ago, api, at, cx, day, dayTime, download, go, money, num, short, size, t, L, useApp, useAsk, useLoad, when } from './core.jsx'
import { Editor, Input, Show, label, send } from './form.jsx'

const ICON = { task: CheckCircle2, call: Phone, meeting: Users, email: Mail, followup: AlarmClock }
export const KindIcon = ({ k, size = 16 }) => { const I = ICON[k] || CheckCircle2; return <I size={size} /> }

/** Finish an activity: what happened, and straight on to the next step. */
export function DoneSheet({ a, onClose, onDone }) {
  const { toast } = useApp(), [o, set] = useState(''), [busy, setB] = useState(false), [next, setNext] = useState(false)
  const save = plan => { setB(true); api('activity_done', { id: a.id, outcome: o }).then(r => { toast(r.next ? t('Done. The next one is planned.') : t('Done')); onDone(plan); onClose() }, e => { toast(e.message, 1); setB(false) }) }
  return <Sheet title={t('What happened?')} onClose={onClose} foot={<>{a.module && !a.recur && <Btn busy={busy} onClick={() => save(true)}>{t('Done, plan the next step')}</Btn>}<Btn kind="main" busy={busy} onClick={() => save(false)}>{t('Mark as done')}</Btn></>}><p className="dim">{a.subject}{a.names?.record_id && ` · ${a.names.record_id}`}</p><Area data-first aria-label={t('What happened?')} value={o} onChange={set} placeholder={t('A line is enough. You can also leave it empty.')} /></Sheet>
}
export function ActivityLine({ a, onDone, onOpen, bare }) {
  const late = a.status === 'open' && at(a.due_at) < Date.now()
  return <div className={cx('act', late && 'is-late')}><button className="check" aria-label={t('Mark as done')} title={t('Mark as done')} onClick={() => onDone(a)}><Check size={14} /></button>
    <button className="act-main" onClick={() => onOpen(a)}><b>{a.subject}</b><span><KindIcon k={a.kind} size={13} />{a.due_at && <time className={cx(late && 'late')}>{when(a.due_at)}</time>}{!bare && a.names?.record_id && <span className="cut">{a.names.record_id}</span>}{a.priority === 'high' && <Tag tone="red">{t('High')}</Tag>}</span></button></div>
}

const ACT = { add: L('Added'), change: L('Changed'), delete: L('Moved to the bin'), restore: L('Brought back'), convert: L('Converted'), won: L('Won'), lost: L('Lost'), done: L('Done'), file_opened: L('Opened a file'), file_deleted: L('Deleted a file'), note_deleted: L('Deleted a note') }
function Past({ x, module, m, onChange, canEdit }) {
  const { boot, toast } = useApp(), [edit, setE] = useState(null), who = boot.users.find(u => u.id == x.user_id)?.name || t('Web form'), stage = id => boot.pipelines.flatMap(p => p.stages).find(s => s.id == id)?.name || '?'
  const mine = x.user_id == boot.me.id || m.acts.includes('delete')
  const del = n => api(n, { id: x.id, module, record_id: x.rid }).then(onChange, e => toast(e.message, 1))
  const put = d => api('note_save', { id: x.id, module, record_id: x.rid, body: x.body, pinned: x.pinned, ...d }).then(() => { setE(null); onChange() }, e => toast(e.message, 1))
  const meta = <span className="meta">{who} · <time title={dayTime(x.at)}>{ago(x.at)}</time></span>
  if (x.t === 'note') return <li className={cx('p-note', +x.pinned && 'pinned')}><i><StickyNote size={15} /></i><div>{edit === null ? <p className="long">{x.body}</p> : <><Area value={edit} onChange={setE} /><div className="bar"><Btn onClick={() => setE(null)}>{t('Cancel')}</Btn><Btn kind="main" onClick={() => put({ body: edit })}>{t('Save')}</Btn></div></>}{meta}</div>{canEdit && mine && <Menu end label={t('More')} icon={MoreHorizontal} items={[{ icon: Pin, text: +x.pinned ? t('Unpin') : t('Pin to the top'), run: () => put({ pinned: +x.pinned ? 0 : 1 }) }, { icon: Pencil, text: t('Change'), run: () => setE(x.body) }, { icon: Trash2, text: t('Delete'), bad: 1, run: () => del('note_delete') }]} />}</li>
  if (x.t === 'done') return <li><i className="ok"><KindIcon k={x.kind} size={15} /></i><div><p><a href={`#/activities/${x.id}`}>{x.subject}</a></p>{x.outcome && <p className="long">{x.outcome}</p>}{meta}</div></li>
  if (x.t === 'file') return <li><i><Paperclip size={15} /></i><div><p><button className="btn link" onClick={() => download('file', { id: x.id })}>{x.name}</button> <span className="dim">{size(x.size)}</span></p>{meta}</div></li>
  if (x.t === 'move') return <li><i><ArrowRight size={15} /></i><div><p>{t('Moved from {a} to {b}', { a: stage(x.from_id), b: stage(x.to_id) })}</p>{meta}</div></li>
  const show = (k, v) => { const f = m.fields.find(f => f.k === k); if (!f || v === null || v === '') return t('empty'); if (f.type === 'ref') return t('another record'); return f.type === 'tags' ? v.split(',').filter(Boolean).join(', ') : <Show f={f} r={{ [k]: v }} boot={boot} plain /> }
  return <li className="quiet"><i><History size={14} /></i><div>{Object.keys(x.changes).length ? Object.entries(x.changes).map(([k, [a, b]]) => <p key={k}>{m.fields.find(f => f.k === k) ? label(m.fields.find(f => f.k === k)) : t('Stage')}: <span className="dim">{typeof show(k, a) === 'string' && k === 'stage' ? a : show(k, a)}</span> → {k === 'stage' ? b : show(k, b)}</p>) : <p>{t(ACT[x.act] || x.act)}</p>}{meta}</div></li>
}

function Composer({ module, id, onDone, onPlan }) {
  const { toast } = useApp(), [s, set] = useState(''), [busy, setB] = useState(false), file = useRef()
  const save = () => { setB(true); api('note_save', { module, record_id: id, body: s }).then(() => { set(''); onDone() }, e => toast(e.message, 1)).finally(() => setB(false)) }
  const up = async fs => { setB(true); for (const f of fs) { const d = new FormData(); d.set('module', module); d.set('record_id', id); d.set('file', f); await api('file_add', d).catch(e => toast(`${f.name}: ${e.message}`, 1)) } setB(false); onDone() }
  return <div className="composer" onDragOver={e => e.preventDefault()} onDrop={e => { e.preventDefault(); if (e.dataTransfer.files.length) up(e.dataTransfer.files) }}>
    <Area rows={s ? 4 : 2} aria-label={t('Write a note')} placeholder={t('Write a note, or drop a file here')} value={s} onChange={set} onKeyDown={e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && s.trim()) save() }} />
    <div className="bar"><Btn kind="quiet" icon={CalendarPlus} onClick={onPlan}>{t('Plan a step')}</Btn><Btn kind="quiet" icon={Paperclip} busy={busy && !s} onClick={() => file.current.click()}>{t('Attach')}</Btn><input ref={file} type="file" multiple hidden onChange={e => { up([...e.target.files]); e.target.value = '' }} /><span className="grow" /><Btn kind="main" disabled={!s.trim()} busy={busy && !!s} onClick={save}>{t('Save note')}</Btn></div>
  </div>
}

/** A fact that turns into an input when pressed. */
function Fact({ f, r, module, canEdit, onSaved }) {
  const { boot, toast } = useApp(), [d, set] = useState(null), [err, setErr] = useState(''), box = useRef()
  useEffect(() => { if (d) box.current?.querySelector('input,select,textarea')?.focus() }, [!!d])
  const save = () => api('save', { module, id: r.id, rev: r.rev, force: 1, data: { [f.k]: send(f, d[f.k]) ?? '' } }).then(x => { set(null); onSaved(x) }, e => setErr(e.message))
  const can = canEdit && !f.ro && !['pipeline', 'stage', 'module', 'link'].includes(f.type)
  return <div className={cx('fact', f.type === 'long' && 'tall')}><dt>{label(f)}</dt>{d ? <dd className="editing" ref={box} onKeyDown={e => { if (e.key === 'Escape') { e.stopPropagation(); set(null) } if (e.key === 'Enter' && f.type !== 'long' && f.type !== 'tags' && !e.defaultPrevented) save() }}><Input f={f} d={d} set={x => { setErr(''); set({ ...d, ...x }) }} aria-label={label(f)} />{err && <small className="late">{err}</small>}<div className="bar"><Btn onClick={() => set(null)}>{t('Cancel')}</Btn><Btn kind="main" onClick={save}>{t('Save')}</Btn></div></dd>
    : <dd><Show f={f} r={r} boot={boot} />{can && <button className="pen" aria-label={t('Change {what}', { what: label(f) })} onClick={() => { setErr(''); set({ ...r }) }}><Pencil size={13} /></button>}</dd>}</div>
}

function Track({ r, onMove }) {
  const { boot } = useApp(), st = boot.pipelines.find(p => p.id == r.pipeline_id)?.stages || [], open = st.filter(s => s.kind === 'open'), cur = open.findIndex(s => s.id == r.stage_id)
  return <div className="track-box"><div className={cx('track', r.status)}>{open.map((s, i) => <button key={s.id} disabled={!onMove} className={cx(r.status === 'won' || i < cur ? 'past' : i === cur && 'now')} aria-current={i === cur ? 'step' : undefined} onClick={() => s.id != r.stage_id && onMove(s)}><span>{s.name}</span>{i === cur && <small>{t('{n} days', { n: num(r.days) })}</small>}</button>)}</div>
    {r.status === 'open' ? onMove && <span className="ends"><Btn kind="good" onClick={() => onMove(st.find(s => s.kind === 'won'))}>{t('Won')}</Btn><Btn onClick={() => onMove(st.find(s => s.kind === 'lost'))}>{t('Lost')}</Btn></span> : <span className="ends"><Pill list="deal_status" v={r.status} />{r.lost_reason && <span>{t(boot.lists.lost_reason[r.lost_reason])}</span>}</span>}</div>
}
/** Moves a deal and asks for what the new stage needs (reason, value). */
export function useMove(after) {
  const { boot, toast } = useApp(), [q, set] = useState(null), [v, setV] = useState({}), [err, setErr] = useState(null)
  const run = (d, s, more) => api('deal_move', { id: d.id, stage_id: s.id, ...more }).then(() => { set(null); toast(s.kind === 'won' ? t('Won: {what}', { what: d.name }) : t('Moved to {what}', { what: s.name })); after() }, e => { if (['value', 'lost_reason'].includes(e.field) && !q) { setV({}); set({ d, s }) } else if (q) setErr(e); else { toast(e.message, 1); after() } })
  const move = (d, s) => s.kind === 'lost' ? (setV({}), setErr(null), set({ d, s })) : run(d, s)
  const box = q && <Sheet title={q.s.kind === 'lost' ? t('Why was it lost?') : t('What is the deal worth?')} onClose={() => { set(null); after() }} foot={<><Btn onClick={() => { set(null); after() }}>{t('Cancel')}</Btn><Btn kind="main" onClick={() => run(q.d, q.s, v)}>{q.s.kind === 'lost' ? t('Mark as lost') : t('Mark as won')}</Btn></>}>
    <p className="dim">{q.d.name}</p>{err && <p className="note bad" role="alert">{err.message}</p>}
    {q.s.kind === 'lost' ? <><Row label={t('Lost because')} need><Pick none="" value={v.lost_reason} onChange={x => setV({ ...v, lost_reason: x })} options={Object.entries(boot.lists.lost_reason).map(([k, w]) => [k, t(w)])} /></Row><Row label={t('Competitor')}><Text value={v.competitor ?? q.d.competitor} onChange={x => setV({ ...v, competitor: x })} /></Row></> : <Row label={t('Value')} need><Text inputMode="decimal" value={v.value} onChange={x => setV({ ...v, value: x })} /></Row>}
  </Sheet>
  return [move, box]
}

function Convert({ r, onClose, onDone }) {
  const { boot, toast } = useApp(), [d, set] = useState({ deal: !!boot.modules.deals?.acts.includes('add'), name: [r.company || r.name, r.interest].filter(Boolean).join(', '), value: r.value || '', pipeline_id: boot.pipelines[0].id, close_date: '' }), [busy, setB] = useState(false), [err, setErr] = useState('')
  const run = () => { setB(true); api('lead_convert', { id: r.id, deal: d.deal ? d : null }).then(x => { toast(t('Converted')); onDone(); go(x.deal_id ? `deals/${x.deal_id}` : `contacts/${x.contact_id}`) }, e => { setErr(e.message); setB(false) }) }
  return <Sheet title={t('Convert {what}', { what: r.name })} onClose={onClose} foot={<><Btn onClick={onClose}>{t('Cancel')}</Btn><Btn kind="main" busy={busy} onClick={run}>{t('Convert')}</Btn></>}>
    {err && <p className="note bad" role="alert">{err}</p>}<ul className="plain arrows"><li><UserRound size={16} />{t('Contact')}: <b>{r.name}</b></li>{r.company && <li><Building2 size={16} />{t('Company')}: <b>{r.company}</b></li>}</ul><p className="dim">{t('Notes, files and activities move along to the contact.')}</p>
    {boot.modules.deals?.acts.includes('add') && <><Tick value={d.deal} onChange={x => set({ ...d, deal: x })}>{t('Also open a deal')}</Tick>{d.deal && <div className="grid2"><Row wide label={t('Name')} need><Text value={d.name} onChange={x => set({ ...d, name: x })} /></Row><Row label={t('Value')}><Text inputMode="decimal" value={d.value} onChange={x => set({ ...d, value: x })} /></Row><Row label={t('Expected close')}><Text type="date" value={d.close_date} onChange={x => set({ ...d, close_date: x })} /></Row>{boot.pipelines.length > 1 && <Row label={t('Pipeline')}><Pick value={d.pipeline_id} onChange={x => set({ ...d, pipeline_id: x })} options={boot.pipelines.map(p => [p.id, p.name])} /></Row>}</div>}</>}
  </Sheet>
}

const ruleWords = (x, boot) => { const f = boot.modules.leads.fields.find(f => f.k === x.f); return !f ? '' : x.op === 'filled' ? t('{field} is filled', { field: label(f) }) : x.op === 'empty' ? t('{field} is empty', { field: label(f) }) : f.type === 'bool' ? label(f) : `${label(f)}: ${f.list ? t(boot.lists[f.list][x.v] || x.v) : x.v}` }

export function RecordPage({ module, id }) {
  const app = useApp(), { boot, toast } = app, m = boot.modules[module], s = useLoad(() => api('get', { module, id }), [module, id, app.tick]), tl = useLoad(() => api('timeline', { module, id }), [module, id, app.tick])
  const [open, setOpen] = useState(null), [done, setDone] = useState(null), [all, setAll] = useState(false), [ask, askBox] = useAsk(), again = () => { s.reload(); tl.reload() }, [move, moveBox] = useMove(again)
  const r = s.data?.row, rel = s.data?.rel, name = r && (r.name || r.subject)
  useEffect(() => { if (name) app.tab(`${module}/${id}`, name, module) }, [name])
  if (!r) return <div className="page"><State s={s}>{() => null}</State></div>
  const can = a => m.acts.includes(a) && boot.org.open, edit = can('edit') && r.status !== 'converted'
  const facts = m.fields.filter(f => !['name', 'subject', 'module', 'about', 'outcome', 'score'].includes(f.k) && !(module === 'deals' && ['stage_id', 'status', 'value', 'lost_reason'].includes(f.k)))
  const has = f => { const v = r[f.k]; return f.type === 'bool' ? !!+v : Array.isArray(v) ? v.length : v !== null && v !== undefined && v !== '' }
  const shown = all ? facts : facts.filter(f => has(f) || f.show)
  const wa = r.phone && r.phone.replace(/\D/g, '').replace(/^0+/, ''), waNo = wa && (wa.length === 10 && boot.org.country === 'IN' ? '91' + wa : wa)
  const plan = { module, record_id: r.id, names: { record_id: name }, owner_id: boot.me.id }
  const del = async () => { if (await ask({ title: t('Move "{what}" to the bin?', { what: name }), text: t('You can bring it back from the bin.'), yes: t('Move to bin'), bad: 1 })) api('delete', { module, ids: [r.id] }).then(() => { toast(t('Moved to the bin')); app.closeTab(`${module}/${id}`); app.bump(); go(module) }, e => toast(e.message, 1)) }
  const past = tl.data?.past.map(x => ({ ...x, rid: r.id })) || []
  const Rel = ({ title, k, icon: I, line, preset }) => rel[k] && <section><h3>{title}{boot.modules[k]?.acts.includes('add') && preset && boot.org.open && <Btn kind="quiet" icon={Plus} aria-label={t(boot.modules[k].add)} onClick={() => setOpen({ m: k, preset })} />}</h3>{rel[k].length ? <ul className="rel">{rel[k].map(x => <li key={x.id}><a href={`#/${k === 'children' ? module : k}/${x.id}`}><I size={15} /><span><b>{x.name}</b>{line(x)}</span></a></li>)}</ul> : <p className="dim">{t('None yet')}</p>}</section>
  return <div className="page record">
    <header className="r-head"><div className="r-name"><span className="kind">{t(m.one)}{r.status && module === 'leads' && <Pill list="lead_status" v={r.status} />}{module === 'companies' && <Pill list="company_kind" v={r.kind} />}{module === 'activities' && <Pill list="activity_status" v={r.status} />}</span><h1>{name}</h1>
        <p>{module === 'deals' ? <><b className="big">{money(r.value)}</b>{boot.modules.companies && r.names?.company_id ? <a href={`#/companies/${r.company_id}`}>{r.names.company_id}</a> : r.names?.contact_id && <a href={`#/contacts/${r.contact_id}`}>{r.names.contact_id}</a>}</> : [r.title, r.company || (r.names?.company_id && <a key="c" href={`#/companies/${r.company_id}`}>{r.names.company_id}</a>), r.city].filter(Boolean).map((x, i) => <React.Fragment key={i}>{i > 0 && ' · '}{x}</React.Fragment>)}</p></div>
      <div className="bar acts">{r.phone && !+r.no_call && <><a className="btn" href={`tel:${r.phone.replace(/[^+\d]/g, '')}`}><Phone size={17} /><span>{t('Call')}</span></a><a className="btn only" aria-label="WhatsApp" title="WhatsApp" href={`https://wa.me/${waNo}`} target="_blank" rel="noopener noreferrer"><MessageCircle size={17} /></a></>}{r.email && !+r.no_email && <a className="btn only" aria-label={t('Email')} title={t('Email')} href={`mailto:${r.email}`}><Mail size={17} /></a>}
        {module === 'leads' && edit && boot.modules.contacts?.acts.includes('add') && <Btn kind="main" icon={ArrowRight} onClick={() => setOpen('convert')}>{t('Convert')}</Btn>}
        {module === 'activities' && edit && (r.status === 'open' ? <Btn kind="main" icon={Check} onClick={() => setDone(r)}>{t('Mark as done')}</Btn> : <Btn icon={Undo2} onClick={() => api('activity_done', { id: r.id, undo: 1 }).then(again, e => toast(e.message, 1))}>{t('Open again')}</Btn>)}
        {edit && <Btn icon={Pencil} onClick={() => setOpen('edit')}>{t('Change')}</Btn>}{can('delete') && <Menu end label={t('More')} icon={MoreHorizontal} items={[{ icon: Trash2, text: t('Move to bin'), bad: 1, run: del }]} />}</div></header>
    {(+r.no_call || +r.no_email) ? <p className="note warn">{[+r.no_call && t('This person does not want calls.'), +r.no_email && t('This person does not want emails.')].filter(Boolean).join(' ')}</p> : null}
    {module === 'deals' && <Track r={r} onMove={can('edit') ? s => move(r, s) : null} />}
    {module === 'deals' && r.risk.length > 0 && <p className="note warn">{r.risk.map(x => t(x)).join(' · ')}</p>}
    {r.status === 'converted' && <p className="note">{t('This lead was converted on {date}.', { date: day(r.converted_at) })} {r.contact_id && <a href={`#/contacts/${r.contact_id}`}>{t('Open the contact')}</a>} {r.deal_id && <a href={`#/deals/${r.deal_id}`}>{t('Open the deal')}</a>}</p>}
    <div className="r-cols">
      <aside className="facts"><dl>{shown.map(f => <Fact key={f.k} f={f} r={r} module={module} canEdit={edit} onSaved={again} />)}</dl><Btn kind="link" onClick={() => setAll(!all)}>{all ? t('Show less') : t('Show all fields')}</Btn>
        {r.about && <div className="fact tall"><dt>{t('About')}</dt><dd className="long">{r.about}</dd></div>}{r.outcome && <div className="fact tall"><dt>{t('What happened')}</dt><dd className="long">{r.outcome}</dd></div>}</aside>
      <section className="flow">{module !== 'activities' && <>{can('edit') && <Composer module={module} id={r.id} onDone={again} onPlan={() => setOpen({ m: 'activities', preset: plan })} />}
        <State s={tl}>{d => <>{d.open.length > 0 && <div className="next"><h3>{t('Next')}</h3>{d.open.map(a => <ActivityLine key={a.id} a={a} bare={a.module === module} onDone={setDone} onOpen={a => go(`activities/${a.id}`)} />)}</div>}
          <h3>{t('Until now')}</h3>{past.length ? <ol className="past">{past.map(x => <Past key={x.t + x.id} x={x} module={module} m={m} canEdit={can('edit')} onChange={again} />)}</ol> : <p className="dim">{t('Nothing has happened yet.')}</p>}</>}</State></>}
        {module === 'activities' && <>{can('edit') && <Composer module={module} id={r.id} onDone={again} onPlan={() => setOpen({ m: 'activities', preset: r.module ? { module: r.module, record_id: r.record_id, names: r.names } : {} })} />}<State s={tl}>{() => <ol className="past">{past.map(x => <Past key={x.t + x.id} x={x} module={module} m={m} canEdit={can('edit')} onChange={again} />)}</ol>}</State></>}</section>
      {module !== 'activities' && <aside className="rels">
        {module === 'leads' && <section><h3>{t('Score')}</h3><Score v={r.score} /><ul className="why">{r.why.map((x, i) => <li key={i}><span>{ruleWords(x, boot)}</span><b>{x.pts > 0 ? '+' : ''}{x.pts}</b></li>)}</ul></section>}
        {r.health && <section><h3>{t('Health')}</h3><Score v={r.health.score} /><ul className="why">{r.health.why.map(([w, p, on], i) => <li key={i} className={on ? '' : 'off'}><span>{t(w)}</span><b>{on ? `+${p}` : 0}</b></li>)}</ul>{r.health.won > 0 && <p>{t('Bought so far')}: <b>{money(r.health.won)}</b></p>}</section>}
        <Rel title={t('Contacts')} k="contacts" icon={UserRound} preset={{ company_id: r.id, names: { company_id: name } }} line={x => <small>{x.title}</small>} />
        <Rel title={t('Deals')} k="deals" icon={Handshake} preset={module === 'companies' ? { company_id: r.id, names: { company_id: name } } : { contact_id: r.id, company_id: r.company_id, names: { contact_id: name, company_id: r.names?.company_id } }} line={x => <small>{money(x.value)} · {boot.pipelines.flatMap(p => p.stages).find(s => s.id == x.stage_id)?.name}</small>} />
        {rel.children?.length > 0 && <Rel title={module === 'companies' ? t('Companies under it') : t('People who report to {name}', { name })} k="children" icon={module === 'companies' ? Building2 : UserRound} line={x => <small>{x.city || x.title}</small>} />}
        <section><h3>{t('Files')}</h3>{rel.files.length ? <ul className="rel">{rel.files.map(f => <li key={f.id}><button onClick={() => download('file', { id: f.id })}><FileText size={15} /><span><b>{f.name}</b><small>{size(f.size)} · {ago(f.at)}</small></span></button>{can('edit') && (f.user_id == boot.me.id || can('delete')) && <Btn kind="quiet" icon={Trash2} aria-label={t('Delete {what}', { what: f.name })} onClick={async () => { if (await ask({ title: t('Delete this file?'), text: t('{what} will be gone for good.', { what: f.name }), yes: t('Delete'), bad: 1 })) api('file_delete', { id: f.id }).then(again, e => toast(e.message, 1)) }} />}</li>)}</ul> : <p className="dim">{t('None yet')}</p>}</section>
      </aside>}
    </div>
    {open === 'edit' && <Editor module={module} row={r} onClose={() => setOpen(null)} onSaved={again} />}
    {open === 'convert' && <Convert r={r} onClose={() => setOpen(null)} onDone={() => app.bump()} />}
    {open?.m && <Editor module={open.m} preset={open.preset} onClose={() => setOpen(null)} onSaved={again} />}
    {done && <DoneSheet a={done} onClose={() => setDone(null)} onDone={p => { again(); if (p) setOpen({ m: 'activities', preset: module === 'activities' ? { module: done.module, record_id: done.record_id, names: done.names } : plan }) }} />}
    {moveBox}{askBox}
  </div>
}

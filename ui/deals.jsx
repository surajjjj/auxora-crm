// Deals: board by stage, or the plain list.
import React, { useEffect, useRef, useState } from 'react'
import { AlertTriangle, KanbanSquare, List, MoreVertical, Plus, Search, X } from 'lucide-react'
import { Btn, Face, Menu, Pick, State, api, cx, dayShort, go, money, num, short, t, useApp, useLoad } from './core.jsx'
import { Editor } from './form.jsx'
import { ListPage } from './list.jsx'
import { useMove } from './record.jsx'

let MODE = 'board', PIPE = 0
export const setPipe = id => { PIPE = id; MODE = 'board' }

function Card({ d, st, onMove, can, drag }) {
  const late = d.risk.length > 0
  return <article className={cx('card', drag.id === d.id && 'gone')} draggable={can} onDragStart={e => { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', d.id); setTimeout(() => drag.set(d), 0) }} onDragEnd={() => drag.set(null)}>
    <a href={`#/deals/${d.id}`} draggable={false}><b>{d.name}</b>{(d.names?.company_id || d.names?.contact_id) && <span className="cut">{d.names.company_id || d.names.contact_id}</span>}</a>
    <p><strong>{money(d.value)}</strong>{d.close_date && <time>{dayShort(d.close_date)}</time>}</p>
    <footer><Face id={d.owner_id} sm />{late ? <span className="late" title={d.risk.map(x => t(x)).join('\n')}><AlertTriangle size={13} />{t(d.risk[0])}</span> : <span className="dim">{d.status === 'open' ? t('{n} days here', { n: num(d.days) }) : ''}</span>}
      {can && <Menu end label={t('Move to')} icon={MoreVertical} items={[{ head: t('Move to') }, ...st.filter(s => s.id != d.stage_id).map(s => ({ text: s.name, run: () => onMove(d, s) }))]} />}</footer>
  </article>
}

function Board({ head }) {
  const app = useApp(), { boot } = app, [pipe, setP] = useState(PIPE || boot.pipelines[0].id), [q, setQ] = useState(''), [qs, setQs] = useState(''), [own, setOwn] = useState(''), [neu, setNew] = useState(null), [held, setHeld] = useState(null), [over, setOver] = useState(null)
  useEffect(() => { PIPE = pipe }, [pipe]); useEffect(() => { const h = setTimeout(() => setQs(q), 250); return () => clearTimeout(h) }, [q])
  const s = useLoad(() => api('board', { pipeline_id: pipe, q: qs, filters: own ? [{ f: 'owner_id', op: 'is', v: [own] }] : [] }), [pipe, qs, own, app.tick]), [move, box] = useMove(s.reload)
  const p = boot.pipelines.find(p => p.id == pipe) || boot.pipelines[0], acts = boot.modules.deals.acts, can = acts.includes('edit') && boot.org.open
  const lane = useRef()
  return <div className="page wide">
    <div className="bar top"><h1>{t('Deals')}</h1>{head}{boot.pipelines.length > 1 && <Pick aria-label={t('Pipeline')} value={pipe} onChange={v => setP(+v)} options={boot.pipelines.map(p => [p.id, p.name])} />}<span className="grow" />{acts.includes('add') && boot.org.open && <Btn kind="main" icon={Plus} onClick={() => setNew({ pipeline_id: pipe })}>{t('Add deal')}</Btn>}</div>
    <div className="bar tools"><span className="find"><Search size={16} aria-hidden /><input value={q} onChange={e => setQ(e.target.value)} placeholder={t('Search in {what}', { what: t('Deals') })} aria-label={t('Search in {what}', { what: t('Deals') })} />{q && <button aria-label={t('Clear')} onClick={() => setQ('')}><X size={15} /></button>}</span><Pick aria-label={t('Owner')} none={t('Everybody')} value={own} onChange={setOwn} options={[['me', t('Me')], ...boot.users.filter(u => u.active && u.id !== boot.me.id).map(u => [u.id, u.name])]} /><span className="grow" /><span className="dim count">{t('Won and lost deals stay here for 30 days.')}</span></div>
    <State s={s}>{d => <div className="board" ref={lane}>{d.stages.map(c => { const st = p.stages.find(x => x.id == c.id); if (!st) return null
      return <section key={c.id} className={cx('lane', st.kind, over === c.id && held?.stage_id != c.id && 'over')} onDragOver={e => { if (held) { e.preventDefault(); setOver(c.id) } }} onDragLeave={e => !e.currentTarget.contains(e.relatedTarget) && setOver(null)} onDrop={e => { e.preventDefault(); const h = held; setOver(null); setHeld(null); if (h && h.stage_id != c.id) move(h, st) }}>
        <header><h2>{st.name}</h2><span>{num(c.n)}</span><b title={money(c.value)}>{short(c.value)}</b></header>
        <div className="lane-in">{c.deals.map(x => <Card key={x.id} d={x} st={p.stages} can={can} onMove={move} drag={{ id: held?.id, set: setHeld }} />)}{!c.deals.length && <p className="dim">{t('No deals')}</p>}{c.n > c.deals.length && <p className="dim">{t('{n} more in the list', { n: num(c.n - c.deals.length) })}</p>}</div>
      </section> })}</div>}</State>
    {neu && <Editor module="deals" preset={neu} onClose={() => setNew(null)} onSaved={() => app.bump()} />}{box}
  </div>
}
export function DealsPage() {
  const [mode, set] = useState(MODE), pick = m => { MODE = m; set(m) }
  const head = <div className="seg" role="group" aria-label={t('View')}><button aria-pressed={mode === 'board'} onClick={() => pick('board')}><KanbanSquare size={15} />{t('Board')}</button><button aria-pressed={mode === 'list'} onClick={() => pick('list')}><List size={15} />{t('List')}</button></div>
  return mode === 'board' ? <Board head={head} /> : <ListPage module="deals" head={head} />
}

// Activities: what to do now, the calendar, and the full list.
import React, { useState } from 'react'
import { CalendarDays, ChevronLeft, ChevronRight, List, ListTodo, Plus } from 'lucide-react'
import { Blank, Btn, Pick, State, api, at, cx, go, isoDay, longDay, monthYear, num, t, time, useApp, useLoad, weekday, dayShort } from './core.jsx'
import { Editor } from './form.jsx'
import { ListPage } from './list.jsx'
import { ActivityLine, DoneSheet, KindIcon } from './record.jsx'

let MODE = 'plan'
const plus = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n), monday = d => plus(d, -((d.getDay() + 6) % 7))

function Plan({ who, onDone }) {
  const app = useApp(), today = plus(new Date(), 0)
  const s = useLoad(() => api('list', { module: 'activities', per: 200, sort: 'due_at', dir: 'asc', filters: [{ f: 'status', op: 'is', v: ['open'] }, ...(who ? [{ f: 'owner_id', op: 'is', v: [who] }] : [])] }), [who, app.tick])
  return <State s={s}>{d => { const g = { late: [], today: [], week: [], later: [], none: [] }
    for (const a of d.rows) { const x = at(a.due_at); g[!x ? 'none' : x < today ? 'late' : x < plus(today, 1) ? 'today' : x < plus(today, 7) ? 'week' : 'later'].push(a) }
    const part = [['late', t('Late')], ['today', t('Today')], ['week', t('Next 7 days')], ['later', t('Later')], ['none', t('No date')]].filter(([k]) => g[k].length)
    return part.length ? <div className="plan">{part.map(([k, n]) => <section key={k} className={k}><h2>{n}<span>{num(g[k].length)}</span></h2>{g[k].map(a => <ActivityLine key={a.id} a={a} onDone={onDone} onOpen={a => go(`activities/${a.id}`)} />)}</section>)}</div> : <Blank icon={ListTodo} title={t('Nothing is open. Plan the next step.')} /> }}</State>
}

function Calendar({ who, onNew }) {
  const app = useApp(), [d, set] = useState(plus(new Date(), 0)), small = innerWidth < 760, [mode, setM] = useState(small ? 'week' : 'month')
  const first = new Date(d.getFullYear(), d.getMonth(), 1), from = mode === 'month' ? monday(first) : monday(d), weeks = mode === 'month' ? Math.ceil(((first.getDay() + 6) % 7 + new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate()) / 7) : 1, days = Array.from({ length: weeks * 7 }, (_, i) => plus(from, i)), to = plus(from, weeks * 7)
  const own = who === 'me' ? app.boot.me.id : who, s = useLoad(() => api('calendar', { from: from.toISOString(), to: to.toISOString(), owner_id: own }), [+from, +to, own, app.tick]), by = {}
  for (const a of s.data?.rows || []) (by[isoDay(at(a.due_at))] ||= []).push(a)
  const step = n => set(mode === 'month' ? new Date(d.getFullYear(), d.getMonth() + n, 1) : plus(d, 7 * n)), now = isoDay(new Date()), max = mode === 'month' ? 4 : 99
  return <div className="cal-box"><div className="bar"><Btn kind="quiet" icon={ChevronLeft} aria-label={t('Back')} onClick={() => step(-1)} /><Btn kind="quiet" icon={ChevronRight} aria-label={t('Next')} onClick={() => step(1)} /><h2>{mode === 'month' ? monthYear(d) : `${dayShort(from)} – ${dayShort(plus(to, -1))}`}</h2><Btn onClick={() => set(plus(new Date(), 0))}>{t('Today')}</Btn><span className="grow" /><div className="seg" role="group"><button aria-pressed={mode === 'month'} onClick={() => setM('month')}>{t('Month')}</button><button aria-pressed={mode === 'week'} onClick={() => setM('week')}>{t('Week')}</button></div></div>
    {s.error && <p className="note bad">{s.error.message}</p>}
    <div className={cx('cal', mode)} style={{ '--weeks': weeks }}>{days.slice(0, 7).map(x => <b key={+x} className="wd">{weekday(x)}</b>)}{days.map(x => { const k = isoDay(x), l = by[k] || []
      return <div key={k} className={cx('cell', k === now && 'now', mode === 'month' && x.getMonth() !== d.getMonth() && 'out')} onDoubleClick={() => onNew(k + 'T10:00')}><button className="d" aria-label={t('Add activity on {date}', { date: longDay(x) })} onClick={() => onNew(k + 'T10:00')}><span>{x.getDate()}</span>{mode === 'week' && <em>{weekday(x)}</em>}</button>
        {l.slice(0, max).map(a => <button key={a.id} className={cx('ev', a.kind, a.status === 'done' && 'done', a.status === 'open' && at(a.due_at) < Date.now() && 'is-late')} title={`${time(a.due_at)} ${a.subject}`} onClick={() => go(`activities/${a.id}`)}><time>{time(a.due_at)}</time><span>{a.subject}</span></button>)}{l.length > max && <button className="more" onClick={() => { set(x); setM('week') }}>{t('{n} more', { n: num(l.length - max) })}</button>}</div> })}</div></div>
}

export function ActivitiesPage() {
  const app = useApp(), { boot } = app, [mode, setMode] = useState(MODE), [who, setWho] = useState('me'), [neu, setNew] = useState(null), [done, setDone] = useState(null), pick = m => { MODE = m; setMode(m) }
  const head = <div className="seg" role="group" aria-label={t('View')}>{[['plan', ListTodo, t('Plan')], ['cal', CalendarDays, t('Calendar')], ['list', List, t('List')]].map(([k, I, n]) => <button key={k} aria-pressed={mode === k} onClick={() => pick(k)}><I size={15} />{n}</button>)}</div>
  if (mode === 'list') return <ListPage module="activities" head={head} />
  const add = boot.modules.activities.acts.includes('add') && boot.org.open
  return <div className={cx('page', mode === 'cal' && 'wide')}><div className="bar top"><h1>{t('Activities')}</h1>{head}<span className="grow" /><Pick aria-label={t('Owner')} none={t('Everybody')} value={who} onChange={setWho} options={[['me', t('Me')], ...boot.users.filter(u => u.active && u.id !== boot.me.id).map(u => [u.id, u.name])]} />{add && <Btn kind="main" icon={Plus} onClick={() => setNew({})}>{t('Add activity')}</Btn>}</div>
    {mode === 'plan' ? <Plan who={who} onDone={setDone} /> : <Calendar who={who} onNew={d => add && setNew({ due_at: d })} />}
    {neu && <Editor module="activities" preset={neu} onClose={() => setNew(null)} onSaved={() => app.bump()} />}
    {done && <DoneSheet a={done} onClose={() => setDone(null)} onDone={p => { app.bump(); if (p) setNew({ module: done.module, record_id: done.record_id, names: done.names }) }} />}</div>
}

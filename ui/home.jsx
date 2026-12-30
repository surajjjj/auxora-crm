// Home: today's work beside the state of the business. Each part can be hidden or moved.
import React, { useState } from 'react'
import { ArrowDown, ArrowUp, ArrowUpRight, Settings2, Sun } from 'lucide-react'
import { Blank, Btn, Face, Pick, Score, Sheet, State, Tick, api, ago, cx, go, isoDay, longDay, money, num, short, t, L, useApp, useLoad } from './core.jsx'
import { Bars, Months, Stream } from './charts.jsx'
import { ActivityLine, DoneSheet } from './record.jsx'
import { Editor } from './form.jsx'
import { setPipe } from './deals.jsx'

export const RANGES = [['week', L('This week')], ['month', L('This month')], ['quarter', L('This quarter')], ['year', L('This year')]]
const PARTS = { stream: L('Pipeline'), months: L('Won and expected by month'), people: L('People'), risky: L('Deals that need attention'), sources: L('Where leads come from') }

const Change = ({ x, pts }) => {
  if (x.was === null || x.was === undefined || (!x.was && !pts)) return <small className="dim">{t('nothing to compare yet')}</small>
  const d = pts ? x.now - x.was : (x.now - x.was) / x.was * 100
  return <small className={cx(d > 0 && 'up', d < 0 && 'down')}>{d > 0 ? <ArrowUp size={13} /> : d < 0 ? <ArrowDown size={13} /> : null}{num(Math.abs(d), { maximumFractionDigits: 0 })}{pts ? ' ' + t('points') : '%'} <span>{t('against the same days before')}</span></small>
}
export function People({ rows }) {
  const { boot } = useApp()
  return <div className="scroll"><table className="plain-t"><thead><tr><th>{t('Name')}</th><th className="r">{t('Won')}</th><th>{t('Target')}</th><th className="r">{t('Won / lost')}</th><th className="r">{t('Open deals')}</th><th className="r">{t('Activities done')}</th></tr></thead><tbody>{rows.filter(p => p.won || p.open || p.done || p.target).map(p => <tr key={p.id}><td><span className="who"><Face id={p.id} sm />{boot.users.find(u => u.id === p.id)?.name}</span></td><td className="r"><b>{money(p.won)}</b></td><td className="goal">{p.target ? <><i><b style={{ width: `${Math.min(100, p.won / p.target * 100)}%` }} /></i><small>{t('{p}% of {a}', { p: num(p.won / p.target * 100, { maximumFractionDigits: 0 }), a: short(p.target) })}</small></> : <span className="dim">{t('No target')}</span>}</td><td className="r">{num(p.won_n)} / {num(p.lost_n)}</td><td className="r">{short(p.open)}</td><td className="r">{num(p.done)}</td></tr>)}</tbody></table></div>
}

export function HomePage() {
  const app = useApp(), { boot, setPrefs } = app, pr = boot.me.prefs, [range, setR] = useState(pr.range || 'month'), [pipe, setP] = useState(boot.pipelines[0].id), s = useLoad(() => api('dashboard', { range, pipeline_id: pipe }), [range, pipe, app.tick])
  const [done, setDone] = useState(null), [neu, setNew] = useState(null), [set, setSet] = useState(false)
  const order = pr.widgets || Object.keys(PARTS).map(k => [k, 1]), names = Object.fromEntries(boot.pipelines.flatMap(p => p.stages.map(x => [x.id, x.name]))), now = isoDay(new Date()).slice(0, 7), h = new Date().getHours()
  const mv = (i, n) => { const a = order.map(x => [...x]); [a[i], a[i + n]] = [a[i + n], a[i]]; setPrefs({ widgets: a }) }
  return <div className="page home"><div className="bar top"><div><h1>{t(h < 12 ? 'Good morning, {name}' : h < 17 ? 'Good afternoon, {name}' : 'Good evening, {name}', { name: boot.me.name.split(' ')[0] })}</h1><p className="dim">{longDay(new Date())}</p></div><span className="grow" /><Pick aria-label={t('Period')} value={range} onChange={v => { setR(v); setPrefs({ range: v }) }} options={RANGES.map(([k, v]) => [k, t(v)])} /><Btn kind="quiet" icon={Settings2} aria-label={t('Arrange this page')} title={t('Arrange this page')} onClick={() => setSet(true)} /></div>
    <State s={s} rows={10}>{d => { const T = d.tiles
      const part = {
        stream: d.stream?.length > 0 && <><header><h2>{t('Pipeline')}</h2>{boot.pipelines.length > 1 && <Pick aria-label={t('Pipeline')} value={pipe} onChange={v => setP(+v)} options={boot.pipelines.map(p => [p.id, p.name])} />}<span className="grow" /><span className="dim">{t('{a} open, {b} expected after chance', { a: short(d.stream.reduce((a, x) => a + x.value, 0)), b: short(d.stream.reduce((a, x) => a + x.value * (boot.pipelines.flatMap(p => p.stages).find(z => z.id == x.id)?.chance || 0) / 100, 0)) })}</span></header><Stream stages={d.stream} names={names} onPick={() => { setPipe(pipe); go('deals') }} /></>,
        months: d.months && <><header><h2>{t('Won and expected by month')}</h2></header><Months data={d.months} now={now} /></>,
        people: d.people?.length > 1 && <><header><h2>{t('People')}</h2></header><People rows={d.people} /></>,
        risky: d.risky && <><header><h2>{t('Deals that need attention')}</h2><span className="grow" /><span className="dim">{num(d.risky_n)}</span></header>{d.risky.length ? <ul className="risky">{d.risky.map(x => <li key={x.id}><a href={`#/deals/${x.id}`}><b>{x.name}</b><span className="cut">{x.names?.company_id || x.names?.contact_id}</span></a><span className="late">{t(x.risk[0])}</span><strong>{money(x.value)}</strong></li>)}</ul> : <p className="dim pad">{t('All open deals have a next step.')}</p>}</>,
        sources: d.sources && <><header><h2>{t('Where leads come from')}</h2></header><Bars rows={d.sources.map(x => ({ name: x.k ? t(boot.lists.source[x.k] || x.k) : t('Not written'), v: x.n, more: t('{n} converted', { n: num(x.won) }) }))} /></>,
      }
      return <div className="home-cols"><div className="biz">
        <div className="figures">{T.won && <div className="lead-fig"><span>{t('Won')}</span><b>{money(T.won.now)}</b><Change x={T.won} /></div>}
          {T.open && <div><span>{t('Open pipeline')}</span><b>{short(T.open.now)}</b><small className="dim">{t('{n} deals', { n: num(T.open.n) })}</small></div>}{T.leads && <div><span>{t('New leads')}</span><b>{num(T.leads.now)}</b><Change x={T.leads} /></div>}{T.rate && <div><span>{t('Leads converted')}</span><b>{T.rate.now === null ? '–' : num(T.rate.now, { maximumFractionDigits: 0 }) + '%'}</b><Change x={T.rate} pts /></div>}{T.customers && <div><span>{t('Customers')}</span><b>{num(T.customers.now)}</b><small className="dim">{T.customers.people ? t('Contacts') : t('companies')}</small></div>}</div>
        {order.map(([k, on]) => on && part[k] ? <section key={k} className={'part ' + k}>{part[k]}</section> : null)}</div>
        <aside className="desk"><h2>{t('Today')}{d.desk && <span>{num(d.desk.length)}</span>}</h2>{!d.desk ? null : d.desk.length ? d.desk.slice(0, 9).map(a => <ActivityLine key={a.id} a={a} onDone={setDone} onOpen={a => go(`activities/${a.id}`)} />) : <Blank icon={Sun} title={t('Nothing waits for you today.')} />}{d.desk?.length > 9 && <a className="all" href="#/activities">{t('Show all {n}', { n: num(d.desk.length) })}<ArrowUpRight size={14} /></a>}
          {d.fresh?.length > 0 && <><h2>{t('New leads nobody has touched')}</h2><ul className="fresh">{d.fresh.map(l => <li key={l.id}><a href={`#/leads/${l.id}`}><span><b>{l.name}</b><small>{[l.company, l.source && t(boot.lists.source[l.source])].filter(Boolean).join(' · ')}</small></span><Score v={l.score} /></a></li>)}</ul></>}</aside></div> }}</State>
    {set && <Sheet side title={t('Arrange this page')} onClose={() => setSet(false)} foot={<Btn kind="main" onClick={() => setSet(false)}>{t('Done')}</Btn>}><ul className="sort">{order.map(([k, on], i) => <li key={k}><Tick value={on} onChange={v => setPrefs({ widgets: order.map((x, j) => j === i ? [k, v ? 1 : 0] : x) })}>{t(PARTS[k])}</Tick><Btn kind="quiet" icon={ArrowUp} aria-label={t('Move up')} disabled={!i} onClick={() => mv(i, -1)} /><Btn kind="quiet" icon={ArrowDown} aria-label={t('Move down')} disabled={i === order.length - 1} onClick={() => mv(i, 1)} /></li>)}</ul></Sheet>}
    {done && <DoneSheet a={done} onClose={() => setDone(null)} onDone={p => { app.bump(); if (p) setNew({ module: done.module, record_id: done.record_id, names: done.names }) }} />}{neu && <Editor module="activities" preset={neu} onClose={() => setNew(null)} onSaved={() => app.bump()} />}</div>
}

export function ReportsPage() {
  const app = useApp(), { boot } = app, [range, setR] = useState('quarter'), s = useLoad(() => api('reports', { range }), [range, app.tick])
  return <div className="page reports"><div className="bar top"><h1>{t('Reports')}</h1><span className="grow" /><Pick aria-label={t('Period')} value={range} onChange={setR} options={RANGES.map(([k, v]) => [k, t(v)])} /><Btn onClick={() => print()}>{t('Print')}</Btn></div>
    <State s={s}>{d => { const won = d.closed?.find(x => x.status === 'won'), lost = d.closed?.find(x => x.status === 'lost'), n = (won?.n || 0) + (lost?.n || 0), F = d.funnel, src = k => k ? t(boot.lists.source[k] || k) : t('Not written')
      return <><div className="figures">{d.closed && <><div className="lead-fig"><span>{t('Win rate')}</span><b>{n ? num((won?.n || 0) / n * 100, { maximumFractionDigits: 0 }) + '%' : '–'}</b><small className="dim">{t('{a} won, {b} lost', { a: num(won?.n), b: num(lost?.n) })}</small></div><div><span>{t('Won')}</span><b>{short(won?.value)}</b></div><div><span>{t('Lost')}</span><b>{short(lost?.value)}</b></div><div><span>{t('Average deal')}</span><b>{won?.n ? short(won.value / won.n) : '–'}</b></div><div><span>{t('Days to win')}</span><b>{d.cycle === null ? '–' : num(d.cycle, { maximumFractionDigits: 0 })}</b></div></>}</div>
        <div className="two">{F && <section className="part"><header><h2>{t('From lead to money')}</h2></header><Bars rows={[[t('Leads'), F.n], [t('Worked on'), F.worked], [t('Qualified'), F.ok], [t('Converted'), F.conv], [t('Won'), F.won]].map(([name, v]) => ({ name, v, more: F.n ? num(v / F.n * 100, { maximumFractionDigits: 0 }) + '%' : '' }))} /></section>}
          {d.reasons && <section className="part"><header><h2>{t('Why deals were lost')}</h2></header><Bars rows={d.reasons.map(x => ({ name: t(boot.lists.lost_reason[x.k] || x.k || 'Not written'), v: x.n, more: short(x.value) }))} empty={t('No lost deals in this period.')} /></section>}
          {d.by_source && <section className="part"><header><h2>{t('Money won by source')}</h2></header><Bars fmt={short} rows={d.by_source.map(x => ({ name: src(x.k), v: x.value, more: t('{a} of {b} won', { a: num(x.won), b: num(x.n) }) }))} /></section>}
          {d.rivals && <section className="part"><header><h2>{t('Lost to competitors')}</h2></header><Bars rows={d.rivals.map(x => ({ name: x.k, v: x.n, more: short(x.value) }))} empty={t('No competitor was written on a lost deal.')} /></section>}</div>
        {d.people && <section className="part"><header><h2>{t('People')}</h2></header><People rows={d.people} /></section>}</> }}</State></div>
}

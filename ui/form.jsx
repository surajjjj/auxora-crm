// Add / change window for every module, built from the module description the server sends.
import React, { useState } from 'react'
import { Area, L, Btn, Finder, Pick, Row, Sheet, Tag, Tags, Text, Tick, api, at, curSign, day, dayTime, fromLocal, go, money, num, t, toLocal, useApp, useUsers, Face, Pill, Score } from './core.jsx'
import { ExternalLink } from 'lucide-react'

export const label = f => f.own ? f.label : t(f.label)
/** Options of a choice field as [value, word]. */
export const choices = (f, boot) => f.list ? Object.entries(boot.lists[f.list]).map(([k, v]) => [k, t(v)]) : (f.opts || []).map(o => [o, o])

/** One value, ready to read. */
export function Show({ f, r, boot, plain }) {
  const v = r[f.k]
  if (v === null || v === undefined || v === '' || (Array.isArray(v) && !v.length)) return plain ? null : <span className="dim">–</span>
  switch (f.type) {
    case 'select': return f.list && ['lead_status', 'company_kind', 'deal_status', 'activity_status', 'priority'].includes(f.list) ? <Pill list={f.list} v={v} /> : f.list ? t(boot.lists[f.list][v] || v) : v
    case 'user': return <span className="who"><Face id={v} sm />{boot.users.find(u => u.id == v)?.name}</span>
    case 'ref': return <a href={`#/${f.ref}/${v}`} onClick={e => e.stopPropagation()}>{r.names?.[f.k]}</a>
    case 'link': return r.module ? <a href={`#/${r.module}/${v}`} onClick={e => e.stopPropagation()}>{r.names?.record_id}</a> : null
    case 'module': return t(boot.modules[v]?.one || '')
    case 'stage': return boot.pipelines.flatMap(p => p.stages).find(s => s.id == v)?.name
    case 'pipeline': return boot.pipelines.find(p => p.id == v)?.name
    case 'money': return money(v)
    case 'int': return f.k === 'score' ? <Score v={v} /> : num(v)
    case 'bool': return +v ? t('Yes') : <span className="dim">–</span>
    case 'date': return day(v)
    case 'datetime': return dayTime(v)
    case 'tags': return <span className="tags">{v.map(x => <Tag key={x}>{x}</Tag>)}</span>
    case 'email': return <a href={`mailto:${v}`} onClick={e => e.stopPropagation()}>{v}</a>
    case 'phone': return <a href={`tel:${v.replace(/[^+\d]/g, '')}`} onClick={e => e.stopPropagation()} dir="ltr">{v}</a>
    case 'url': return <a href={/^https?:/.test(v) ? v : undefined} target="_blank" rel="noopener noreferrer" onClick={e => e.stopPropagation()}>{v.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '')} <ExternalLink size={12} /></a>
    case 'long': return <span className="long">{v}</span>
    default: return String(v)
  }
}

/** One input for one field. */
export function Input({ f, d, set, ...p }) {
  const { boot, toast } = useApp(), users = useUsers(), v = d[f.k], on = x => set({ [f.k]: x })
  switch (f.type) {
    case 'long': return <Area {...p} value={v} onChange={on} />
    case 'select': return <Pick {...p} value={v} onChange={on} none={f.req || f.default ? undefined : ''} options={choices(f, boot).filter(([k]) => !(f.list === 'lead_status' && k === 'converted'))} />
    case 'user': return <Pick {...p} value={v} onChange={on} none={t('Decide by the rules')} options={users} />
    case 'ref': return <Finder {...p} module={f.ref} value={v} name={d.names?.[f.k]} onChange={(id, n) => set({ [f.k]: id, names: { ...d.names, [f.k]: n } })} onNew={f.ref === 'companies' && f.k === 'company_id' && boot.modules.companies?.acts.includes('add') ? n => api('save', { module: 'companies', data: { name: n }, force: 1 }).then(r => (toast(t('Company added')), { id: r.id, name: n }), e => { toast(e.message, 1); throw e }) : undefined} />
    case 'pipeline': return <Pick {...p} value={v} onChange={x => set({ pipeline_id: x, stage_id: '' })} options={boot.pipelines.map(x => [x.id, x.name])} />
    case 'stage': return <Pick {...p} value={v} onChange={x => set({ stage_id: x })} options={(boot.pipelines.find(x => x.id == d.pipeline_id) || boot.pipelines[0]).stages.filter(s => s.kind === 'open').map(s => [s.id, s.name])} />
    case 'bool': return <Tick {...p} value={v} onChange={on} />
    case 'tags': return <Tags {...p} value={v || []} onChange={on} />
    case 'date': return <Text {...p} type="date" value={v} onChange={on} />
    case 'datetime': return <Text {...p} type="datetime-local" value={v && /[ Z]/.test(v) ? toLocal(v.replace('T', ' ').replace(/\.?\d*Z$/, '')) : v} onChange={on} />
    case 'money': return <span className="money"><i>{curSign()}</i><Text {...p} inputMode="decimal" value={v} onChange={on} /></span>
    case 'int': return <Text {...p} inputMode="numeric" value={v} onChange={on} />
    case 'email': return <Text {...p} type="email" autoComplete="off" value={v} onChange={on} />
    case 'phone': return <Text {...p} type="tel" autoComplete="off" value={v} onChange={on} />
    default: return <Text {...p} maxLength={f.max} value={v} onChange={on} />
  }
}
/** Browser value to server value. */
export const send = (f, v) => f.type === 'datetime' && v && !/[ Z]/.test(v) ? fromLocal(v) : v

const REMIND = [['', L('No reminder')], [0, L('At that time')], [10, L('10 minutes before')], [30, L('30 minutes before')], [60, L('1 hour before')], [1440, L('1 day before')]]


export function Editor({ module, row, preset, onClose, onSaved }) {
  const { boot, toast } = useApp(), m = boot.modules[module]
  const fields = m.fields.filter(f => !f.ro && !['module', 'link'].includes(f.type) && !(row && ['pipeline', 'stage'].includes(f.type)))
  const start = row || { ...Object.fromEntries(fields.filter(f => f.default).map(f => [f.k, f.default])), ...(module === 'deals' ? { pipeline_id: boot.pipelines[0].id } : module === 'leads' ? {} : { owner_id: boot.me.id }), ...(module === 'activities' ? { remind: 15 } : {}), ...preset }
  const [d, setD] = useState(start), [touched, setT] = useState({}), [err, setErr] = useState(null), [dup, setDup] = useState(null), [busy, setBusy] = useState(false)
  const main = fields.filter(f => f.show || f.req || ['email', 'interest', 'contact_id', 'end_at', 'about', 'channel', 'website', 'remind'].includes(f.k) || f.own), rest = fields.filter(f => !main.includes(f))
  const [more, setMore] = useState(!!row)
  const set = x => { setD(o => ({ ...o, ...x })); setT(o => ({ ...o, ...Object.fromEntries(Object.keys(x).map(k => [k, 1])) })); setErr(null); setDup(null) }
  const save = async force => {
    setBusy(true); setErr(null)
    const data = {}
    for (const f of fields) if (row ? touched[f.k] : d[f.k] !== undefined && d[f.k] !== '') data[f.k] = send(f, d[f.k])
    if (!row && module === 'activities' && d.module) Object.assign(data, { module: d.module, record_id: d.record_id })
    try {
      const r = await api('save', { module, id: row?.id, rev: row?.rev, data, force: force ? 1 : 0 })
      if (r.dup) return setDup(r.dup)
      toast(row ? t('Saved') : t('Added')); onSaved(r); onClose()
    } catch (e) { setErr(e); if (rest.some(f => f.k === e.field)) setMore(true) } finally { setBusy(false) }
  }
  const line = f => f.k === 'subject' && !row && boot.org.steps.length > 0 ? <Row key={f.k} label={label(f)} need wide error={err?.field === f.k ? err.message : null}><Input f={f} d={d} set={set} /><span className="steps">{boot.org.steps.map(x => <button type="button" key={x} aria-pressed={d.subject === x} onClick={() => set({ subject: x })}>{x}</button>)}</span></Row>
    : f.k === 'remind' ? <Row key={f.k} label={t('Remind me')}><Pick value={d.remind ?? ''} onChange={v => set({ remind: v })} options={(REMIND.some(([v]) => v == (d.remind ?? '')) ? REMIND : [...REMIND, [d.remind, t('{n} minutes before', { n: d.remind })]]).map(([v, l]) => [v, t(l)])} /></Row>
    : <Row key={f.k} label={label(f)} need={f.req} wide={['long', 'tags'].includes(f.type) || f.k === 'name' || f.k === 'subject'} error={err?.field === f.k ? err.message : null}><Input f={f} d={d} set={set} /></Row>
  return <Sheet side title={row ? t('Change {what}', { what: row.name || row.subject }) : t(m.add)} onClose={onClose} guard={() => Object.keys(touched).length > 0}
    foot={<><Btn onClick={onClose}>{t('Cancel')}</Btn><Btn kind="main" busy={busy} onClick={() => save(!!dup)}>{dup ? t('Save anyway') : t('Save')}</Btn></>}>
    <form onSubmit={e => { e.preventDefault(); save(!!dup) }}>
      {err && !fields.some(f => f.k === err.field) && <p className="note bad" role="alert">{err.message}</p>}
      {dup && <div className="note warn" role="alert"><b>{t('This may already be there:')}</b>{dup.map((x, i) => <p key={i}>{x.open ? <a href={`#/${x.module}/${x.id}`} onClick={onClose}>{x.name}</a> : x.name} <span className="dim">{t(boot.modules[x.module]?.one || '')}{!x.open && ', ' + t('with {name}', { name: boot.users.find(u => u.id == x.owner_id)?.name || t('Nobody') })}</span></p>)}</div>}
      {!row && d.module && <p className="note">{t('Linked to')} <b>{d.names?.record_id}</b></p>}
      <div className="grid2">{main.map(line)}</div>
      {rest.length > 0 && (more ? <div className="grid2 more">{rest.map(line)}</div> : <Btn kind="link" onClick={() => setMore(true)}>{t('Show all fields')}</Btn>)}
      <button hidden />
    </form></Sheet>
}

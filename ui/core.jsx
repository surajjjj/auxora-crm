// Shared parts: server calls, words, numbers and dates, and the building blocks of every screen.
import React, { createContext, useCallback, useContext, useEffect, useId, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { AlertTriangle, Check, ChevronDown, Inbox, LoaderCircle, Search, X } from 'lucide-react'

/* ---------- words ---------- */
let WORDS = {}, LANG = 'en', BASE = 'en-IN', CUR = 'INR'
export const setWords = (l, w) => { LANG = l; WORDS = w; document.documentElement.lang = l; document.documentElement.dir = l === 'ar' ? 'rtl' : 'ltr' }
export const setLocale = o => { CUR = o?.currency || 'INR'; BASE = o?.country && o.country !== 'IN' ? 'en-US' : 'en-IN' }
const ONE = { '{n} deals': '{n} deal', '{n} days': '{n} day', '{n} days here': '{n} day here', '{n} people': '{n} person', '{n} records': '{n} record', '{n} chosen': '{n} chosen', '{n} answers so far': '{n} answer so far', '{n} days left': '{n} day left', 'Change {n} records': 'Change {n} record', 'Bring in {n} lines': 'Bring in {n} line' }
export const t = (k, v) => { if (v && String(v.n) === '1' && LANG === 'en' && ONE[k]) k = ONE[k]; let s = WORDS[k] || k; if (v) for (const x in v) s = s.replaceAll('{' + x + '}', v[x]); return s }
export const L = k => k // marks a phrase for the language files
export const lang = () => LANG
const loc = () => (LANG === 'en' ? BASE : { hi: 'hi-IN', mr: 'mr-IN', gu: 'gu-IN', pa: 'pa-IN', bn: 'bn-IN', ta: 'ta-IN', te: 'te-IN', kn: 'kn-IN', ml: 'ml-IN', zh: 'zh-CN', pt: 'pt-BR' }[LANG] || LANG) + '-u-nu-latn'

/* ---------- numbers and dates ---------- */
const figs = () => /-IN-/.test(loc()) ? 'en-IN' : loc() // some Indian locales group by thousands; people here read lakh and crore
export const num = (n, o) => new Intl.NumberFormat(figs(), o).format(+n || 0)
export const money = n => new Intl.NumberFormat(figs(), { style: 'currency', currency: CUR, maximumFractionDigits: (+n || 0) % 1 ? 2 : 0 }).format(+n || 0)
export const short = n => new Intl.NumberFormat(loc(), { style: 'currency', currency: CUR, notation: 'compact', maximumFractionDigits: 1 }).format(+n || 0)
export const curSign = () => (0).toLocaleString(loc(), { style: 'currency', currency: CUR, maximumFractionDigits: 0 }).replace(/[\d\s.,]/g, '')
export const at = s => s ? new Date(s.length === 10 ? s + 'T00:00' : s.replace(' ', 'T') + 'Z') : null
const F = o => d => d ? new Intl.DateTimeFormat(loc(), o).format(typeof d === 'string' ? at(d) : d) : ''
export const day = F({ day: 'numeric', month: 'short', year: 'numeric' }), dayShort = F({ day: 'numeric', month: 'short' }), time = F({ hour: 'numeric', minute: '2-digit' })
export const dayTime = F({ day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }), monthName = F({ month: 'short' }), monthYear = F({ month: 'long', year: 'numeric' }), weekday = F({ weekday: 'short' }), longDay = F({ weekday: 'long', day: 'numeric', month: 'long' })
const p2 = n => String(n).padStart(2, '0')
export const isoDay = d => `${d.getFullYear()}-${p2(d.getMonth() + 1)}-${p2(d.getDate())}`
export const toLocal = s => { const d = at(s); return d ? `${isoDay(d)}T${p2(d.getHours())}:${p2(d.getMinutes())}` : '' }
export const fromLocal = s => s ? new Date(s).toISOString() : ''
/** "Today 4:30 pm", "Tomorrow", "3 Jan" */
export const when = s => {
  const d = at(s); if (!d) return ''
  const n = Math.round((new Date(isoDay(d) + 'T00:00') - new Date(isoDay(new Date()) + 'T00:00')) / 864e5)
  const w = n === 0 ? t('Today') : n === 1 ? t('Tomorrow') : n === -1 ? t('Yesterday') : dayShort(d)
  return s.length === 10 ? w : `${w}, ${time(d)}`
}
export const ago = s => {
  const m = (Date.now() - at(s)) / 6e4, r = new Intl.RelativeTimeFormat(loc(), { numeric: 'auto', style: 'short' })
  return m < 1 ? t('Just now') : m < 60 ? r.format(-Math.floor(m), 'minute') : m < 1440 ? r.format(-Math.floor(m / 60), 'hour') : m < 43200 ? r.format(-Math.floor(m / 1440), 'day') : day(s)
}
export const size = b => b > 1048576 ? num(b / 1048576, { maximumFractionDigits: 1 }) + ' MB' : num(Math.ceil(b / 1024)) + ' KB'

/* ---------- server ---------- */
export class Bad extends Error { constructor(r, s) { super(r.error); Object.assign(this, r); this.status = s } }
export async function api(name, body = {}) {
  const form = body instanceof FormData
  let r, j
  try {
    r = await fetch('/api/' + name, { method: 'POST', headers: { 'X-CRM': '1', 'X-LANG': LANG, 'X-TZ': Intl.DateTimeFormat().resolvedOptions().timeZone, ...(form ? {} : { 'Content-Type': 'application/json' }) }, body: form ? body : JSON.stringify(body) })
    j = await r.json()
  } catch { throw new Bad({ error: t('No connection. Check your internet and try again.') }, 0) }
  if (!j.ok) { if (r.status === 401 && name !== 'login') window.dispatchEvent(new Event('signed-out')); throw new Bad(j, r.status) }
  return j
}
export const download = (name, q = {}) => { const a = document.createElement('a'); a.href = '/api/' + name + '?' + new URLSearchParams(q); a.download = ''; document.body.append(a); a.click(); a.remove() }
export const ink = hex => { const [r, g, b] = [1, 3, 5].map(i => { const c = parseInt(hex.slice(i, i + 2), 16) / 255; return c <= .03928 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4 }); return .2126 * r + .7152 * g + .0722 * b > .3 ? '#17202b' : '#ffffff' }

/** Loads something and keeps loading / error / reload in one place. */
export function useLoad(fn, deps) {
  const [s, set] = useState({ busy: true }), n = useRef(0)
  const load = useCallback(quiet => {
    const me = ++n.current
    set(o => ({ ...o, busy: !quiet || !o.data, error: null }))
    return fn().then(data => me === n.current && set({ data, busy: false }), error => me === n.current && set(o => ({ data: quiet ? o.data : null, error, busy: false })))
  }, deps)
  useEffect(() => { load(); return () => { n.current++ } }, [load])
  return { ...s, reload: () => load(true), retry: () => load() }
}

/* ---------- app state ---------- */
export const Ctx = createContext(null)
export const useApp = () => useContext(Ctx)
export const go = h => { location.hash = '#/' + h }

/* ---------- pieces ---------- */
export const cx = (...a) => a.filter(Boolean).join(' ')
export function Btn({ kind = '', icon: I, busy, children, className, ...p }) {
  return <button type="button" {...p} disabled={busy || p.disabled} className={cx('btn', kind, !children && 'only', className)}>{busy ? <LoaderCircle size={17} className="spin" /> : I && <I size={17} aria-hidden />}{children && <span>{children}</span>}</button>
}
export const Load = ({ rows = 5 }) => <div className="skel" aria-busy="true" aria-label={t('Loading')}>{Array.from({ length: rows }, (_, i) => <i key={i} style={{ width: `${92 - (i * 17) % 40}%` }} />)}</div>
export const Fault = ({ error, retry }) => <div className="blank"><AlertTriangle size={26} /><h3>{error?.message || t('Something went wrong.')}</h3>{retry && <Btn onClick={retry}>{t('Try again')}</Btn>}</div>
export const Blank = ({ icon: I = Inbox, title, children }) => <div className="blank"><I size={26} /><h3>{title}</h3>{children}</div>
export const State = ({ s, children, rows }) => s.busy && !s.data ? <Load rows={rows} /> : s.error && !s.data ? <Fault error={s.error} retry={s.retry} /> : children(s.data)

export const Face = ({ id, name, sm }) => {
  const { boot } = useApp(), n = name || boot.users.find(u => u.id == id)?.name
  if (!n) return <span className={cx('face none', sm && 'sm')} title={t('Nobody')}>?</span>
  return <span className={cx('face', sm && 'sm')} style={{ '--h': [...n].reduce((a, c) => a * 31 + c.charCodeAt(0) >>> 0, 7) % 12 * 30 }} title={n}>{n.split(/\s+/).slice(0, 2).map(w => [...w][0]).join('').toUpperCase()}</span>
}
const TONE = { new: 'blue', working: 'amber', nurture: '', qualified: 'green', unfit: '', converted: 'ink', open: 'blue', won: 'green', lost: 'red', done: 'green', customer: 'green', prospect: 'blue', partner: 'ink', vendor: '', former: 'red', high: 'red', normal: '', low: '' }
export const Tag = ({ tone = '', children }) => <span className={cx('tag', tone)}>{children}</span>
export const Pill = ({ list, v }) => { const { boot } = useApp(); return v ? <Tag tone={TONE[v]}>{t(boot.lists[list]?.[v] || v)}</Tag> : null }
export const Score = ({ v }) => <span className="score" title={t('Score')}><i style={{ width: `${v}%` }} data-hot={v >= 60 || undefined} /><b>{num(v)}</b></span>

const focusable = 'button:not(:disabled),a[href],input:not(:disabled),select:not(:disabled),textarea:not(:disabled),[tabindex="0"]'
/** Window over the page. side: slides in from the edge. */
export function Sheet({ title, onClose, side, wide, foot, children, guard }) {
  const ref = useRef(), id = useId(), last = useRef(document.activeElement)
  const close = () => { if (!guard?.() || confirm(t('Close without saving?'))) onClose() }
  useEffect(() => {
    const el = ref.current; (el.querySelector('[data-first]') || el.querySelector('.sheet-body ' + focusable.split(',').join(',.sheet-body ')) || el).focus()
    document.body.classList.add('locked')
    return () => { if (!document.querySelector('.veil + .veil')) document.body.classList.remove('locked'); last.current?.focus?.() }
  }, [])
  const box = useRef(), shut = useRef(); shut.current = close
  useEffect(() => { // on the document: a button that was just switched off loses the focus, and Escape must still work
    const f = e => { if (e.key === 'Escape' && [...document.querySelectorAll('.veil')].at(-1) === box.current) shut.current() }
    document.addEventListener('keydown', f); return () => document.removeEventListener('keydown', f)
  }, [])
  const key = e => {
    if (e.key === 'Tab') { const a = [...ref.current.querySelectorAll(focusable)].filter(x => x.offsetParent), f = a[0], l = a.at(-1); if (e.shiftKey && document.activeElement === f) { e.preventDefault(); l.focus() } else if (!e.shiftKey && document.activeElement === l) { e.preventDefault(); f.focus() } }
  }
  return createPortal(<div ref={box} className={cx('veil', side && 'side')} onMouseDown={e => e.target === e.currentTarget && close()} onKeyDown={key}>
    <div ref={ref} className={cx('sheet', wide && 'wide')} role="dialog" aria-modal="true" aria-labelledby={id} tabIndex={-1}>
      <header><h2 id={id}>{title}</h2><Btn kind="quiet" icon={X} aria-label={t('Close')} onClick={close} /></header>
      <div className="sheet-body">{children}</div>{foot && <footer>{foot}</footer>}
    </div></div>, document.body)
}
export function Menu({ label, icon, kind = 'quiet', items, children, end }) {
  const [open, set] = useState(false), ref = useRef()
  useEffect(() => {
    if (!open) return
    const off = e => { if (!ref.current?.contains(e.target)) set(false) }
    document.addEventListener('pointerdown', off); ref.current.querySelector('.menu button')?.focus()
    return () => document.removeEventListener('pointerdown', off)
  }, [open])
  const key = e => {
    if (e.key === 'Escape' && open) { e.stopPropagation(); set(false); ref.current.querySelector('button').focus() }
    if (/Arrow(Up|Down)/.test(e.key) && open) { e.preventDefault(); const a = [...ref.current.querySelectorAll('.menu button:not(:disabled)')], i = a.indexOf(document.activeElement); a[(i + (e.key === 'ArrowDown' ? 1 : a.length - 1)) % a.length]?.focus() }
  }
  const pass = items.filter(Boolean)
  return <div className={cx('menu-box', end && 'end')} ref={ref} onKeyDown={key} onClick={e => e.stopPropagation()}>
    <Btn kind={kind} icon={icon} aria-haspopup="menu" aria-expanded={open} aria-label={label} title={label} onClick={() => set(!open)}>{children}</Btn>
    {open && <div className="menu" role="menu">{pass.map((x, i) => x === '-' ? <hr key={i} /> : x.head ? <p key={i}>{x.head}</p> : <button key={i} role="menuitem" type="button" disabled={x.off} className={x.bad ? 'bad' : ''} onClick={() => { set(false); x.run() }}>{x.icon && <x.icon size={16} />}<span>{x.text}</span>{x.on && <Check size={15} />}</button>)}</div>}
  </div>
}
/** Yes / no question. ask({title, text, yes, bad}) gives a promise. */
export function useAsk() {
  const [q, set] = useState(null)
  const ask = o => new Promise(done => set({ ...o, done }))
  const end = v => { q.done(v); set(null) }
  return [ask, q && <Sheet title={q.title} onClose={() => end(false)} foot={<><Btn onClick={() => end(false)}>{t('Cancel')}</Btn><Btn kind={q.bad ? 'bad' : 'main'} data-first onClick={() => end(true)}>{q.yes}</Btn></>}><p>{q.text}</p></Sheet>]
}

/* ---------- inputs ---------- */
export function Row({ label, need, error, hint, children, wide }) {
  const id = useId()
  return <div className={cx('row', wide && 'span', error && 'wrong')}><label htmlFor={id}>{label}{!!need && <i aria-hidden> *</i>}</label>{React.cloneElement(children, { id, 'aria-invalid': !!error || undefined, 'aria-describedby': error || hint ? id + 'e' : undefined })}{(error || hint) && <small id={id + 'e'}>{error || hint}</small>}</div>
}
export const Text = ({ value, onChange, ...p }) => <input type="text" {...p} value={value ?? ''} onChange={e => onChange(e.target.value)} />
export const Area = ({ value, onChange, ...p }) => <textarea rows={4} {...p} value={value ?? ''} onChange={e => onChange(e.target.value)} />
export const Pick = ({ value, onChange, options, none, ...p }) => <span className="pick"><select {...p} value={value ?? ''} onChange={e => onChange(e.target.value)}>{none !== undefined && <option value="">{none}</option>}{options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select><ChevronDown size={16} aria-hidden /></span>
export const Tick = ({ value, onChange, children, ...p }) => <label className="tick"><input type="checkbox" {...p} checked={!!+value || value === true} onChange={e => onChange(e.target.checked)} />{children && <span>{children}</span>}</label>
export function Tags({ value = [], onChange, id }) {
  const [s, set] = useState('')
  const add = () => { const v = s.trim().replace(/,$/, ''); if (v && !value.includes(v)) onChange([...value, v]); set('') }
  return <div className="tags-in">{value.map(x => <span key={x} className="tag">{x}<button type="button" aria-label={t('Remove {what}', { what: x })} onClick={() => onChange(value.filter(y => y !== x))}><X size={12} /></button></span>)}
    <input id={id} value={s} placeholder={value.length ? '' : t('Type and press Enter')} onChange={e => e.target.value.endsWith(',') ? add() : set(e.target.value)} onBlur={add} onKeyDown={e => { if (e.key === 'Enter' && s) { e.preventDefault(); add() } if (e.key === 'Backspace' && !s && value.length) onChange(value.slice(0, -1)) }} /></div>
}
/** Finds a company, contact, deal or lead while typing. */
export function Finder({ module, value, name, onChange, id, extra, onNew }) {
  const [open, set] = useState(false), [q, setQ] = useState(''), [rows, setRows] = useState(null), [i, setI] = useState(0), [label, setLabel] = useState(name || ''), box = useRef()
  useEffect(() => { setLabel(name || '') }, [name, value])
  useEffect(() => { if (!open) return; let on = true; const h = setTimeout(() => api('pick', { module, q, ...extra }).then(r => on && (setRows(r.rows), setI(0)), () => on && setRows([])), q ? 180 : 0); return () => { on = false; clearTimeout(h) } }, [open, q, module])
  useEffect(() => { if (!open) return; const off = e => !box.current?.contains(e.target) && set(false); document.addEventListener('pointerdown', off); return () => document.removeEventListener('pointerdown', off) }, [open])
  const take = r => { onChange(r?.id || '', r?.name || ''); setLabel(r?.name || ''); setQ(''); set(false) }
  const all = [...(rows || []), ...(onNew && q.trim() && !rows?.some(r => r.name.toLowerCase() === q.trim().toLowerCase()) ? [{ id: 0, name: q.trim(), fresh: 1 }] : [])]
  const use = r => r.fresh ? onNew(r.name).then(x => take(x), () => {}) : take(r)
  return <div className="finder" ref={box}>
    <input id={id} role="combobox" aria-expanded={open} autoComplete="off" value={open ? q : value ? label : ''} placeholder={open && value ? label : t('Type to search')} onFocus={() => set(true)} onClick={() => set(true)} onChange={e => { setQ(e.target.value); set(true) }}
      onKeyDown={e => { if (e.key === 'ArrowDown') { e.preventDefault(); setI(Math.min(i + 1, all.length - 1)) } if (e.key === 'ArrowUp') { e.preventDefault(); setI(Math.max(i - 1, 0)) } if (e.key === 'Enter' && open && all[i]) { e.preventDefault(); use(all[i]) } if (e.key === 'Escape' && open) { e.stopPropagation(); set(false) } if (e.key === 'Tab') set(false) }} />
    {value && !open ? <button type="button" aria-label={t('Clear')} onClick={() => take(null)}><X size={15} /></button> : <Search size={15} aria-hidden />}
    {open && <ul role="listbox">{!rows ? <li className="dim">{t('Loading')}</li> : !all.length ? <li className="dim">{t('Nothing found')}</li> : all.map((r, k) => <li key={r.id + r.name} role="option" aria-selected={k === i} onPointerDown={e => { e.preventDefault(); use(r) }}>{r.fresh ? t('Add "{name}"', { name: r.name }) : r.name}</li>)}</ul>}
  </div>
}
export const useUsers = () => { const { boot } = useApp(); return boot.users.filter(u => u.active).map(u => [u.id, u.name]) }

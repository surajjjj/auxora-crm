// The frame: rail, file tabs, search, quick add, notices, and which page is open.
import React, { useCallback, useEffect, useRef, useState } from 'react'
import { createRoot } from 'react-dom/client'
import { BarChart3, Bell, Building2, CalendarCheck, Handshake, House, LogOut, Menu as MenuI, Moon, Plus, Search, Settings, Sun, Target, UserRound, X } from 'lucide-react'
import { Blank, Btn, Ctx, Face, Fault, Load, Menu, Sheet, ago, api, at, cx, go, ink, lang, num, setLocale, setWords, t, L, useApp, dayShort, day } from './core.jsx'
import { Auth, Mark } from './auth.jsx'
import { HomePage, ReportsPage } from './home.jsx'
import { ListPage } from './list.jsx'
import { RecordPage } from './record.jsx'
import { DealsPage } from './deals.jsx'
import { ActivitiesPage } from './activities.jsx'
import { SettingsPage } from './settings.jsx'
import { Editor } from './form.jsx'

export const ICONS = { home: House, leads: Target, deals: Handshake, contacts: UserRound, companies: Building2, activities: CalendarCheck, reports: BarChart3, settings: Settings }
const route = () => location.hash.replace(/^#\//, '').split('?')[0].split('/').filter(Boolean)
const saved = () => { try { return JSON.parse(sessionStorage.tabs || '[]') } catch { return [] } }

function look(theme, brand = {}) {
  const r = document.documentElement, c = brand.color || '#F2B110', want = theme || brand.theme || 'auto'
  r.dataset.theme = want === 'auto' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : want
  r.style.setProperty('--c', c); r.style.setProperty('--on', ink(c)); r.style.setProperty('--r', (brand.round ?? 8) + 'px')
}

function Finder({ onClose }) {
  const { boot } = useApp(), [q, set] = useState(''), [rows, setRows] = useState([]), [i, setI] = useState(0), [busy, setB] = useState(false)
  useEffect(() => { if (q.trim().length < 2) return setRows([]); setB(true); let on = true; const h = setTimeout(() => api('search', { q }).then(r => on && (setRows(r.found), setI(0)), () => {}).finally(() => on && setB(false)), 160); return () => { on = false; clearTimeout(h) } }, [q])
  const pages = Object.keys(ICONS).filter(k => allowed(boot, k)).map(k => ({ page: k, name: pageName(boot, k) })), hit = q.trim() ? pages.filter(p => p.name.toLowerCase().includes(q.trim().toLowerCase())) : pages, all = [...rows, ...hit]
  const use = x => { onClose(); go(x.page || `${x.module}/${x.id}`) }
  return <div className="veil top" onMouseDown={e => e.target === e.currentTarget && onClose()}><div className="finder-box" role="dialog" aria-label={t('Search')} onKeyDown={e => { if (e.key === 'Escape') onClose(); if (e.key === 'ArrowDown') { e.preventDefault(); setI(Math.min(i + 1, all.length - 1)) } if (e.key === 'ArrowUp') { e.preventDefault(); setI(Math.max(0, i - 1)) } if (e.key === 'Enter' && all[i]) use(all[i]) }}>
    <label><Search size={19} aria-hidden /><input autoFocus value={q} onChange={e => set(e.target.value)} placeholder={t('Name, phone, email, company or deal')} aria-label={t('Search')} /><kbd>Esc</kbd></label>
    <ul>{all.map((x, k) => { const I = ICONS[x.page || x.module]; return <li key={k}><button className={cx(k === i && 'on')} onMouseMove={() => setI(k)} onClick={() => use(x)}><I size={17} /><b>{x.name}</b><span className="dim">{x.page ? t('Page') : [t(boot.modules[x.module].one), x.module === 'deals' ? t(boot.lists.deal_status[x.sub]) : x.module === 'activities' ? t(boot.lists.activity_kind[x.sub]) : x.sub].filter(Boolean).join(' · ')}</span></button></li> })}{q.trim().length > 1 && !busy && !all.length && <li className="dim pad">{t('Nothing found')}</li>}</ul></div></div>
}
const allowed = (b, k) => k === 'home' || (k === 'settings') || (k === 'reports' ? b.areas.reports.includes('see') : !!b.modules[k])
const pageName = (b, k) => k === 'home' ? t('Home') : k === 'reports' ? t('Reports') : k === 'settings' ? t('Settings') : t(b.modules[k].many)

function Notices() {
  const { boot } = useApp(), [d, set] = useState({ rows: [], unread: boot.unread }), [open, setO] = useState(false), box = useRef()
  const load = read => api('notices', { read }).then(set, () => {})
  useEffect(() => { load(); const h = setInterval(() => document.visibilityState === 'visible' && load(), 60000); return () => clearInterval(h) }, [])
  useEffect(() => { if (!open) return; const off = e => !box.current?.contains(e.target) && setO(false); document.addEventListener('pointerdown', off); return () => document.removeEventListener('pointerdown', off) }, [open])
  return <div className="menu-box end" ref={box} onKeyDown={e => e.key === 'Escape' && setO(false)}><Btn kind="quiet bell" icon={Bell} aria-expanded={open} aria-label={d.unread ? t('{n} new notices', { n: num(d.unread) }) : t('Notices')} onClick={() => { if (open) setO(false); else { setO(true); load(1) } }} />{d.unread > 0 && !open && <em className="dot">{num(Math.min(99, d.unread))}</em>}
    {open && <div className="menu notices"><h3>{t('Notices')}</h3>{d.rows.length ? d.rows.map(n => <a key={n.id} href={`#/${n.link}`} onClick={() => setO(false)}>{t(n.text, n.vars)}<small>{ago(n.at)}</small></a>) : <p className="dim pad">{t('No notices yet.')}</p>}</div>}</div>
}

function Frame({ path }) {
  const app = useApp(), { boot } = app, [find, setFind] = useState(false), [neu, setNew] = useState(null), [more, setMore] = useState(false), page = path[0] || 'home', key = path.join('/')
  const rail = ['home', 'leads', 'deals', 'contacts', 'companies', 'activities', 'reports'].filter(k => allowed(boot, k)), adds = Object.entries(boot.modules).filter(([, m]) => m.acts.includes('add'))
  useEffect(() => { const f = e => { const typing = /INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || document.querySelector('.veil'); if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); setFind(true) } else if (!typing && !e.ctrlKey && !e.metaKey && !e.altKey) { if (e.key === '/') { e.preventDefault(); setFind(true) } if (e.key === 'n' && boot.org.open) { e.preventDefault(); setNew(boot.modules[page]?.acts.includes('add') ? page : adds[0]?.[0]) } } }; addEventListener('keydown', f); return () => removeEventListener('keydown', f) }, [page])
  useEffect(() => { setMore(false); document.querySelector('.desk-top')?.scrollTo(0, 0) }, [key])
  const left = Math.ceil((at(boot.org.ends) - Date.now()) / 864e5), dark = document.documentElement.dataset.theme === 'dark'
  const link = k => { const I = ICONS[k]; return <a key={k} href={`#/${k}`} aria-current={page === k ? 'page' : undefined}><I size={20} /><span>{pageName(boot, k)}</span></a> }
  let body
  if (page === 'home') body = <HomePage />
  else if (page === 'settings') body = <SettingsPage part={path[1]} />
  else if (page === 'reports' && allowed(boot, 'reports')) body = <ReportsPage />
  else if (boot.modules[page]) body = path[1] ? <RecordPage key={key} module={page} id={+path[1]} /> : page === 'deals' ? <DealsPage /> : page === 'activities' ? <ActivitiesPage /> : <ListPage key={page} module={page} />
  else body = <Blank title={t('This page is not there, or you may not see it.')}><Btn onClick={() => go('home')}>{t('Go to Home')}</Btn></Blank>
  return <div className="app"><a className="skip" href="#main" onClick={e => { e.preventDefault(); document.getElementById('main').focus() }}>{t('Skip to the page')}</a>
    <nav className="rail" aria-label={t('Main')}><a href="#/home" className="logo" aria-label={boot.org.name}>{boot.org.brand.logo ? <img src={boot.org.brand.logo} alt="" /> : <Mark />}</a>{rail.map(link)}<span className="grow" />{link('settings')}</nav>
    <div className="frame"><header className="strip"><div className="tabs" role="list">{!app.tabs.some(x => x.k === key) && <div role="listitem" className="on"><a href={`#/${page}`}>{allowed(boot, page) ? pageName(boot, page) : '…'}</a></div>}{app.tabs.map(x => { const I = ICONS[x.m]; return <div key={x.k} role="listitem" className={cx(x.k === key && 'on')} onAuxClick={e => e.button === 1 && app.closeTab(x.k)}><a href={`#/${x.k}`} title={x.n}><I size={14} />{x.n}</a><button aria-label={t('Close {what}', { what: x.n })} onClick={() => { app.closeTab(x.k); if (x.k === key) go(x.m) }}><X size={13} /></button></div> })}</div>
      <span className="phone-title">{boot.org.brand.logo ? <img src={boot.org.brand.logo} alt={boot.org.name} /> : <><Mark s={26} /><b>{boot.org.name}</b></>}</span><span className="grow" />
      {boot.org.delete_on ? <a className="trial over" href="#/settings/plan"><span className="wide">{t('Account is deleted on {date}', { date: day(boot.org.delete_on + ' 12:00:00') })}</span><span className="slim">{t('Being deleted')}</span></a> : !boot.org.open ? <a className="trial over" href={boot.edition === 'own' ? '#/settings/licence' : '#/settings/plan'}>{boot.edition === 'own' ? t('No licence: read only') : t('Plan ended: read only')}</a> : boot.org.trial && <a className="trial" href="#/settings/plan">{left > 1 ? <><span className="wide">{t('{n} days of trial left', { n: num(left) })}</span><span className="slim">{t('{n} days left', { n: num(left) })}</span></> : t('Trial ends today')}</a>}
      <button className="search-btn" onClick={() => setFind(true)} aria-label={t('Search')}><Search size={16} /><span>{t('Search')}</span><kbd>{/Mac/.test(navigator.platform) ? '⌘K' : 'Ctrl K'}</kbd></button>
      {boot.org.open && adds.length > 0 && <Menu end label={t('Add')} icon={Plus} kind="main" items={adds.map(([k, m]) => ({ icon: ICONS[k], text: t(m.add), run: () => setNew(k) }))} />}
      <Notices /><Menu end label={t('My account')} kind="quiet me" items={[{ head: `${boot.me.name} · ${boot.me.role}` }, { icon: UserRound, text: t('My login'), run: () => go('settings/me') }, { icon: dark ? Sun : Moon, text: dark ? t('Light look') : t('Dark look'), run: () => app.setPrefs({ theme: dark ? 'light' : 'dark' }) }, '-', { head: t('Language') }, ...Object.entries(boot.langs).map(([k, n]) => ({ text: n, on: lang() === k, run: () => app.setLang(k) })), '-', { icon: LogOut, text: t('Sign out'), run: app.out }]}><Face name={boot.me.name} /></Menu></header>
      <main id="main" tabIndex={-1} className="desk-top">{body}</main></div>
    <nav className="dock" aria-label={t('Main')}>{['home', 'leads', 'deals', 'activities'].filter(k => allowed(boot, k)).map(link)}<button aria-expanded={more} onClick={() => setMore(true)}><MenuI size={20} /><span>{t('More')}</span></button></nav>
    {more && <Sheet title={t('More')} onClose={() => setMore(false)}><div className="more-list">{['contacts', 'companies', 'reports', 'settings'].filter(k => allowed(boot, k)).map(link)}</div></Sheet>}
    {find && <Finder onClose={() => setFind(false)} />}{neu && <Editor module={neu} onClose={() => setNew(null)} onSaved={r => { app.bump(); go(`${neu}/${r.id}`) }} />}
  </div>
}

function App() {
  const [boot, setBoot] = useState(null), [err, setErr] = useState(null), [path, setPath] = useState(route), [tick, setTick] = useState(0), [toasts, setToasts] = useState([]), [tabs, setTabs] = useState(saved), [, draw] = useState(0)
  const load = useCallback(async l => { try { const b = await api('me'); const want = l || (b.me ? b.lang : localStorage.lang && b.langs[localStorage.lang] ? localStorage.lang : b.lang), w = await api('words', { lang: want }); setWords(w.lang, w.words); setLocale(b.org); look(b.me?.prefs.theme, { ...b.look, ...b.org?.brand }); document.title = b.org ? `${b.org.name} · Auxora CRM` : 'Auxora CRM'; setBoot(b); setErr(null) } catch (e) { setErr(e) } }, [])
  useEffect(() => { load(); const h = () => setPath(route()), o = () => load(); addEventListener('hashchange', h); addEventListener('signed-out', o); const fresh = () => { setTabs([]); load().then(() => setTick(n => n + 1)) }; addEventListener('demo-new', fresh); const mq = matchMedia('(prefers-color-scheme: dark)'); mq.addEventListener('change', o); return () => { removeEventListener('hashchange', h); removeEventListener('signed-out', o); removeEventListener('demo-new', fresh); mq.removeEventListener('change', o) } }, [])
  useEffect(() => { sessionStorage.tabs = JSON.stringify(tabs) }, [tabs])
  const toast = (text, bad) => { const id = Math.random(); setToasts(x => [...x.slice(-2), { id, text, bad }]); setTimeout(() => setToasts(x => x.filter(y => y.id !== id)), bad ? 7000 : 3200) }
  if (err && !boot) return <Fault error={err} retry={() => load()} />
  if (!boot) return <div className="boot"><Mark s={46} /></div>
  const setLang = async l => { localStorage.lang = l; if (boot.me) await api('prefs', { lang: l }).catch(() => {}); await load(l) }
  const app = { boot, tick, toast, tabs, setLang, reload: () => load(), bump: () => setTick(n => n + 1),
    setPrefs: s => { setBoot(b => ({ ...b, me: { ...b.me, prefs: { ...b.me.prefs, ...s } } })); if (s.theme) { look(s.theme, { ...boot.look, ...boot.org.brand }); draw(n => n + 1) } api('prefs', { set: s }).catch(e => toast(e.message, 1)) },
    tab: (k, n, m) => setTabs(x => x.some(y => y.k === k) ? x.map(y => y.k === k ? { ...y, n } : y) : [...x.slice(-7), { k, n, m }]), closeTab: k => setTabs(x => x.filter(y => y.k !== k)),
    out: () => api('logout').then(() => { setTabs([]); go('login'); load() }) }
  return <Ctx.Provider value={app}>{boot.me ? <Frame key={boot.org.name} path={path} /> : <Auth boot={boot} page={path[0]} start={() => load()} lang={lang()} setLang={setLang} />}<div className="toasts" role="status" aria-live="polite">{toasts.map(x => <div key={x.id} className={cx(x.bad && 'bad')}>{x.text}</div>)}</div></Ctx.Provider>
}
createRoot(document.getElementById('app')).render(<App />)

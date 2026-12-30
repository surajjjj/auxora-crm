// Sign in, code, forgot password, sign up.
import React, { useEffect, useState } from 'react'
import { Languages } from 'lucide-react'
import { Btn, Pick, Row, Text, api, go, t } from './core.jsx'

export const Mark = ({ s = 34 }) => <svg width={s} height={s} viewBox="0 0 40 40" aria-hidden className="mark"><path d="M4 9a3 3 0 0 1 3-3h9l3 4h14a3 3 0 0 1 3 3v18a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3Z" fill="var(--c)" /><path d="M13.5 28 20 14.5 26.500 28M16 23.600h8" stroke="var(--on)" strokeWidth="2.800" fill="none" strokeLinecap="round" strokeLinejoin="round" /></svg>
const DEMO = ['owner', 'manager', 'arjun', 'viewer'], NAMES = { owner: 'Owner', manager: 'Sales manager', arjun: 'Sales person', viewer: 'Viewer' }

export function Auth({ boot, start, setLang, lang, page }) {
  const [d, set] = useState({}), [step, setStep] = useState(''), [ticket, setT] = useState(''), [err, setErr] = useState(null), [busy, setB] = useState(false), [msg, setMsg] = useState('')
  const on = k => v => { set({ ...d, [k]: v }); setErr(null) }, at = ['forgot', 'signup', 'welcome'].includes(page) ? page : 'login', key = at === 'welcome' ? location.hash.split('/')[2] || '' : '', [who, setWho] = useState(null), own = boot.edition === 'own'
  const run = async (name, body, then) => { setB(true); setErr(null); try { await then(await api(name, body)) } catch (e) { setErr(e) } finally { setB(false) } }
  const inside = r => { if (r.step === 'code') { setT(r.ticket); setStep('code'); set(o => ({ ...o, code: '' })) } else { go('home'); return start() } }
  useEffect(() => { if (key) run('welcome', { key }, setWho) }, [key])
  const send = e => { e.preventDefault()
    if (step === 'code') return run(at === 'signup' ? 'signup_code' : 'login_code', { ticket, code: d.code }, inside)
    if (step === 'reset') return run('reset', { ticket, code: d.code, password: d.password }, () => { setMsg(t('Your new password is set. Sign in now.')); setStep(''); set({ email: d.email }); go('login') })
    if (at === 'login') return run('login', { email: d.email, password: d.password }, inside)
    if (at === 'welcome') return run('welcome', { key, password: d.password, industry: d.industry }, inside)
    if (at === 'forgot') return run('forgot', { email: d.email }, r => { setT(r.ticket); setStep('reset'); set(o => ({ ...o, password: '', code: '' })) })
    return run('signup', { ...d, lang }, inside) }
  const f = (k, l, p = {}) => <Row label={l} error={err?.field === k ? err.message : null} hint={p.hint}><Text required value={d[k]} onChange={on(k)} {...p} hint={undefined} /></Row>
  const code = f('code', t('6 digit code'), { inputMode: 'numeric', autoComplete: 'one-time-code', maxLength: 6, className: 'code' }), leave = p => { setStep(''); setErr(null); setMsg(''); go(p) }
  const trade = <Row label={t('Business type')} hint={t('Sets the words, stages and fields for you. You can change them later.')}><Pick value={d.industry || (boot.industries.other ? 'other' : Object.keys(boot.industries)[0])} onChange={on('industry')} options={Object.entries(boot.industries).map(([k, n]) => [k, t(n)])} /></Row>
  return <div className="auth"><main><header><Mark /><b>Auxora CRM</b><span className="grow" /><span className="lang"><Languages size={16} aria-hidden /><Pick aria-label={t('Language')} value={lang} onChange={setLang} options={Object.entries(boot.langs)} /></span></header>
    <form onSubmit={send}>{step === 'code' ? <><h1>{t('Check your email')}</h1><p>{t('We sent a code to {email}.', { email: d.email })}</p>{code}</> : step === 'reset' ? <><h1>{t('Set a new password')}</h1><p>{t('If {email} has a login, a code is on its way there.', { email: d.email })}</p>{code}{f('password', t('New password'), { type: 'password', autoComplete: 'new-password', hint: t('At least 10 characters with a letter and a number.') })}</>
      : at === 'login' ? <><h1>{t('Sign in')}</h1>{msg && <p className="note" role="status">{msg}</p>}{f('email', t('Email'), { type: 'email', autoComplete: 'username' })}{f('password', t('Password'), { type: 'password', autoComplete: 'current-password' })}</>
      : at === 'forgot' ? <><h1>{t('Forgot your password?')}</h1><p>{t('Write your login email. We send you a code to set a new one.')}</p>{f('email', t('Email'), { type: 'email', autoComplete: 'username' })}</>
      : at === 'welcome' ? <><h1>{t('Choose your password')}</h1>{who && <><p>{t('{org} is ready. You sign in with {email}.', who)}</p>{trade}{f('password', t('Password'), { type: 'password', autoComplete: 'new-password', hint: t('At least 10 characters with a letter and a number.') })}</>}</>
      : <><h1>{own ? t('Set up your CRM') : t('Try it free for 14 days')}</h1><p>{own ? t('Make the owner login first.') : t('No card needed. After that you can still read and download everything.')}</p>{f('org', t('Company name'), { autoComplete: 'organization' })}{Object.keys(boot.industries).length > 1 && trade}{f('name', t('Your name'), { autoComplete: 'name' })}{f('email', t('Work email'), { type: 'email', autoComplete: 'email' })}{f('phone', t('Phone'), { type: 'tel', autoComplete: 'tel', required: false })}{f('password', t('Password'), { type: 'password', autoComplete: 'new-password', hint: t('At least 10 characters with a letter and a number.') })}</>}
      {err && !['email', 'password', 'org', 'name', 'code'].includes(err.field) && <p className="note bad" role="alert">{err.message}</p>}
      {(at !== 'welcome' || who) && <Btn kind="main big" type="submit" busy={busy}>{step === 'code' ? t('Continue') : step === 'reset' ? t('Save password') : at === 'login' ? t('Sign in') : at === 'forgot' ? t('Send me a code') : t('Open my account')}</Btn>}
      <div className="bar under">{step || at !== 'login' ? <Btn kind="link" onClick={() => leave('login')}>{t('Back to sign in')}</Btn> : !boot.demo && <Btn kind="link" onClick={() => leave('forgot')}>{t('Forgot password')}</Btn>}{at === 'login' && !step && boot.signup && <Btn kind="link" onClick={() => leave('signup')}>{t('Open a new account')}</Btn>}</div>
    </form>
    {boot.demo && <div className="demo"><p>{t('This is a demo with made-up data. Choose a role to look around.')}</p>{DEMO.map(u => <Btn key={u} onClick={() => run('login', { email: `${u}@kestrel.example`, password: 'demo-login-2026' }, inside)}>{t(NAMES[u])}</Btn>)}</div>}</main>
    <aside aria-hidden><div className="files">{[[t('Lead'), 'a'], [t('Meeting'), 'b'], [t('Proposal sent'), 'c'], [t('Won'), 'd']].map(([w, k]) => <div key={k} className={k}><span>{w}</span></div>)}</div><p>{t('Every customer, every promise, one file.')}</p></aside></div>
}

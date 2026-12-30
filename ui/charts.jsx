// Charts drawn by hand in SVG. One axis each, values readable without colour, table text for screen readers.
import React, { useLayoutEffect, useRef, useState } from 'react'
import { cx, lang, monthName, money, num, short, t } from './core.jsx'

export function useWidth() {
  const ref = useRef(), [w, set] = useState(0)
  useLayoutEffect(() => { const o = new ResizeObserver(e => set(Math.floor(e[0].contentRect.width))); o.observe(ref.current); return () => o.disconnect() }, [])
  return [ref, w]
}
const Tip = ({ x, w, children }) => <div className="tip" style={{ left: Math.max(90, Math.min(w - 90, x)) }}>{children}</div>

/** The pipeline as a stream: the thicker the band, the more money sits in that stage. */
export function Stream({ stages, names, onPick }) {
  const [ref, w] = useWidth(), [on, set] = useState(null)
  const H = 150, max = Math.max(...stages.map(s => s.value), 1), n = stages.length, step = w / n
  const h = stages.map(s => s.value ? Math.max(8, s.value / max * H) : 2)
  const mid = H / 2, edge = i => i === 0 ? h[0] : i === n ? h[n - 1] * .72 : (h[i - 1] + h[i]) / 2
  const seg = i => { // left edge, plateau in the middle, right edge, all in smooth curves
    const a = i * step + (i ? 1 : 0), b = (i + 1) * step - (i < n - 1 ? 1 : 0), c = (a + b) / 2, e1 = edge(i) / 2, e2 = edge(i + 1) / 2, p = h[i] / 2, k = step / 4
    return `M${a} ${mid - e1}C${a + k} ${mid - e1} ${c - k} ${mid - p} ${c} ${mid - p}S${b - k} ${mid - e2} ${b} ${mid - e2}V${mid + e2}C${b - k} ${mid + e2} ${c + k} ${mid + p} ${c} ${mid + p}S${a + k} ${mid + e1} ${a} ${mid + e1}Z`
  }
  return <div className="stream" ref={ref}>
    <div className="stream-heads">{stages.map((s, i) => <button key={s.id} type="button" className={cx(on === i && 'on')} onMouseEnter={() => set(i)} onMouseLeave={() => set(null)} onClick={() => onPick(s)}><span>{names[s.id]}</span><b>{short(s.value)}</b><small>{t('{n} deals', { n: num(s.n) })}</small></button>)}</div>
    {w > 0 && <svg width={w} height={H} aria-hidden>{stages.map((s, i) => <path key={s.id} d={seg(i)} style={{ fill: `var(--seq${Math.min(4, 1 + Math.round(i * 3 / Math.max(1, n - 1)))})`, opacity: on === null || on === i ? 1 : .45 }} onMouseEnter={() => set(i)} onMouseLeave={() => set(null)} onClick={() => onPick(s)} />)}</svg>}
  </div>
}

const nice = m => { const p = 10 ** Math.floor(Math.log10(m || 1)); return [1, 2, 2.5, 5, 10].map(x => x * p).find(x => x >= m) || m }
/** Money won per month, then what open deals should bring, weighted by chance. */
export function Months({ data, now }) {
  const [ref, w] = useWidth(), [on, set] = useState(null)
  const H = 190, L = lang() === "en" ? 52 : 72, B = 24, top = nice(Math.max(...data.map(d => d.won + d.weighted), 1) / 4) * 4
  const step = (w - L) / data.length, bw = Math.min(24, step * .62), y = v => (H - B) * (1 - v / top) + 4
  const bar = (x, a, b, round) => { const r = round ? Math.min(4, (b - a) / 2) : 0; return `M${x} ${b}V${a + r}Q${x} ${a} ${x + r} ${a}H${x + bw - r}Q${x + bw} ${a} ${x + bw} ${a + r}V${b}Z` }
  return <div className="plot" ref={ref}>
    <div className="key"><span><i style={{ background: 'var(--s1)' }} />{t('Won')}</span><span><i style={{ background: 'var(--s3)' }} />{t('Expected from open deals')}</span></div>
    {w > 0 && <svg width={w} height={H + 6} role="img" aria-label={t('Won and expected by month')}>
      {[0, 1, 2, 3, 4].map(i => <g key={i}><line x1={L} x2={w} y1={y(top * i / 4)} y2={y(top * i / 4)} className="grid" /><text x={L - 8} y={y(top * i / 4) + 4} textAnchor="end">{i ? short(top * i / 4) : 0}</text></g>)}
      {data.map((d, i) => { const x = L + i * step + (step - bw) / 2, y0 = y(0), y1 = y(d.won), y2 = y(d.won + d.weighted), gap = d.won && d.weighted ? 2 : 0
        return <g key={d.m} onMouseEnter={() => set(i)} onMouseLeave={() => set(null)}>
          <rect x={L + i * step} y={0} width={step} height={H} fill="transparent" />
          {d.won > 0 && <path d={bar(x, y1, y0, !d.weighted)} fill="var(--s1)" opacity={on === null || on === i ? 1 : .5} />}
          {d.weighted > 0 && y1 - gap > y2 && <path d={bar(x, y2, y1 - gap, true)} fill="var(--s3)" opacity={on === null || on === i ? 1 : .5} />}
          {(step > 30 || i % 2 === 0) && <text x={x + bw / 2} y={H - 2} textAnchor="middle" className={d.m === now ? 'now' : ''}>{monthName(d.m + '-01')}</text>}
        </g> })}
    </svg>}
    {on !== null && <Tip x={L + (on + .5) * step} w={w}><b>{monthName(data[on].m + '-01')} {data[on].m.slice(0, 4)}</b>{data[on].won > 0 && <p>{t('Won')}<span>{money(data[on].won)}</span></p>}{data[on].open > 0 && <><p>{t('Open deals')}<span>{money(data[on].open)}</span></p><p>{t('Expected')}<span>{money(Math.round(data[on].weighted))}</span></p></>}{!data[on].won && !data[on].open && <p>{t('Nothing in this month')}</p>}</Tip>}
    <table className="hear"><caption>{t('Won and expected by month')}</caption><tbody>{data.map(d => <tr key={d.m}><th>{d.m}</th><td>{money(d.won)}</td><td>{money(d.weighted)}</td></tr>)}</tbody></table>
  </div>
}

/** Plain bars with name, value and an optional second fact. */
export function Bars({ rows, fmt = num, empty }) {
  const max = Math.max(...rows.map(r => r.v), 1)
  if (!rows.length) return <p className="dim pad">{empty || t('Nothing in this period yet.')}</p>
  return <ul className="bars">{rows.map((r, i) => <li key={i} title={r.tip}><span>{r.name}</span><i><b style={{ width: `${r.v ? Math.max(1, r.v / max * 100) : 0}%` }} /></i><strong>{fmt(r.v)}</strong>{r.more !== undefined && <small>{r.more}</small>}</li>)}</ul>
}

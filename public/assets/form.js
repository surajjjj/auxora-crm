/* Public web form: sends the answers and shows the thank-you text. */
(function () {
  var f = document.getElementById('f'), e = f.querySelector('.err'), b = f.querySelector('button')
  f.addEventListener('submit', function (ev) {
    ev.preventDefault(); e.textContent = ''; b.disabled = true
    var d = {}, x = new FormData(f); x.forEach(function (v, k) { d[k] = v })
    var q = new URLSearchParams(location.search)
    fetch('/api/form_submit', { method: 'POST', headers: { 'X-CRM': '1', 'X-LANG': document.documentElement.lang, 'Content-Type': 'application/json' }, body: JSON.stringify({ token: f.dataset.token, data: d, fax: d.fax, consent: d.consent, campaign: q.get('utm_campaign') || '' }) })
      .then(function (r) { return r.json() }).then(function (r) {
        if (!r.ok) { e.textContent = r.error; b.disabled = false; var i = f.elements[r.field]; if (i) i.focus(); return }
        var p = document.createElement('p'); p.className = 'thanks'; p.setAttribute('role', 'status'); p.textContent = r.thanks; f.replaceChildren(p)
      }).catch(function () { e.textContent = f.dataset.bad; b.disabled = false })
  })
})()

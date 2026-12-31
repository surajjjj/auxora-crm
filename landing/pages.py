#!/usr/bin/env python3
"""python3 landing/pages.py <out folder>: the privacy page and the page about deleting an account, in the look of the landing page."""
import sys
PRIVACY_ON = False  # Suraj writes the policy; the text below is only a draft. Turn on with the approved text, and put the link back in landing/index.html
from pathlib import Path
CSS = """*{box-sizing:border-box;margin:0}body{font:400 18px/1.6 Anek,system-ui,sans-serif;color:#17202b;background:#fff}header{background:#f2b110;padding:14px max(5vw,16px) clamp(30px,5vw,60px)}header .t{display:flex;justify-content:space-between;align-items:center;gap:16px;min-height:48px}a{color:inherit}header a{font-weight:620;text-decoration:none;padding:12px 0}header a:hover{text-decoration:underline}h1{font-size:clamp(38px,6vw,72px);line-height:1;font-weight:720;letter-spacing:-.03em;margin-top:clamp(26px,5vw,60px);max-width:16ch}header p{margin-top:14px}main{max-width:760px;padding:34px 16px 70px;margin:0 auto}h2{font-size:27px;line-height:1.2;font-weight:680;margin:44px 0 10px}p,ul,ol{margin:0 0 14px}ul,ol{padding-inline-start:22px}li{margin-bottom:6px}main a{color:#17202b;text-decoration-color:#d99a00;text-decoration-thickness:2px;text-underline-offset:3px;overflow-wrap:anywhere}:focus-visible{outline:3px solid #17202b;outline-offset:3px}footer{background:#17202b;color:#c5ced8;padding:28px max(5vw,16px)}footer a{color:#fff;margin-inline-end:22px}"""
HELP = '<a href="mailto:support@auxorasystems.com">support@auxorasystems.com</a>'
def page(title, line, about, body):
    return f"""<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{title} · Auxora CRM</title><meta name="description" content="{about}"><link rel="icon" href="/assets/icon.svg" type="image/svg+xml"><link rel="stylesheet" href="/site/fonts.css"><style>{CSS}</style></head>
<body><header><div class="t"><a href="/">Auxora CRM</a><a href="/app">Sign in</a></div><h1>{title}</h1><p>{line}</p></header><main>{body}</main><footer>{'<a href="/privacy">Privacy</a>' if PRIVACY_ON else ""}<a href="/delete-account">Delete an account</a><a href="https://auxorasystems.com">AUXORA Systems</a></footer></body></html>
"""
PRIVACY = f"""
<p>This page is about Auxora CRM on crm.auxorasystems.com and the Auxora CRM app for Android. It is run by AUXORA Systems Pvt. Ltd., India ("we"). A copy of the CRM that a company bought and runs on its own server is run by that company, not by us.</p>
<h2>Who is responsible for what</h2>
<p>A company that uses the CRM puts its own records into it: its leads, customers, deals and notes. Those records belong to that company, and it decides what is stored. We keep them for the company. If you are a customer of such a company and want to see, correct or remove your details, please ask that company.</p>
<p>For the login accounts of the CRM itself, we are responsible.</p>
<h2>What we store</h2>
<ul><li><b>Account:</b> company name, your name, email, phone if you give it, job title, language and time zone. Your password is stored only as a one-way hash, so we cannot read it.</li>
<li><b>What the company enters:</b> leads, contacts, companies, deals, activities, notes and uploaded files.</li>
<li><b>Safety:</b> sign-in times, IP address, browser or phone type, and a log of who added, changed, downloaded or deleted what.</li>
<li><b>Payments:</b> plan, amount, date and method. We do not store card numbers or bank passwords.</li>
<li><b>Web forms:</b> when a company puts our form on its website, what a visitor writes there goes to that company's CRM.</li></ul>
<h2>What we use it for</h2>
<p>To run the CRM, keep accounts safe, send sign-in codes and mails about your plan, and answer when you write to us. We do not sell data, we do not show advertisements, and we do not use your records to train AI. There is no analytics or advertising tracker in the CRM, on this website or in the app.</p>
<h2>Cookies</h2>
<p>One cookie keeps you signed in. There are no advertising or tracking cookies.</p>
<h2>The Android app</h2>
<p>The app talks only to the CRM server you sign in to. A copy of the records you may see is kept in the app's private storage, so that it also works without a network. The app asks before it uses these, and works without them:</p>
<ul><li><b>Microphone:</b> only when you record a voice note for a record.</li><li><b>Photos:</b> taken in your phone's own camera app. Our app gets only the photo you take for a record.</li><li><b>Files:</b> only the file you choose.</li><li><b>Notifications:</b> for reminders of your calls, meetings and tasks.</li><li><b>Fingerprint or face:</b> checked by your phone. The app only learns yes or no.</li></ul>
<h2>Who else gets data</h2>
<ul><li>The companies that host our server and carry our mail, only as far as this is needed.</li><li>If a company sets its own mail account in the CRM, its mails go through that account.</li><li>When you pay online, the payment company handles your payment details.</li><li>Authorities, when the law makes us.</li></ul>
<h2>How we protect it</h2>
<p>The connection is encrypted (HTTPS). Mail passwords are stored encrypted. Every company sees only its own records, and its owner decides what each person may see. 2-step sign-in can be turned on. A backup is made every day and stored encrypted.</p>
<h2>How long we keep it</h2>
<ul><li>As long as the account exists. When a plan ends you can still read, print and download everything.</li><li>When an owner deletes the account, everything is deleted 30 days later. Until then it can be taken back.</li><li>Backups are replaced after 14 days, so deleted data is gone from them too by then.</li><li>Payment lines (company name, plan, amount, date) stay as long as tax law asks for them.</li></ul>
<p>How to do it: <a href="/delete-account">delete an account</a>.</p>
<h2>Your rights</h2>
<p>You can see and correct your own details in Settings. An owner can download all records as an Excel file at any time. For anything else, or a complaint about how we handle your data, write to {HELP}.</p>
<h2>Children</h2>
<p>The CRM is made for businesses. Accounts are not meant for anybody under 18.</p>
<h2>Changes</h2>
<p>When this page changes, the date at the top changes. For an important change we also write to the owners of the accounts.</p>"""
DELETE = f"""
<p>This is for Auxora CRM by AUXORA Systems, on the web and in the Android app.</p>
<h2>Delete a company account</h2>
<ol><li><a href="/app#/settings/plan">Sign in</a> as an owner.</li><li>Open Settings, then "Plan and data".</li><li>Press "Delete the account" and confirm with your password.</li></ol>
<p>In the Android app (version 1.0.1 or newer): More, then Settings, then "Delete the account".</p>
<p>We send a mail to every owner. For 30 days nothing is lost: sign in and press "Keep my account" to stop it. After 30 days it cannot be undone.</p>
<h2>What is deleted</h2>
<p>All leads, contacts, companies, deals, activities, notes, uploaded files, settings, logs and every login of the company.</p>
<h2>What stays, and how long</h2>
<ul><li>Encrypted backups, up to 14 more days.</li><li>Payment lines (company name, plan, amount, date), as long as tax law asks for them.</li></ul>
<h2>Delete only your own login</h2>
<p>Ask an owner of your company. An owner switches your login off in Settings, under "People and rights". To have your name and email removed as well, write to {HELP}.</p>
<h2>You cannot sign in</h2>
<p>Use "Forgot password", or write to {HELP} from the email address of the owner's account.</p>"""
out = Path(sys.argv[1])
if PRIVACY_ON: (out / 'privacy.html').write_text(page('Privacy', 'Last changed on 31 December 2026', 'What Auxora CRM stores, what it is used for, and how it is deleted.', PRIVACY), encoding='utf-8')
(out / 'delete-account.html').write_text(page('Delete an account', 'What happens to your data, step by step', 'How to delete an Auxora CRM account and what happens to the data.', DELETE), encoding='utf-8')

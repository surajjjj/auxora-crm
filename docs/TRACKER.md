# Auxora CRM tracker

Honest state of every part of the spec. **Done** = built, connected and tested with made-up data. **Part** = the named pieces work. **Not started** = nothing exists, and no screen pretends it does. Updated 30 Dec 2026, version 0.1.0.

| Spec part | State | What works / what is missing |
|---|---|---|
| Base: tenants, login, sessions | Done | Sign-up, 14-day trial, email-code 2-step, forgot password, sessions, throttling |
| Account deletion | Done | Owner deletes the account with the password, 30 days to take it back, then cron erases it. Privacy page: Suraj writes the text, a draft is in landing/pages.py |
| Roles and rights | Done | Rights per module and action, own/team/all records, own rights per person. Missing: field-level rights, territories |
| Ready setups for 20 trades | Done | Own words, stages, fields and next steps, chosen at sign-up. A company then sees only its own trade; more are opened on the server with `bin/kind.php`. Or by Auxora in Settings, Clients. Trade labels are English only |
| 3A Dashboard | Part | One home page with parts that can be switched and ordered. Missing: several dashboards |
| 3B Leads | Part | Web forms, scoring with reasons, sharing out, duplicates, import/export, convert. Missing: Facebook, Google and LinkedIn lead ads, enrichment, nurture mails |
| 3C Contacts | Done | Timeline, notes, files, tags, own fields, reporting lines, consent ticks |
| 3D Companies | Done | Parent and child companies, health with reasons, history of the deals and contacts under it |
| 3E Deals | Part | Several pipelines, board with drag and drop, chance, risk reasons, competitor, lost reasons. Missing: approval |
| 3F Sales management | Part | Targets, teams, performance, weighted forecast. Missing: territories, commission, incentives (money rules needed) |
| 3G Activities | Part | Tasks, calls, meetings, reminders, calendar, repeats, outcome. Missing: dependencies |
| 3H Communication hub | Not started | Buttons open the phone, mail or WhatsApp of the device, nothing more |
| 3I Marketing | Not started | |
| 3J Automation studio | Not started | |
| 3K–L AI and agents | Not started | Will use the client's own Claude key, off by default |
| 4 Quotations, tickets, contracts, portal … | Not started | |
| 5 BI | Part | Fixed reports page. Missing: report builder, scheduled reports, PDF |
| 6 No-code builder | Part | Own fields, saved views, web forms. Missing: own modules, layouts, rules |
| 7 Administration | Part | People, teams, roles, log, sessions. Missing: SSO, SCIM, IP limits, branches, departments |
| 8 Languages | Part | English, Hindi, Marathi complete. 17 more needed before release: the release build refuses without them |
| 9 Integrations | Not started | |
| 10 Security | Part | Tenant wall, password hashing, encrypted secrets, strict page policy, daily encrypted backup and tested restore. Missing: malware scan, outside penetration test |
| 11 Customer portal | Not started | |
| 12 Search | Part | Quick search over 5 modules, filters, saved views. Missing: inside documents, AI search |
| 13 Android, iPhone, Windows, macOS | Not started | Web app fits phones. Android is next |
| 16 Plans and payment | Part | Trial, plans with limits and parts, days left carried over, reminder mails, read-only after the end, clients page, all of Control's calls. Paying online works through apps.auxorasystems.com once Razorpay is set in Control. Not tried with real money |
| 17 White label | Part | Logo, colour, corners. Missing: own domain, reseller |
| Clickable demo, film, landing page | Part | Demo of 21 made-up companies runs in the browser (`demo/`). 58 second film, silent, Hinglish captions. Landing page in English (`landing/`). Missing: voice, other languages |
| Live server | Part | crm.auxorasystems.com: DNS, SSL, database and cron are ready, files wait for the upload |
| Apps page, Control, licence, Market | Done | Connected to Control; page on apps.auxorasystems.com; on sale on Auxora Market since 30 Dec 2026. Not tried with a real purchase or a real licence key |

## Tests
`node tests/api.mjs sqlite` and `… mysql`: 161 of 161 each (tenant isolation, rights, money sums, trial end, backup and restore included). `node tests/ui.mjs <base>`: 45 of 45, computer and phone size, Chromium. `node tests/demo.mjs <base>`: 168 of 168, every trade. `node tests/landing.mjs <base> <out>`: four widths, no errors, no sideways scroll.
**Not tested:** a live server, a real mail account, Safari and Firefox, a real phone, many users at once, translations read by a second person.

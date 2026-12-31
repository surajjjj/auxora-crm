# Auxora CRM API (version 0.1.0)

For the web app and the phone app. Everything here was run against the code; examples are from the demo data.

## Calling
`POST /api/<name>` with a JSON body. Answer is always JSON: `{"ok":true, …}` or `{"ok":false,"error":"text in the person's language","field":"email"}`.

| Header | Use |
|---|---|
| `X-CRM: 1` | needed on every POST; without it the answer is 404 |
| `X-CRM-App: android` | send it on login calls: the answer then holds `token` (60 days) instead of a cookie |
| `Authorization: Bearer <token>` | every call after login. Keep the token in the Android Keystore |
| `X-TZ: Asia/Kolkata` | "today", "this month" and repeats follow this zone |
| `X-LANG: hi` | language of texts before login; after login the person's own choice is used |

Status: 200 ok · 401 not signed in (go to login) · 402 plan is over: reading only · 403 login switched off or no right · 404 not there or not visible to this person · 409 somebody else changed the record · 422/400 wrong input, `field` says which · 429 too many tries · 500 nothing was changed.

Times are UTC `YYYY-MM-DD HH:MM:SS`, both ways. Dates (`close_date`, `birthday`) are plain `YYYY-MM-DD`. Money is a plain number in the organisation's currency (`org.currency`).
Texts such as field labels, list choices and notice texts arrive as English phrases: they are the keys of `words`.

## Login
| Call | Send | Answer |
|---|---|---|
| `login` | `email, password` | `step:"in", token` or `step:"code", ticket` |
| `login_code` | `ticket, code` | `step:"in", token` |
| `forgot` | `email` | `ticket` (same answer when the email is unknown) |
| `reset` | `ticket, code, password` | |
| `signup` | `org, name, email, password, phone?, lang?, industry?` (a key of `me.industries`, default `other`) (zone from `X-TZ`) | as `login` |
| `signup_code` | `ticket, code` | as `login_code` |
| `logout` | | ends this session |

Codes: 6 digits, 10 minutes, 5 tries. Passwords: 10 characters or more with a letter and a number.

## Public demo server (phone app)
Live address `https://crm.auxorasystems.com`. `me` without a login holds `demos` `{key: name}`: the business types with a demo database. For each, the base address is `https://crm.auxorasystems.com/demo/<key>` and every call is `<base>/api/<name>` as usual, on its own made-up data.
- `demo_login {role: "owner"|"manager"|"sales"|"viewer"}` with `X-CRM-App: android` answers like `login`: `step:"in"`, `token`. No email or password.
- `me.demo` is true there. Records can be added and changed; files, import, people, mail and passwords are switched off (403). 300 writes in 15 minutes for each internet address, then 429.
- Everything is made new every night about 1:30 India time. Old tokens then answer 401: call `demo_login` again and throw the local copy away.

## First calls after login
`me` → `me` (id, name, role, owner, two_step, prefs), `org` (name, currency, tz, `open`, `trial`, `ends`, brand), `modules`, `areas`, `lists`, `pipelines` with `stages`, `users`, `views`, `unread`, `langs`, `lang`, `version`. Without a login `me` is null.

`modules.<name>` = `{one, many, add, sort, fields:[{k,label,type,…}], acts:["see","add","edit","delete","download"]}`. **Build forms and lists from `fields`**, so own fields (`x_…`) appear by themselves. A module or act that is missing is not allowed for this person: hide it.
Field types: `text long email phone url int money date datetime select tags bool user ref`. Extras: `req`, `max`, `ro` (read only), `show` (in the list by default), `list` (choices in `lists`), `opts` (own choices), `ref` (module it points to), `default`.

`words {lang}` → `words: {English phrase: translation}`. Keep a copy on the phone; `{marks}` are filled by the app.

### Kinds of business
Each organisation has one of 21 setups (20 trades and `other`). Nothing about a trade is fixed in a client: take everything from `me`.
- `me.industries` `{key: name}` holds only the setups this company may use, normally just its own (before login: those offered at sign-up). Auxora opens others on the server with `php bin/kind.php <login email> <keys|all>`; the client cannot. With one entry, show no picker; `me.org.industry` the key in use; `me.org.steps` usual next steps, to offer while planning an activity.
- `me.org.companies` false = customers are people: the `companies` module is then missing in `me.modules`, and company fields are missing in the others. A deal then shows its contact.
- Module names (`Admission`, `Admissions`), stages and choices already carry the trade's words in `modules`, `pipelines`, `lists`. In Hindi and Marathi the module words stay the general ones; trade labels, stages and steps are English only so far.
- The trade's own fields are named `x_i_<slug>`, listed in `me.modules.<module>.fields`, and saved like any other field.
- `settings_save {part:"industry", data:{industry:"health"}}` changes the setup, only to one in `me.industries`, else refused (old records stay), `data:{companies:1}` switches companies on. Read `me` again afterwards.

## Records: leads, contacts, companies, deals, activities
| Call | Send | Answer |
|---|---|---|
| `list` | `module, q?, filters?, sort?, dir?, page?, per? (≤200), bin?` | `rows, total, page, per`, `sum` for leads and deals |
| `get` | `module, id, bin?` | `row`, `rel` (contacts, deals, children, files). Leads: `row.why` = score reasons. Companies: `row.health` |
| `save` | `module, id?, data, rev?, force?` | `id, row, rel`, or `dup:[…]` when the email or phone is already there: nothing saved, ask, then send again with `force:1` |
| `delete` / `restore` | `module, ids` | `done`; delete moves to the bin |
| `bulk` | `module, ids, set:{owner_id,status,source,kind,priority,industry}, tags?` | `done` |
| `timeline` | `module, id` | `open` activities, `past`: items with `t` = note, file, log, move, done |
| `search` | `q` | `found:[{module,id,name,sub}]` |
| `pick` | `module, q, company_id?` | up to 12 `{id,name}` |

In `save` send only the fields that changed, plus the `rev` you read. On 409 read again and show the new version.
Rows carry `names:{company_id:"…"}` for ids, `next` (next open activity), and for deals `days` in stage and `risk` (list of reasons).

Filter: `{f:"status", op:"is", v:["new","working"]}`. `op`: `is not has more less from to empty filled when`. With `when`, `v` is one of `overdue today tomorrow next7 last7 last30 month lastmonth nextmonth`. For the owner field `v:"me"` works.

## Phone app: repeats and changes
- **`X-Request-Id: <uuid>`** on `save`, `note_save`, `activity_done`, `deal_move`, `delete`, `restore`, `bulk`, `lead_convert`, `file_add` (16 to 64 letters, digits, `-`). The same key from the same person for the same call runs once: a repeat gets the first answer plus `again: 1`, for 30 days, also when both copies arrive together. Errors (4xx, 5xx) and `dup` answers are not remembered, so the same key may be sent again, with `force:1` too.
- **`changes {since?, per? (≤500, default 200)}`** → `{rows:{companies,contacts,leads,deals,activities}, gone:{module:[ids]}, cursor, more, reset}`. Rows look like those of `list`. Modules the person may not see are missing. Send no `since` the first time; repeat with the new `cursor` while `more` is true; keep the last one.
  - `gone` = deleted or no longer visible. `reset: 1` = role, rights or team changed: throw the local copy away, this answer already starts the full read again.
  - The last minute is sent again on the next call, so write rows by `id`, never append.
  - `next`, `names` and `risk` inside a row come from other records and are only as fresh as the row. Work them out from the local copy, or read `get`.
  - Allowed when the plan has ended.

## Actions
| Call | Send | Notes |
|---|---|---|
| `lead_convert` | `id, company_id?, contact_id?, deal?:{name,value,pipeline_id,close_date}` | answer `contact_id, company_id, deal_id`; notes, files and activities move along |
| `board` | `pipeline_id?, q?, filters?` | per stage `deals` (≤100), `n, value, weighted` |
| `deal_move` | `id, stage_id, value?, lost_reason?, competitor?` | a lost stage needs `lost_reason`; a won stage needs a value |
| `activity_done` | `id, outcome?` or `id, undo:1` | a repeating one plans the next: `next` = its id |
| `calendar` | `from, to, owner_id?` | activities with a time in between |
| `note_save` | `module, record_id, body, id?, pinned?` | |
| `note_delete`, `file_delete` | `id, module, record_id` | |
| `file_add` | multipart: `file, module, record_id` | ≤20 MB |
| `dashboard` | `range` = `week month quarter year`, `pipeline_id?` | tiles, desk (today), fresh, sources, stream, months, risky, people |
| `reports` | `range` | funnel, closed, reasons, rivals, by_source, cycle, people |

Downloads are `GET` with the same `Authorization` header: `/api/file?id=`, `/api/export?module=&type=xlsx|csv`, `/api/sample?module=`, `/api/export_all`, `/api/log`.

## My login
`prefs {set:{theme,…}, lang?}` · `profile {name, phone, job}` · `password {old, password}` · `two_step {on, old}` → `ticket`, then `{on, ticket, code}` · `sessions` · `session_end {id}` or `{all:1}` · `notices {read?:1}` → rows `{text, vars, link, at, read_at}`; `link` is `module/id` · `view_save {module,name,conf,shared?}` · `view_delete {id}`.

## Administration (area `people`, `settings` or `log` needed)
`people`, `user_save`, `role_save`, `role_delete`, `team_save`, `targets`, `settings`, `settings_save {part, data}`, `logo`, `pipeline_save`, `pipeline_delete`, `field_save`, `field_delete`, `translations`, `form_save`, `log`, `import_read` (upload) then `import_run`. Read the function `c_<name>` in `app/admin.php` or `app/io.php` for the exact input.

## Rent (only on Auxora's own server)
`prices` (open to all): plans, trial days, pay page. `welcome` {key, password, industry}: a client made in Control chooses a password. `account` (owner): plan, last day, payments, pay page; with `plan_id` it changes the plan during the trial. `account_delete` {password}: owner only, deletes the whole company account 30 days later (answer `delete_on`, a day); `account_keep` {} takes it back; a payment takes it back too. Both work after the plan has ended. `me.org.delete_on` is that day for everybody, or empty. Not in a demo (403). Public pages for the stores: `/privacy` and `/delete-account`. `clients`, `client_kinds` {id, kinds}: Auxora's own owner only. Code 402 = the plan has ended or does not include this. Auxora Control talks to `/auxora-connect.php` with signed calls, not to this API.

## Licence (only in a bought copy)
`licence`, `save_licence` {key}, `delete_licence`: owner only. `valid` says if the copy may write.

## Not there yet
Push messages, a "changes since" call for offline use, writing the same request twice safely (idempotency key), public API keys and webhooks. The Android work needs the first three: add them to the server together with the app.

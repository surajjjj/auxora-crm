# Auxora CRM, source code

Leads, contacts, companies, deals, activities, reports, web forms, rights per person, 21 business types, English, Hindi and Marathi.

Start with `documentation/index.html`. In short: PHP 8.1 or newer, put the web root on `public/`, open the address, make the owner login, enter your licence key in Settings, Licence.

- `app/` server code (PHP, PDO, no framework), `ui/` screens (React), `lang/` words, `public/` web root, `storage/` your data
- Build the screens again: `cd build && npm install`, then `python3 build/build.py`
- `documentation/API.md`: every call, for your own app or tools

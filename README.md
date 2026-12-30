# Auxora CRM
PHP 8.1+ (PDO, MySQL/MariaDB or SQLite) and React. State of the work: `docs/TRACKER.md`. API: `docs/API.md`.

    cd build && npm i && cd ..        # esbuild, react, fonts, playwright-core
    python3 build/build.py            # screens + phrase list; --release refuses incomplete languages
    php bin/demo.php                  # made-up company in an empty storage folder (CRM_STORAGE=/path)
    php -S 127.0.0.1:8200 -t public public/index.php
    sh tests/all.sh                   # API tests on SQLite and MySQL

Web root is `public/`. `storage/` holds config.php, app.key, files, backups: never overwrite it on a live server.
`cron.php` runs every hour: trial mails, daily encrypted backup. `bin/restore.php` brings a backup back.
A new language: translate `lang/en.json` in order, then `python3 build/words.py <list> <code>`.

## Demo and landing page

    php bin/demo.php health            # made-up company of one trade (keys in app/industries.php)
    sh demo/build.sh /tmp/demo         # clickable demo of all trades as plain files
    sh landing/build.sh /tmp/landing <demo address> <film.mp4>

## Which trades a client gets

    php bin/kind.php                              # all companies and what they may use
    php bin/kind.php <login email> health         # only this trade
    php bin/kind.php <login email> health,retail  # these two, the owner chooses
    php bin/kind.php <login email> all

`'kinds' => ['health']` in config.php limits a whole installation, sign-up included.

# NERP Stocklog

Stock, sales, crafting and stocktake website for the doctor's office of a RedM server (1894).
Plain PHP 8.3 (no framework), MySQL 8 via PDO.

## Folder structure

```
nerp-stocklog/
├── config/
│   ├── config.example.php   # template, committed
│   └── config.php           # your real settings, NOT committed (.gitignore)
├── database/
│   ├── schema.sql           # tables and views
│   ├── seed.sql             # ranks, categories, products, recipes
│   ├── medical_chief.example.sql
│   └── medical_chief.sql    # your copy with name + hash, NOT committed
├── public/                  # the ONLY folder the web server serves
│   ├── css/
│   └── js/
└── src/                     # PHP logic, not reachable from the browser
```

Only `public/` is reachable from the browser, so `config/`, `database/` and `src/`
(passwords, SQL, logic) can never be opened by URL.

## Local setup (MAMP)

1. MAMP → Preferences → Web Server → set the Document Root to the `public/` folder of this project.
2. Create a database `nerp_stocklog` (utf8mb4_unicode_ci) in phpMyAdmin.
3. Import, in this order: `database/schema.sql`, `database/seed.sql`, then your own
   `database/medical_chief.sql` (see the instructions inside `medical_chief.example.sql`).
4. Copy `config/config.example.php` to `config/config.php` and check the database settings
   (MAMP default: port 8889, user `root`, password `root`).

## Times

All times are stored in UTC. The site shows each time in the viewer's own time zone
and in Eastern Time (America/New_York, EST/EDT), the time players use to make appointments.

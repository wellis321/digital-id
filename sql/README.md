# Database

`tables.sql` is the one definition of Digital ID's tables. Set up or complete a database named in `.env` with:

```bash
php scripts/setup-db.php
```

It creates what is missing, adds the roles, and drops nothing. The demonstration rebuilds itself from the same file (`scripts/demo-reset.php`).

The other files in this folder are older, one-off changes kept for reference. Do not run them.

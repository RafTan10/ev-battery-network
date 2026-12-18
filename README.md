# EV Battery Buying and Charging Network

BRAC University · CSE370 Database Systems · Dhaka

Feature 3 lists verified shops in Dhaka. Select a shop or its building marker to highlight both. Use my location requests browser permission. Pick on map lets you set a point without sharing your device location. Clear returns to the Dhaka overview.

Use the search bar and filters (#4) to narrow the list and markers by shop name, area, available service, type and in-stock battery model. Register a customer or log in by phone (#1). Open Dashboard to see the tools for your role. Shop operators can edit their own profile and hours (#12) and manage battery inventory (#15). Public shop details (#5) are reserved for the next developer.

Read [the shared contracts](docs/contracts.md) before branching.

## Set up a second computer

Open PowerShell in your projects directory. After cloning, run all commands from the folder that contains this README. Each developer keeps a separate local database and a separate `config/local.php`. Git transfers neither of these.

### 1. Get the website

Clone once the team has shared the files in the private repository. Skip this step if you already have the website folder.

```powershell
git clone https://github.com/RafTan10/ev-battery-network.git
Set-Location ev-battery-network
code .
```

### 2. Check the tools

Use PHP 8 with MySQLi and mbstring, [MySQL Community Server 8.4](https://dev.mysql.com/downloads/mysql/8.4.html?os=3) with the MySQL command-line client, and Git. The tested versions were PHP 8.3.37 and MySQL Community Server 8.4.13. No package manager or frontend build is required.

```powershell
php -v
php --ri mysqli
php --ri mbstring
mysql --version
mysql -h 127.0.0.1 -P 3306 -u root -p -e "SELECT VERSION(), @@version_comment;"
```

If a command is missing, add the folders containing `php.exe` and the MySQL Server `bin` tools to the current terminal's PATH. Adjust the paths to your installation.

```powershell
$env:Path = "D:\XAMPP\php;C:\Program Files\MySQL\MySQL Server 8.4\bin;$env:Path"
```

If MySQLi is unavailable, run `php --ini`, enable `extension=mysqli` in the loaded `php.ini` and check again. XAMPP's PHP can be used independently. Its database may be MariaDB. The server query above should identify MySQL. Use your actual MySQL port in every command and in your local config.

### 3. Import once into a new database

Start your local MySQL Server. Use a local administrator for setup only. Run each command separately and stop on the first error. If the database already exists, choose a fresh name throughout these steps. Never import over existing work.

```powershell
mysql -h 127.0.0.1 -P 3306 -u root -p -e "CREATE DATABASE ev_battery_network CHARACTER SET utf8mb4;"
mysql -h 127.0.0.1 -P 3306 -u root -p ev_battery_network -e "source database/schema.sql"
mysql -h 127.0.0.1 -P 3306 -u root -p ev_battery_network -e "source database/seed.sql"
```

Use a local MySQL login with access to this database. If you need a new one, open `mysql -h 127.0.0.1 -P 3306 -u root -p` and run the following SQL once. Save the generated password privately.

```sql
CREATE USER 'ev_app'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD;
GRANT SELECT, INSERT, UPDATE, DELETE ON ev_battery_network.* TO 'ev_app'@'127.0.0.1';
EXIT
```

### 4. Configure and test

```powershell
if (-not (Test-Path -LiteralPath config/local.php)) {
    Copy-Item -LiteralPath config/example.php -Destination config/local.php
}
code config/local.php
```

Only copy the example on first setup. Edit the `db` section to match your database, port, username and password. In single-quoted PHP strings escape a literal apostrophe as `\'` and a backslash as `\\`. See the Maps section below for the browser settings.

```powershell
php scripts/check.php
```

A fresh import should print the actual server, database and `utf8mb4`, followed by 16 passes. Expect 25 tables, 9 views, 6 verified shops, 1 pending shop, 4 models, 14 stock rows with 48 units, and 21 service offers. Three offers are temporarily unavailable. The read-only checks compare against the initial data and may flag later edits. Do not reseed a working database to fix changed counts.

### 5. Enable local demo accounts if needed

On a fresh sample database, run `php scripts/setup-demo.php` once. It gives the disabled fictional admin and operators local phone numbers and random passwords. Save the output privately outside the website. Each line contains the user ID, phone, password and seed label. Repeating the command skips accounts already enabled. The database stores password hashes.

- ID 1 opens the admin dashboard. Shop approval belongs to a separate feature.
- ID 11 manages official shop 101. ID 12 manages local shop 102. ID 17 manages pending shop 107 and cannot edit inventory.
- Register a new customer in the browser. Use a local 11-digit phone number beginning with 01 or its +880 equivalent and a password of at least eight characters (maximum 72 bytes).

### 6. Start the site

```powershell
php -S 127.0.0.1:8888 -t public
```

Open [the local site](http://127.0.0.1:8888/). Check the About dialog, resize the browser and verify that the map appears above the results on mobile. Press Ctrl+C in this terminal to stop PHP. Only `public/` belongs under the web server. PHP needs write access to the ignored `var/sessions/` directory. It creates that directory on first use.

## Where code goes

| Path | Responsibility |
| --- | --- |
| `public/index.php`, `public/shops.php` | Directory UI and filtered shop JSON |
| `public/register.php`, `login.php`, `logout.php`, `dashboard.php` | Account forms and role dashboards |
| `public/profile.php`, `inventory.php` | Shop operator forms |
| `app/auth.php`, `app/profile.php` | Session, CSRF and access helpers, profile and hours validation |
| `public/assets/css/`, `js/`, `images/` | Shared styles, vanilla JavaScript and original static illustrations |
| `app/includes/` | Shared PHP header, navigation, About dialog and footer |
| `app/config.php`, `config/example.php` | Read settings from your ignored `config/local.php` |
| `app/db.php` | Call `db()` for one strict MySQLi connection per request |
| `app/queries/` | Handwritten prepared SQL in PHP. Includes account, directory, shop profile and inventory queries |
| `database/schema.sql`, `database/seed.sql` | Original schema and one-time fictional data |
| `scripts/check.php` | CLI connectivity and seed checks |
| `docs/contracts.md` | Agreed URLs, data fields, sessions, branch ownership and test cases |

Use `require_once` with `__DIR__` for shared PHP files. Bind request values with MySQLi prepared statements. Keep credentials, SQL errors and internal paths out of browser responses.

## Schema and Maps

`database/schema.sql` is a byte-for-byte copy of `schema.sql` from the earlier `370 project ( EV battery service shop)` folder. Its opening comment mentions MariaDB. It imported unchanged on MySQL 8.4.13. The diagram's “User” maps to `user_account`. The SQL uses separate role tables, a single `shop` table with subtype views, and a generated battery origin label. Consult the team before any future schema change.

Original SQL SHA-256 is `4EF64F450E5D3D849A9D6324D1099C3E2C17FF5C500494649F190CABBCADD088`.

To enable Google Maps for #3 and #12, set `maps.browser_key` and, if needed for markers, `maps.map_id` in `config/local.php`. Read them with `projectConfig()['maps']`. Pass only browser settings to the map code. Browser keys are visible to visitors. Follow [Google's setup guidance](https://developers.google.com/maps/documentation/javascript/get-api-key) and restrict a standard key to Maps JavaScript API and the website referrer `http://127.0.0.1:8888/*`. When the map ID is empty the site uses DEMO_MAP_ID for local testing. Without a key or if Maps fails, the page labels the illustration and accepts manual coordinates. Its building positions are approximate. All distances come from MySQL using the stored coordinates.

## Check nearby shops

Open [the shops endpoint](http://127.0.0.1:8888/shops.php) with the seed loaded. Expect IDs 101–106 with null distances. [Try Dhanmondi](http://127.0.0.1:8888/shops.php?lat=23.7465&lng=90.3763) to see shop 105 first at zero kilometres. A missing or invalid coordinate should return HTTP 400. MySQL ST_Distance_Sphere takes longitude first and returns metres. The query divides by 1000 before sorting. ID breaks distance ties.

With a working key, deny geolocation and choose Pick on map. Click a point and check that the list reorders. Select a row, then a different marker. Check the highlight in both directions. Without a key, use Enter coordinates to run the same distance check. The GET request includes the selected coordinates, which may appear in local server logs.

## Test the four connected features

Use a separate copy of the sample database for changes. Never import a fresh seed into a working database.

1. Register and log in. Check for the customer dashboard and denied access to `/profile.php`. Log out, then confirm that the dashboard redirects to login.
2. On the map, combine Mirpur, Charging, Official and model 201. Only shop 101 should remain. Select Local and expect no results. Reset and check that the list and markers return together.
3. Sign in as operator 12. Edit the shop hours, leave a day blank for closed and reload. Overlapping hours must fail. The shop type and represented brand are controlled at admin approval.
4. In inventory, change model 201 from zero to a positive quantity. Repeat the Local search above. Shop 102 should appear. Restore zero and check that it disappears. Operator 11 should see only models belonging to the shop's brand.

## Before sharing the baseline

- Use only this website directory as the repository root. Keep submissions, local MySQL files and personal plans outside it.
- If the folder has no Git repository and the remote is empty, the team lead can initialize it with `git init -b main`. For an existing remote with history, start from its clone.
- Review `git status --short` and `git check-ignore -v config/local.php PROJECT_CONTEXT.md`. Stage only the intended code, examples, SQL and documentation.
- Check `git ls-files -ci --exclude-standard`, `git diff --cached --name-only` and `git diff --cached`. Exclude secrets, logs, dumps and private notes. Record contributions and required course disclosures.
- Run the PHP lint command below and `php scripts/check.php` on clean sample data. Both developers should start their first branch from the same reviewed baseline.

```powershell
Get-ChildItem app,config,public,scripts -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

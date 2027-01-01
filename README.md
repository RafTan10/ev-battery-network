# EV Battery Buying and Charging Network

BRAC University · CSE370 Database Systems · Dhaka

Feature 3 lists verified shops in Dhaka. Select a shop or its building marker to highlight both. Use my location requests browser permission. Pick on map lets you set a point without sharing your device location. Clear returns to the Dhaka overview.

Use the search bar and filters (#4) to narrow the list and markers by shop name, area, available service, type and in-stock battery model. Register a customer or log in by phone (#1). Open Dashboard to see the tools for your role. Shop operators can edit their own profile and hours (#12) and manage battery inventory (#15). Each list row has a View details link to the public shop page (#5). Verified operators can also manage employees (#13), services and rates (#14), walk-in charging (#18) and walk-in servicing and repair jobs (#19) from the dashboard. They also get a low-stock alert (#30) and can record battery swaps (#21). Local shops can add their own unbranded battery models (#16). The admin approves pending shops and links official shops to a brand (#23), and sets the network-wide swap charge (#25). The admin also manages brands, bike models, the official battery catalog and which bikes each battery fits (#24). Customers add their bikes (#2), and anyone can browse batteries by brand, model, specs and origin, or by what fits their bike (#6). Customers order batteries from a shop page for pickup or delivery with a dummy cash, bKash or Nagad payment (#7) and track them (#9). Operators record counter sales (#17) and move online orders to ready, out for delivery, collected or delivered (#20). Stock goes down automatically when a sale completes (#27), and each sold battery shows its warranty end date (#29). A stranded customer can send an emergency request for a battery delivery or a mechanic, sharing their location or dropping a pin on the map (#8). It goes to the three nearest suitable shops within 20 km (#28), and the first shop to accept handles it (#20). Customers book servicing or repair appointments within a shop's opening hours, and the shop starts or cancels them on its jobs page (#10). Customers see all their orders, bookings, emergency requests and payments on one history page (#11). Operators get sales, payment and service reports for any date range (#22), and the admin gets the same across the whole network, with per-shop and busiest-area figures (#26).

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
- ID 14 manages local shop 104. ID 13 manages official shop 103, whose charging starts unavailable.
- Register a new customer in the browser. Use a local 11-digit phone number beginning with 01 or its +880 equivalent and a password of at least eight characters (maximum 72 bytes).

### 6. Add sample bike models for repair jobs if needed

The seed has no bike models, so the repair form (#19) has nothing to choose from. On your local development database, run the optional fixture once. It adds four fictional models under the two seeded brands. Running it again adds nothing. The 16 seed checks still pass afterwards.

```powershell
php scripts/dev-bike-models.php           # shows the target database and does nothing
php scripts/dev-bike-models.php --apply
```

### 7. Start the site

```powershell
php -S 127.0.0.1:8888 -t public
```

Open [the local site](http://127.0.0.1:8888/). Check the About dialog, resize the browser and verify that the map appears above the results on mobile. Press Ctrl+C in this terminal to stop PHP. Only `public/` belongs under the web server. PHP needs write access to the ignored `var/sessions/` directory. It creates that directory on first use.

## Where code goes

| Path | Responsibility |
| --- | --- |
| `public/index.php`, `public/shops.php` | Directory UI and filtered shop JSON |
| `public/register.php`, `login.php`, `logout.php`, `dashboard.php` | Account forms and role dashboards |
| `public/shop.php` | Public details for one verified shop (#5) |
| `public/profile.php`, `inventory.php` | Shop operator forms |
| `public/employees.php`, `services.php`, `charging.php`, `jobs.php` | Operator staff, services, walk-in charging and repair jobs (#13, #14, #18, #19) |
| `public/swaps.php`, `local-batteries.php` | Battery swaps and local battery models (#21, #16) |
| `public/admin-shops.php`, `swap-rates.php` | Admin shop approval and swap charge (#23, #25) |
| `public/admin-catalog.php`, `admin-batteries.php` | Admin brands, bike models, battery catalog and fits (#24) |
| `public/bikes.php`, `batteries.php` | Customer bikes (#2) and the public battery browser (#6) |
| `public/order.php`, `orders.php` | Customer ordering and order tracking (#7, #9) |
| `public/shop-orders.php`, `counter-sale.php` | Operator order steps and counter sales (#20, #17) |
| `app/includes/order-summary.php` | Shared order lines, warranty dates, totals and tracking steps |
| `public/emergency.php`, `shop-emergencies.php` | Customer emergency requests and the operator's emergency queue (#8, #28, #20) |
| `public/bookings.php` | Customer service bookings (#10); the shop starts or cancels them on `jobs.php` |
| `public/history.php` | Customer order, service and payment history (#11) |
| `public/shop-reports.php`, `admin-reports.php` | Shop reports (#22) and platform reports (#26), with `app/includes/report-range.php` for the date range |
| `public/assets/js/emergency-map.js` | Location for a request: browser location, a Google Maps pin, or typed coordinates |
| `app/includes/low-stock-alert.php` | Low-stock alert panel on the operator dashboard and inventory page (#30) |
| `app/auth.php`, `app/profile.php` | Session, CSRF and access helpers, profile and hours validation |
| `app/operator-tools.php` | Dhaka time, BDT formatting, input checks, one-time form tokens and the verified-shop lock used by #5 and the operator pages |
| `public/assets/css/`, `js/`, `images/` | Shared styles, vanilla JavaScript and original static illustrations |
| `app/includes/` | Shared PHP header, navigation, About dialog and footer |
| `app/config.php`, `config/example.php` | Read settings from your ignored `config/local.php` |
| `app/db.php` | Call `db()` for one strict MySQLi connection per request |
| `app/queries/` | Handwritten prepared SQL in PHP. Includes account, directory, shop profile, inventory, shop details, employee, service, charging, repair job, swap, swap charge, shop approval, local model, low-stock, catalog, bike, battery browsing, order, emergency, booking, history and report queries |
| `database/schema.sql`, `database/seed.sql` | Original schema and one-time fictional data |
| `scripts/check.php` | CLI connectivity and seed checks |
| `scripts/dev-bike-models.php` | Optional, repeatable fictional bike models for local repair tests |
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

## Test the operator services

Use a disposable copy of the sample database with the demo accounts enabled and the bike model fixture applied.

1. **#5** Open a shop from the list with View details. `/shop.php?id=104` shows five services, BDT 350.00 per swap and three stock rows with 9 units of Local-48-18. Shop 101 shows 8 units of RV-48-20 and RV-60-30 as out of stock. `/shop.php`, `?id=abc` and `?id=0` give 400. `?id=107` and `?id=999` give the same 404 page.
2. **#13** As operator 14, add employee 7001 with phone `+880 1711-000101`. It is stored as `01711000101`. Adding 7001 again, also as operator 11, says the ID is in use. Edit the name, open Remove and press Cancel, then remove it with Remove employee. Operator 11 gets 404 for `/employees.php?edit=7001`.
3. **#14** As operator 11, change the Charging rate and check `/shop.php?id=101`. Mark Charging unavailable. Shop 101 leaves the map's Charging filter but still lists charging as temporarily unavailable. Mark it available to restore the result. Shop 104 does not change. Swap rows have no rate field.
4. **#18** As operator 11, start charging for a fictional plate, try to start the same plate again, then finish it. The completed row shows duration, the applied BDT 65.00 hourly rate and the total that MySQL calculated. Operator 13 cannot start charging because shop 103's offer is unavailable.
5. **#19** As operator 11, open a repair for a Rivo Volt model. Only Rivo Volt models are listed, and a posted Nobin EV model is rejected. As operator 14, open repairs for both brands, reuse an existing plate, try Complete job with a blank cost, then complete it with a cost.
6. Operator 17's pending shop sees a verification message on all four pages. Guests are sent to login. Customers and the admin get 403.

## Test the admin, swap and local battery features

Use the same disposable database with the demo accounts enabled.

1. **#30** Operator 14's dashboard and inventory page list NB-60-24 as out of stock and RV-48-20 with 2 left. Raise RV-48-20 to 5 and it leaves the list. Operator 13 sees no alert.
2. **#25** As the admin (ID 1), open Swap charge. A negative fee, a past start time or a time that already has a fee is refused. A future fee shows as Scheduled. A fee with a blank start time is in force at once and appears on `/shop.php?id=104`.
3. **#21** As operator 14, record a swap. It shows the fee in force and today's total. A second click on the same form changes nothing. Operator 11's shop does not offer swaps and cannot record one. Mark swap unavailable under Services and recording is refused.
4. **#16** As operator 14, add a local model with optional first stock. The same model number again is refused, ignoring case. Operator 11's official shop is refused. Operator 12 can then stock the new model from its inventory page.
5. **#23** As the admin, open Verify shops. Official without a brand is refused. Approve West Gate Cells (107) as Official for Nobin EV. It appears on the map, `/shop.php?id=107` opens, and operator 17's inventory offers only NB-60-24. Approving it again is refused.

## Test the catalog, bikes and battery browser

The seed has no fit data, so set it up through #24 first. Run `php scripts/dev-bike-models.php --apply` if there are no bike models.

1. **#24** As the admin, open Brands and bike models. Add a brand and a bike model. A duplicate name (any capitalisation) is refused. Deleting Rivo Volt is refused because it is in use; a new unused brand can be deleted. On Battery catalog, add an official battery, then tick the bike models it fits. A Rivo Volt battery lists only Rivo Volt bikes, and a forced Nobin EV fit is refused. Local-48-18 can fit any brand. Changing RV-48-20's price shows on `/shop.php?id=101`. Deleting a stocked battery is refused.
2. **#2** Register a customer and open My bikes. Add a bike; its fitting batteries are listed. The same plate again, or a plate another customer owns, is refused. A plate a shop recorded in a walk-in repair can be claimed only with the matching model. Removing a serviced bike keeps the shop's job and only unlinks it.
3. **#6** Open Batteries in the top menu as a guest. Filter by brand, Local, voltage, capacity, chemistry or model number. Each result links to the verified shops that have it in stock. Signed in as the customer, "Fits my bike" shows only batteries that fit that bike. Another customer's bike ID is ignored.

## Test sales and delivery

Payments are a dummy: cash, bKash and Nagad are labels only. A payment is saved as pending when ordering, settled when the battery is collected or delivered, and failed if the order is cancelled.

1. **#7** As a customer, open `/shop.php?id=101` and press Order batteries. Too many units, no battery, or delivery without an address are refused. Order 2 x RV-48-20 for home delivery with bKash. The total includes the shop's BDT 120.00 delivery fee, and shop stock does not change yet.
2. **#9** My orders shows the order with its steps. Another customer gets 404 for it. A pending order can be cancelled by the customer; once accepted it cannot.
3. **#20** As operator 11, open Battery orders, accept the order, mark it out for delivery, then delivered. Steps that do not fit (ready for a delivery order, delivered before dispatch, cancelling once out for delivery) are refused. Another shop gets 404.
4. **#27** Delivering lowers RV-48-20 at shop 101 from 8 to 6 and settles the payment. If stock is too low at that moment, the whole step is refused and nothing changes. A shop that sells its last unit disappears from the map's battery filter.
5. **#17** As operator 14, open Counter sale and sell 3 x Local-48-18. Stock drops at once and the payment is settled. Enter a customer's phone to add the sale to their orders; a phone with no customer account is refused.
6. **#29** After a sale completes, each line shows "Until <date>": the sale date plus the battery's warranty months (18 months for RV-48-20).

## Test emergency requests

With a Maps key in `config/local.php`, the request page shows a Google map to drop a pin. Without a key, use **Use my location** or type coordinates; everything else works the same.

1. **#8** As a customer, open Emergency help. Choose Battery delivery and RV-48-20, then share a location near Mirpur (for example latitude 23.808, longitude 90.366) and send. A request far from Dhaka (22.3569, 91.7832) is refused and nothing is saved.
2. **#28** The first request goes to Rivo Volt Mirpur, Green Spoke Battery Works and Lake Bend Charging, the three nearest shops with RV-48-20 in stock and delivery available. North Loop is skipped because its RV-48-20 stock is 0, and Rivo Volt Dhanmondi because its delivery is off. A mechanic visit for a Nobin EV bike goes only to shops offering Mechanic visit, and never to another brand's official shop.
3. **#20** As operator 11, open Emergency requests and accept. Operator 14 can no longer accept it. Mark it out for delivery, then delivered with a payment method. RV-48-20 stock at shop 101 drops by one, the linked sale shows in My orders with its warranty date, and the payment is settled.
4. Decline a request as every routed shop; the customer then sees **Send to more shops**, which asks the next nearest suitable shops. Customers can cancel only until a shop accepts.

## Test bookings, history and reports

1. **#10** As a customer with a bike under My bikes, open Book a service. Choose a shop, your bike, a time and the work needed. A past time, a time more than 60 days ahead, a Friday (the sample shops close on Friday) or a time outside the shop's hours is refused. An official shop refuses another brand's bike. You can cancel until the appointment time.
2. As that shop's operator, open Service jobs. The booking shows with the customer's phone. **Start job** turns it into an open job that you complete with a cost as usual; **Cancel booking** cancels it. After starting, the customer can no longer cancel.
3. **#11** As the customer, open My history: orders (including counter sales linked to your phone and emergency deliveries), bookings, emergency requests and payments, with paid and pending totals. Walk-in work recorded only by plate is not listed.
4. **#22** As an operator, open Reports. Choose Today, Last 7 days, Last 30 days, All time or your own dates. Settled payments, completed sales by channel, best sellers, order statuses and service charges cover only your shop. Walk-in repairs, charging and swaps record no payment, so they are totalled separately under Services.
5. **#26** As the admin, open Platform reports for the same figures across every verified shop, plus each shop's row, the busiest areas and emergency requests by status. With all time selected, each shop's settled payments match the `shop_revenue` view and the areas match `busiest_areas`.

## Before sharing the baseline

- Use only this website directory as the repository root. Keep submissions, local MySQL files and personal plans outside it.
- If the folder has no Git repository and the remote is empty, the team lead can initialize it with `git init -b main`. For an existing remote with history, start from its clone.
- Review `git status --short` and `git check-ignore -v config/local.php PROJECT_CONTEXT.md`. Stage only the intended code, examples, SQL and documentation.
- Check `git ls-files -ci --exclude-standard`, `git diff --cached --name-only` and `git diff --cached`. Exclude secrets, logs, dumps and private notes. Record contributions and required course disclosures.
- Run the PHP lint command below and `php scripts/check.php` on clean sample data. Both developers should start their first branch from the same reviewed baseline.

```powershell
Get-ChildItem app,config,public,scripts -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

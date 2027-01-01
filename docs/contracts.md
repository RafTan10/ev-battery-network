# Shared website contracts

The directory (#3 and #4), accounts (#1), operator profile (#12), inventory (#15), shop details (#5), employees (#13), services (#14), walk-in charging (#18) and walk-in repair jobs (#19) share the finalized SQL schema.

## Ownership

- Developer 1 maintains the map, accounts, filters, profile and inventory. The map and list share one verified-shop API.
- Developer 2 maintains #5, #13, #14, #18 and #19 in `public/shop.php`, `employees.php`, `services.php`, `charging.php`, `jobs.php`, the matching files in `app/queries/`, `app/operator-tools.php`, `shop.css`, `operator-services.css` and `operator-forms.js`.
- Pages can add their own stylesheets with `$pageStyles = ['/assets/css/<file>.css'];` before including the header.
- Coordinate shared layout and API changes before merging. Use `app/includes/header.php` and `footer.php` on HTML pages. Set `$pageTitle` and `$activePage` before including the header. Use `id="main"` on the main element for the skip link. Keep feature styles separate from `base.css`.

## URLs and navigation

All paths start at the `public/` web root. Guests can browse the map, register and log in. Signed-in users see Dashboard and a POST Log out form. About opens a dialog.

| Method and path | Data and result |
| --- | --- |
| `GET /` | The map and list use the same result set |
| `GET /shops.php` | Verified shops with optional coordinates and filters below |
| `GET /shop.php?id=101` | HTML for one verified shop (#5), open to everyone. A missing or malformed ID gives 400. Pending and unknown shops give the same 404 page |
| `GET /register.php` and `GET /login.php` | HTML forms available to guests |
| `POST /register.php` | Form fields `phone_number`, `password`, `password_confirm`, `csrf_token`. Success redirects to `/login.php` |
| `POST /login.php` | Form fields `phone_number`, `password`, `csrf_token`. Success redirects to `/` |
| `POST /logout.php` | Form field `csrf_token`. End the session and redirect to `/`. Use HTTP 405 for GET logout |
| `GET /dashboard.php` | Customer, shop operator or admin dashboard |
| `GET /profile.php`, `POST /profile.php` | Load or save the signed-in operator's shop and weekly hours |
| `GET /inventory.php`, `POST /inventory.php` | Load stock or save an eligible model for a verified operator shop |
| `GET /employees.php`, `POST /employees.php` | #13 staff list. `?edit=<id>` and `?remove=<id>` show the edit form and the removal confirmation |
| `GET /services.php`, `POST /services.php` | #14 catalog with this shop's offers, rates and availability |
| `GET /charging.php`, `POST /charging.php` | #18 start, list and finish walk-in charging sessions |
| `GET /jobs.php`, `POST /jobs.php` | #19 open, update and complete walk-in servicing and repair jobs |
| `GET /swaps.php`, `POST /swaps.php` | #21 record a walk-in battery swap and list recent swaps |
| `GET /local-batteries.php`, `POST /local-batteries.php` | #16 add an unbranded local battery model, local shops only |
| `GET /admin-shops.php`, `POST /admin-shops.php` | #23 admin approves a pending shop as Official (with brand) or Local |
| `GET /swap-rates.php`, `POST /swap-rates.php` | #25 admin adds a dated network swap fee |
| `GET /admin-catalog.php`, `POST /admin-catalog.php` | #24 admin adds, renames and deletes brands and bike models |
| `GET /admin-batteries.php?edit=<id>`, `POST /admin-batteries.php` | #24 admin adds and edits official batteries, sets fits for any battery, deletes unused ones |
| `GET /bikes.php`, `POST /bikes.php` | #2 a customer adds, claims and removes bikes |
| `GET /batteries.php` | #6 public battery browser. Optional `brand` (ID or `local`), `origin`, `q`, `voltage`, `capacity`, `chemistry` and, for a signed-in customer, `bike_id` |
| `GET /order.php?shop=<id>`, `POST /order.php?shop=<id>` | #7 customer places an online order at one verified shop |
| `GET /orders.php`, `GET /orders.php?id=<id>`, `POST /orders.php` | #9 customer order list, tracking detail and cancelling a pending order |
| `GET /shop-orders.php`, `GET /shop-orders.php?id=<id>`, `POST /shop-orders.php` | #20 operator order list, detail and status steps |
| `GET /counter-sale.php`, `POST /counter-sale.php` | #17 operator records a walk-in battery sale |
| `GET /emergency.php`, `POST /emergency.php` | #8 customer sends, reroutes or cancels an emergency request |
| `GET /shop-emergencies.php`, `POST /shop-emergencies.php` | #20 operator accepts, declines, dispatches and completes routed requests |
| `GET /bookings.php`, `GET /bookings.php?shop=<id>`, `POST /bookings.php` | #10 customer books or cancels a servicing and repair appointment |
| `POST /jobs.php` with `action=start_booking` or `cancel_booking` | #10 operator starts or cancels a booking at their shop |
| `GET /history.php` | #11 customer order, service and payment history |
| `GET /shop-reports.php?range=today\|7\|30\|all` or `?from=<Y-m-d>&to=<Y-m-d>` | #22 reports for the operator's verified shop |
| `GET /admin-reports.php` with the same range parameters | #26 network-wide reports for the admin |

Use HTTP 303 for successful form redirects. Show validation errors in the HTML form. Return 403 for a bad CSRF token. The API always responds with `application/json; charset=utf-8`, including errors.

## Shop results for #3 and #4

Omit unused parameters. Values come from the URL as strings. Validate scalar inputs before binding them to prepared statements.

| Parameter | Meaning |
| --- | --- |
| `q` | Literal substring of the shop name, trimmed. Percent and underscore are ordinary characters |
| `area` | Trimmed area name from `shop.area`, such as `Mirpur` |
| `service_id` | Positive integer matching `offers.service_type_id` with `is_available = 1` |
| `shop_type` | Exact value `Official` or `Local` |
| `battery_model_id` | Positive integer matching `stocks.battery_model_id` with `quantity_on_hand > 0` |
| `lat`, `lng` | Optional decimal pair. Latitude is −90 through 90, longitude −180 through 180. Reject a single coordinate, non-finite numbers or out-of-range values |

A shop must be verified and meet **all** supplied criteria. Use one row per shop. Sort by straight-line distance calculated in SQL, then by ID. Without coordinates use ID order and return `null` for distance. Request location only on user action. Keep the list usable when permission is denied, the Maps key is missing or Maps fails. No Places, Routes or Geocoding requests.

Example response for `GET /shops.php?area=Mirpur&service_id=2&shop_type=Official&battery_model_id=201` without coordinates

```json
{
  "shops": [
    {
      "id": 101,
      "name": "Rivo Volt Mirpur",
      "type": "Official",
      "area": "Mirpur",
      "lat": 23.8068,
      "lng": 90.3685,
      "distance_km": null
    }
  ]
}
```

Map `shop_id`, `shop_name`, `shop_type`, `area`, `latitude` and `longitude` to the keys above. Return IDs as integers and coordinates as JSON numbers. Cast MySQL decimal strings where necessary. `distance_km` is a nonnegative number in kilometres or `null`. Round only for display. Selection highlights the same shop in both views. Each list row also has a separate View details link to `/shop.php?id=<id>` outside the selection button.

- HTTP 200 with no matches returns `{"shops":[]}`.
- HTTP 400 for an invalid request returns `{"error":{"code":"invalid_input","message":"Check the search parameters."}}`.
- HTTP 500 for a server error returns `{"error":{"code":"server_error","message":"Shops could not be loaded."}}`. Keep exception details server-side.

## Account sessions for #1

Treat phone numbers as strings throughout. Store the 11-digit local format `01XXXXXXXXX`. Normalize the equivalent `+8801XXXXXXXXX` form to the same local number. Preserve leading zeroes and enforce `user_account.phone_number` uniqueness. Store only the output of `password_hash()`. Insert `user_account` and `customer` in one transaction. The role comes from the matching subtype row. Public registration creates customers only.

| PHP session key | Type and lifetime |
| --- | --- |
| `$_SESSION['user_id']` | Positive integer from `user_account.user_id` after login. Absent for a guest |
| `$_SESSION['role']` | `'customer'`, `'shop_operator'` or `'admin'` from the role tables. Absent for a guest |
| `$_SESSION['csrf_token']` | Random string for form submissions, including guest forms. Never put it in a URL |

Start the session before output when needed, verify passwords with `password_verify()` and regenerate the session ID at login. Clear session data and the session cookie on logout. Never trust a role supplied by a form. Seed operators and the admin are disabled until the local CLI setup described in the README. Guests who open protected pages go to login. A signed-in user with the wrong role receives 403.

## Operator forms for #12 and #15

Both forms require `csrf_token` and the `shop_operator` role. The server uses the session user ID to find the shop. Never accept an operator ID, shop ID, shop type, verification status or represented brand from these forms.

- Profile fields are `shop_name`, `area`, `street_address`, `latitude`, `longitude` and `hours[1]` through `hours[7]`. Use Monday through Sunday and local 24-hour time. A blank day is closed. Separate shifts with commas, such as `09:00-12:00, 14:00-18:00`. End at 24:00 and start at 00:00 the next day for overnight shifts. The profile and weekly intervals save in one transaction. Coordinates can be entered manually or selected on the map when configured.
- Inventory fields are `action` (add or update), `battery_model_id`, `quantity_on_hand` and `low_stock_threshold`. Quantities and thresholds are nonnegative whole numbers. Save the absolute quantity. A zero row remains listed as out of stock and is excluded from availability searches. Only verified shops may write. Official shops must match the model's brand. Local shops may stock any catalog model, including unbranded batteries.

## Shop details for #5

Use three groups of data for the HTML page. Fetch one verified `shop` row first, then load its hours, offers and stock separately so that a shop's services cannot multiply its inventory rows.

- **Profile and hours** use the same identity fields as the list plus `street_address` and weekly intervals from `shop_opening_hours`. Monday is 1 and Sunday is 7. Show local Dhaka times. A day without intervals is closed.
- **Services** use `service_type_id`, `service_name`, `is_available` and `service_rate` from `offers` and `service_type`. A missing offer means the shop does not provide that service. Show unavailable rows as unavailable. Use the latest `swap_rate.flat_fee` effective at or before the relevant Dhaka time for swaps. Charging is priced per hour.
- **Stock** uses `battery_model_id`, `model_number`, `origin_label`, `list_price` and `quantity_on_hand` from `battery_model` and `stocks`. Display zero as out of stock. Keep prices as exact decimals and display BDT with two fractional digits. Escape HTML values. Include a back link to the directory.

## Seed cases to test after implementation

| Input | Expected result |
| --- | --- |
| No filters | Shops 101–106 once each. Pending shop 107 is hidden |
| Mirpur, Charging (2), Official, model 201 | Only 101, with 8 units and BDT 65.00 per hour |
| Mirpur, Charging (2), Local, model 201 | No result. Shop 102 has zero units |
| Mohammadpur, Charging (2), Official, model 203 | No result. Shop 103 has 5 units but charging is unavailable |
| Shop 104 | 5 offers, 3 stock rows and BDT 350.00 per swap. Local model 204 has 9 units |
| #5 page for shop 107 or an unknown ID | Same 404 page |
| #18 at shop 101, 90 minutes at BDT 65.00 per hour | Total BDT 97.50 |
| #19 at shop 101 with a Nobin EV model | Rejected. Official shops service their own brand only |

The seed also includes delivery (1), servicing and repair (3), battery swap (4) and mechanic visits (5). Shop types are assigned at approval. Official stock must match the represented brand. The CLI check detects mismatches in the seed. The inventory query enforces the rule on both add and update. Follow the finalized EER for later sales. Charge delivery once per order, charge zero for pickup and add no emergency surcharge.

## Operator forms for #13, #14, #18 and #19

All four pages use the `shop_operator` role, `csrf_token` and a one-time `form_once` token. A reused token changes nothing and shows a notice. Writes run in a transaction that locks the signed-in operator's shop row and require a verified shop. Pending shops see a message instead of the forms. Every lookup is scoped to the session operator. Form fields never supply an operator, shop, role, brand, price snapshot or verification status.

- **Employees (#13).** Fields are `action` (add, update or remove), `employee_id`, `employee_name` and `phone_number`. The ID is a manually chosen, globally unique positive integer and cannot change after it is added. Names are trimmed, at most 150 characters. Phones use the account rule and are stored as `01XXXXXXXXX`. Rows are scoped by `supervisor_id`, the operator's user ID. Employees never receive `user_account` rows.
- **Services (#14).** Fields are `action` (add, rate or availability), `service_type_id`, `service_rate` and `is_available`. Rates are nonnegative `DECIMAL(12,2)` values. Charging is hourly. Swap offers (4) always store a NULL rate and show the current global `swap_rate`. Availability is set to the requested value, not flipped. Disabled offers keep their prices. Viewing the page never creates offers.
- **Charging (#18).** `start` takes `plate_number` (trimmed, single-spaced, Latin letters uppercased, at most 40 characters). It needs an available Charging offer with a rate and no active session for the same plate at this shop. One transaction inserts `activity` with a NULL customer and this handling shop, then `charging_session` with the same ID and the offer's current rate copied to `hourly_rate_applied`. `finish` takes `activity_id` and an optional `ended_at` (`YYYY-MM-DDTHH:MM`, Dhaka time, blank for now). It cannot be before the start or in the future. MySQL generates `total_cost`. No payment is created.
- **Repair jobs (#19).** `open` takes `plate_number`, `bike_model_id`, `problem_description` (required, at most 2000 characters), optional `work_notes` (4000) and optional `cost`. It needs an available Servicing and repair offer. An official shop accepts only bike models of its represented brand. An existing plate reuses its bike only when the model matches. A new plate creates a bike with a NULL owner. One transaction writes the bike if needed, then `activity` and `service_job` with status `open`. `save` and `complete` take `activity_id`, `work_notes` and `cost`. Only open jobs at this shop change. Completion requires a cost. Booked and cancelled jobs are shown read-only.

PHP reads the current time in Asia/Dhaka and binds it to SQL, so the MySQL server time zone does not affect created, start, end or swap-rate times.

## Admin, swap and local battery features (#16, #21, #23, #25, #30)

All forms use `csrf_token` and the one-time `form_once` token. Admin pages require the `admin` role. Operator pages require a verified shop resolved from the session.

- **Low stock (#30).** Reads the `low_stock` view (`quantity_on_hand <= low_stock_threshold`) for the operator's verified shop. Shown on the dashboard and the inventory page. No data is written.
- **Swap charge (#25).** `flat_fee` (DECIMAL 12,2, nonnegative) and an optional `effective_from` (`YYYY-MM-DDTHH:MM`, Dhaka time, blank for now). Start times in the past are refused so recorded swaps keep their fee. Existing rows are never changed. A duplicate start time is refused.
- **Battery swap (#21).** `action=swap` only. One transaction locks the shop and its swap offer, which must be available. It inserts `activity` (NULL customer, this handling shop), then `battery_swap` with `swapped_at` and the `effective_from` of the swap rate in force. The fee is read through that key. The schema stores no plate or battery for a swap, so stock does not change.
- **Local battery models (#16).** Fields `model_number` (100), `voltage_v` and `capacity_ah` (positive, two decimals), `chemistry` (80), `list_price`, `warranty_months`, and optional `quantity_on_hand` with `low_stock_threshold`. Only verified Local shops may add. The model is inserted with a NULL brand and `origin_local_shop_id` set to the shop, so MySQL labels it Local. A model number already used by the same shop is refused, ignoring case. The optional stock row is written in the same transaction. Any local shop may stock the model, as before.
- **Shop approval (#23).** Fields `shop_id`, `shop_type` (Official or Local) and `brand_id` (Official only; ignored for Local). Only pending shops change. Type and brand are fixed afterwards. An Official approval is refused if the shop already lists stock from another brand. One locked `UPDATE` sets status, type, brand and `verified_by_admin_id` from the session.

## Catalog, bikes and battery browser (#24, #2, #6)

- **Catalog (#24).** Admin only. Brand and bike model names are trimmed, at most 120 characters, and unique (any capitalisation; bike models per brand). A bike model's brand and a battery's brand are fixed once created. Official battery specs use the same checks as local models in #16. Price changes do not affect orders, because `order_item` stores its own price and warranty. Local models are edited by the shop that created them, but the admin sets their fits.
- **Fits (#24).** `bike_model_id[]` replaces the battery's whole fit list in one transaction that locks the battery row. An official battery may fit only its own brand's bike models; a local battery may fit any.
- **Deleting (#24).** Allowed only when nothing uses the row. A battery's or bike model's fit list is deleted with it. Foreign keys refuse anything still in use (error 1451 or 1217), the transaction rolls back and the page says the entry is in use.
- **Bikes (#2).** Customer only. `bike_model_id` must exist; `plate_number` uses the plate rule from #18. A new plate is inserted with this owner. A plate with no owner, recorded by a shop in #19, is claimed only when the model matches. A plate owned by anyone else is refused without naming the owner. Removing deletes a bike with no history; if a job, order or request uses it, only the owner link is cleared.
- **Battery browser (#6).** Read-only GET. Filter values outside the dropdown lists are ignored. Model number search escapes `%` and `_`. `bike_id` is used only if it belongs to the signed-in customer, and becomes an `EXISTS` check on `fits`. Stock links list verified shops with at least one unit.

## Sales and delivery (#7, #9, #17, #20, #27, #29)

- **Order lines.** `qty[<battery_model_id>]` with whole numbers 0 to 99; at least one line. Each line must be stocked at the shop with enough units. `order_item` copies `list_price` to `unit_price` and `warranty_months` to `warranty_months_applied`, so later catalog edits never change an order.
- **Online order (#7).** Customer only, verified shop only. `fulfillment_type` is `pickup` (fee 0) or `delivery`, which needs the shop's available Battery delivery offer; its rate is copied to `delivery_fee_charged`. Delivery needs `delivery_address` (up to 255 characters). One transaction writes `activity` (customer, handling shop), `battery_order` (`online`, `pending`), the lines and a `payment` (`pending`, amount from the `order_total` view). Stock is not reserved.
- **Payment.** A dummy with no external service. `payment_method` is `cash`, `bKash` or `Nagad`. The payment becomes `settled` when the sale completes and `failed` when the order is cancelled.
- **Status steps (#20).** pending → accepted; accepted → ready (pickup) or out_for_delivery (delivery); ready → collected; out_for_delivery → delivered; pending or accepted → cancelled. Each step locks the shop and the order, and checks the current status and fulfillment type. Customers may cancel only while pending.
- **Completing a sale (#27).** Collected, delivered and counter sales run `UPDATE stocks SET quantity_on_hand = quantity_on_hand - ? WHERE ... AND quantity_on_hand >= ?` for each line. If any line changes no row, the whole transaction rolls back. `sale_completed_at` is set in the same transaction, as the schema's CHECK requires.
- **Counter sale (#17).** Operator only. One transaction writes `battery_order` (`counter`, `pickup`, `completed`), the lines, the stock decrease and a `settled` payment. Optional `customer_phone` must match a customer account; blank means a walk-in with no customer.
- **Warranty (#29).** Read from the `order_item_warranty` view: `DATE(sale_completed_at) + warranty_months_applied` months. Empty until the sale completes.
- **Tracking (#9).** Customers see only their own orders, including counter sales linked by phone. Operators see only their shop's.

## Emergency requests (#8, #28, #20)

- **Request (#8).** Customer only. `request_type` is `battery_delivery` (needs `battery_model_id`) or `mechanic_visit` (needs `bike_model_id`). `latitude` and `longitude` are decimals within range, from the browser's location, a Google Maps pin or typing. One transaction writes `activity` (customer, no handling shop), `emergency_request` (`pending`) and the routes. If no shop qualifies, nothing is saved.
- **Routing (#28).** Up to 3 verified shops within 20 km by `ST_Distance_Sphere`, nearest first, not asked before. Battery delivery: Battery delivery offer available with a rate, and the battery in stock. Mechanic visit: Mechanic visit offer available, and an official shop only when the bike model is its brand. Each becomes a `routed_to` row with `routed`. When every route is declined, the customer may reroute to the next nearest suitable shops.
- **Accepting (#20).** Only a routed shop, only while the request is pending and its route is `routed`. The shop, offer and (for a battery) stock are checked again. One transaction sets the route to `accepted`, `activity.handling_shop_id` and the request to `accepted`. The `UNIQUE (accepted_request_id)` key refuses a second acceptance. A battery request also gets its linked `battery_order` (`online`, `delivery`, `emergency_request_id` set, no address) with one unit and the shop's delivery fee copied.
- **Steps.** Battery: accepted → out_for_delivery → delivered; the linked sale moves with it, and delivering lowers stock and records a settled payment on the sale. Mechanic: accepted → dispatched → completed, with a `charge` (prefilled with the shop's mechanic rate) recorded as a settled payment on the request. Accepted requests may be cancelled by the shop; pending ones by the customer. Linked sales cannot be moved on the normal orders page.

## Bookings, history and reports (#10, #11, #22, #26)

- **Booking (#10).** Customer only, for a bike they own. The shop must be verified with Servicing and repair available; an official shop only for its own brand. The time must be in the future, at most 60 days ahead and inside one of the shop's `shop_opening_hours` intervals for that weekday (`opens_at <= time < closes_at`). One bike may have one booked appointment per shop. One transaction writes `activity` (customer and shop) and `service_job` (`booked`, `appointment_at`, service type 3, no cost).
- **Changing a booking.** The customer may cancel while it is `booked` and before `appointment_at`. The handling shop may start it (`booked` → `open`, refused if the bike already has an open job there) or cancel it. Started bookings are ordinary #19 jobs and are completed with a cost. No payment row is written for jobs.
- **History (#11).** Customer only, and only activities whose `activity.customer_id` is the customer: orders (online, emergency, and counter sales linked by phone), bookings, emergency requests and the payments on them. Walk-in work recorded by plate is not linked to an account.
- **Reports (#22, #26).** Read-only GET pages. The range is Dhaka dates, inclusive, defaulting to the last 30 days; invalid dates fall back with a message. Payments count by `recorded_at`, sales by `sale_completed_at`, charging by `ended_at`, swaps by `swapped_at`, and repair jobs and emergency requests by `activity.created_at`, since the schema stores no completion time for those. Walk-in repairs, charging and swaps record no payment, so reports total their job cost, charging `total_cost` and swap fee separately. Operator reports are scoped to the session's verified shop; platform reports are admin only. With the all-time range, per-shop settled payments equal the `shop_revenue` view and area counts equal `busiest_areas`.

-- EV Battery Buying and Charging Network | CSE370 relational schema
-- Import into a selected, empty MariaDB database in phpMyAdmin.
-- Inherited entity keys use the parent's key as both primary and foreign key.
-- The accompanying relational schema lists the rules for multi-table transactions.

SET NAMES utf8mb4;

-- Accounts and shop approval

CREATE TABLE user_account (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone_number VARCHAR(25) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create exactly one role row with each account in the same transaction.
-- Create a shop operator and their single shop together.
CREATE TABLE customer (
    user_id INT UNSIGNED PRIMARY KEY,
    FOREIGN KEY (user_id) REFERENCES user_account (user_id)
) ENGINE=InnoDB;

CREATE TABLE shop_operator (
    user_id INT UNSIGNED PRIMARY KEY,
    FOREIGN KEY (user_id) REFERENCES user_account (user_id)
) ENGINE=InnoDB;

CREATE TABLE admin (
    user_id INT UNSIGNED PRIMARY KEY,
    FOREIGN KEY (user_id) REFERENCES user_account (user_id)
) ENGINE=InnoDB;

CREATE TABLE brand (
    brand_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    brand_name VARCHAR(120) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The disjoint shop subtypes share this table. A pending shop can have no type.
CREATE TABLE shop (
    shop_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operator_id INT UNSIGNED NOT NULL UNIQUE,
    shop_name VARCHAR(160) NOT NULL,
    area VARCHAR(100) NOT NULL,
    street_address VARCHAR(255) NOT NULL,
    latitude DECIMAL(9,6) NOT NULL,
    longitude DECIMAL(9,6) NOT NULL,
    verification_status ENUM('pending','verified') NOT NULL DEFAULT 'pending',
    shop_type ENUM('Official','Local'),
    verified_by_admin_id INT UNSIGNED,
    represented_brand_id INT UNSIGNED,
    UNIQUE (shop_id, shop_type),
    FOREIGN KEY (operator_id) REFERENCES shop_operator (user_id),
    FOREIGN KEY (verified_by_admin_id) REFERENCES admin (user_id),
    FOREIGN KEY (represented_brand_id) REFERENCES brand (brand_id),
    CHECK (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180),
    CHECK (
        (verification_status = 'pending' AND shop_type IS NULL
         AND verified_by_admin_id IS NULL AND represented_brand_id IS NULL)
        OR
        (verification_status = 'verified' AND shop_type IS NOT NULL AND verified_by_admin_id IS NOT NULL
         AND ((shop_type = 'Official' AND represented_brand_id IS NOT NULL)
              OR (shop_type = 'Local' AND represented_brand_id IS NULL)))
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE VIEW official_shop AS
SELECT shop_id, represented_brand_id FROM shop WHERE shop_type = 'Official';

CREATE VIEW local_shop AS
SELECT shop_id FROM shop WHERE shop_type = 'Local';

-- One weekly opening interval per row. Day 1 is Monday and day 7 is Sunday.
CREATE TABLE shop_opening_hours (
    shop_id INT UNSIGNED NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL,
    opens_at TIME NOT NULL,
    closes_at TIME NOT NULL,
    PRIMARY KEY (shop_id, day_of_week, opens_at),
    FOREIGN KEY (shop_id) REFERENCES shop (shop_id),
    CHECK (day_of_week BETWEEN 1 AND 7),
    CHECK (opens_at >= '00:00:00' AND opens_at < '24:00:00'),
    CHECK (closes_at >= '00:00:00' AND closes_at <= '24:00:00')
) ENGINE=InnoDB;

CREATE TABLE employee (
    employee_id INT UNSIGNED PRIMARY KEY,
    supervisor_id INT UNSIGNED NOT NULL,
    employee_name VARCHAR(150) NOT NULL,
    phone_number VARCHAR(25) NOT NULL,
    FOREIGN KEY (supervisor_id) REFERENCES shop_operator (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bikes, battery catalog and shop stock

CREATE TABLE bike_model (
    bike_model_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    brand_id INT UNSIGNED NOT NULL,
    model_name VARCHAR(120) NOT NULL,
    UNIQUE (brand_id, model_name),
    FOREIGN KEY (brand_id) REFERENCES brand (brand_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bike (
    bike_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bike_model_id INT UNSIGNED NOT NULL,
    owner_customer_id INT UNSIGNED,
    plate_number VARCHAR(40) NOT NULL UNIQUE,
    FOREIGN KEY (bike_model_id) REFERENCES bike_model (bike_model_id),
    FOREIGN KEY (owner_customer_id) REFERENCES customer (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The generated origin label also enforces the subtype of the originating shop.
CREATE TABLE battery_model (
    battery_model_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    model_number VARCHAR(100) NOT NULL,
    voltage_v DECIMAL(8,2) NOT NULL,
    capacity_ah DECIMAL(9,2) NOT NULL,
    chemistry VARCHAR(80) NOT NULL,
    list_price DECIMAL(12,2) NOT NULL,
    warranty_months SMALLINT UNSIGNED NOT NULL,
    brand_id INT UNSIGNED,
    origin_local_shop_id INT UNSIGNED,
    origin_label ENUM('Official','Local') GENERATED ALWAYS AS
        (CASE WHEN brand_id IS NULL THEN 'Local' ELSE 'Official' END) STORED,
    FOREIGN KEY (brand_id) REFERENCES brand (brand_id),
    FOREIGN KEY (origin_local_shop_id, origin_label) REFERENCES shop (shop_id, shop_type),
    CHECK ((brand_id IS NULL AND origin_local_shop_id IS NOT NULL)
        OR (brand_id IS NOT NULL AND origin_local_shop_id IS NULL)),
    CHECK (voltage_v > 0 AND capacity_ah > 0 AND list_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE fits (
    bike_model_id INT UNSIGNED NOT NULL,
    battery_model_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (bike_model_id, battery_model_id),
    FOREIGN KEY (bike_model_id) REFERENCES bike_model (bike_model_id),
    FOREIGN KEY (battery_model_id) REFERENCES battery_model (battery_model_id)
) ENGINE=InnoDB;

CREATE TABLE stocks (
    shop_id INT UNSIGNED NOT NULL,
    battery_model_id INT UNSIGNED NOT NULL,
    quantity_on_hand INT UNSIGNED NOT NULL DEFAULT 0,
    low_stock_threshold INT UNSIGNED NOT NULL,
    PRIMARY KEY (shop_id, battery_model_id),
    FOREIGN KEY (shop_id) REFERENCES shop (shop_id),
    FOREIGN KEY (battery_model_id) REFERENCES battery_model (battery_model_id)
) ENGINE=InnoDB;

-- Stock writes for an official shop must match its represented brand.

-- Shop services, price versions and shared activity identity

CREATE TABLE service_type (
    service_type_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE offers (
    shop_id INT UNSIGNED NOT NULL,
    service_type_id INT UNSIGNED NOT NULL,
    is_available BOOLEAN NOT NULL,
    service_rate DECIMAL(12,2),
    PRIMARY KEY (shop_id, service_type_id),
    FOREIGN KEY (shop_id) REFERENCES shop (shop_id),
    FOREIGN KEY (service_type_id) REFERENCES service_type (service_type_id),
    CHECK (is_available IN (0,1)),
    CHECK (service_rate IS NULL OR service_rate >= 0)
) ENGINE=InnoDB;

-- Leave service_rate NULL for swaps. Use the shop rate for shop-priced services.

-- Insert a new dated rate when the global swap fee changes.
CREATE TABLE swap_rate (
    effective_from DATETIME PRIMARY KEY,
    flat_fee DECIMAL(12,2) NOT NULL,
    CHECK (flat_fee >= 0)
) ENGINE=InnoDB;

-- Each activity has one subtype. Create the parent and its subtype together.
-- Only an emergency awaiting assignment may lack a handling shop.
-- Link online orders, emergency requests and customer bookings to a customer.
CREATE TABLE activity (
    activity_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    customer_id INT UNSIGNED,
    handling_shop_id INT UNSIGNED,
    FOREIGN KEY (customer_id) REFERENCES customer (user_id),
    FOREIGN KEY (handling_shop_id) REFERENCES shop (shop_id)
) ENGINE=InnoDB;

CREATE TABLE service_job (
    activity_id INT UNSIGNED PRIMARY KEY,
    bike_id INT UNSIGNED NOT NULL,
    service_type_id INT UNSIGNED NOT NULL,
    appointment_at DATETIME,
    problem_description TEXT NOT NULL,
    work_notes TEXT,
    job_status ENUM('booked','open','completed','cancelled') NOT NULL,
    cost DECIMAL(12,2),
    FOREIGN KEY (activity_id) REFERENCES activity (activity_id),
    FOREIGN KEY (bike_id) REFERENCES bike (bike_id),
    FOREIGN KEY (service_type_id) REFERENCES service_type (service_type_id),
    CHECK (job_status <> 'booked' OR appointment_at IS NOT NULL),
    CHECK (cost IS NULL OR cost >= 0),
    CHECK (job_status <> 'completed' OR cost IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE charging_session (
    activity_id INT UNSIGNED PRIMARY KEY,
    plate_number VARCHAR(40) NOT NULL,
    started_at DATETIME NOT NULL,
    ended_at DATETIME,
    hourly_rate_applied DECIMAL(12,2) NOT NULL,
    total_cost DECIMAL(18,2) GENERATED ALWAYS AS
        (ROUND(TIMESTAMPDIFF(SECOND, started_at, ended_at) * hourly_rate_applied / 3600, 2)) VIRTUAL,
    FOREIGN KEY (activity_id) REFERENCES activity (activity_id),
    CHECK (ended_at IS NULL OR ended_at >= started_at),
    CHECK (hourly_rate_applied >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE battery_swap (
    activity_id INT UNSIGNED PRIMARY KEY,
    swapped_at DATETIME NOT NULL,
    rate_effective_from DATETIME NOT NULL,
    FOREIGN KEY (activity_id) REFERENCES activity (activity_id),
    FOREIGN KEY (rate_effective_from) REFERENCES swap_rate (effective_from),
    CHECK (rate_effective_from <= swapped_at)
) ENGINE=InnoDB;

-- On a swap, check the shop's available offer and select the latest rate
-- effective at swapped_at. Keep previously used rate versions unchanged.

-- Request routing and battery sales

CREATE TABLE emergency_request (
    activity_id INT UNSIGNED PRIMARY KEY,
    request_type ENUM('mechanic_visit','battery_delivery') NOT NULL,
    latitude DECIMAL(9,6) NOT NULL,
    longitude DECIMAL(9,6) NOT NULL,
    request_status ENUM('pending','accepted','dispatched','out_for_delivery',
                        'delivered','completed','cancelled') NOT NULL DEFAULT 'pending',
    bike_model_id INT UNSIGNED,
    battery_model_id INT UNSIGNED,
    FOREIGN KEY (activity_id) REFERENCES activity (activity_id),
    FOREIGN KEY (bike_model_id) REFERENCES bike_model (bike_model_id),
    FOREIGN KEY (battery_model_id) REFERENCES battery_model (battery_model_id),
    CHECK (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180),
    CHECK ((request_type = 'mechanic_visit' AND bike_model_id IS NOT NULL AND battery_model_id IS NULL)
        OR (request_type = 'battery_delivery' AND battery_model_id IS NOT NULL AND bike_model_id IS NULL)),
    CHECK ((request_status NOT IN ('out_for_delivery','delivered') OR request_type = 'battery_delivery')
       AND (request_status NOT IN ('dispatched','completed') OR request_type = 'mechanic_visit'))
) ENGINE=InnoDB;

CREATE TABLE routed_to (
    request_id INT UNSIGNED NOT NULL,
    shop_id INT UNSIGNED NOT NULL,
    assignment_status ENUM('routed','accepted','declined') NOT NULL DEFAULT 'routed',
    -- NULL entries can repeat. An accepted request ID can occur only once.
    accepted_request_id INT UNSIGNED GENERATED ALWAYS AS
        (CASE WHEN assignment_status = 'accepted' THEN request_id ELSE NULL END) VIRTUAL,
    PRIMARY KEY (request_id, shop_id),
    UNIQUE (accepted_request_id),
    FOREIGN KEY (request_id) REFERENCES emergency_request (activity_id),
    FOREIGN KEY (shop_id) REFERENCES shop (shop_id)
) ENGINE=InnoDB;

-- At acceptance, recheck the candidate's verification, service availability
-- and matching brand or stock. Set the accepted route and handling shop together.

CREATE TABLE battery_order (
    activity_id INT UNSIGNED PRIMARY KEY,
    emergency_request_id INT UNSIGNED UNIQUE,
    sales_channel ENUM('online','counter') NOT NULL,
    fulfillment_type ENUM('pickup','delivery') NOT NULL,
    delivery_address VARCHAR(255),
    order_status ENUM('pending','accepted','ready','collected','out_for_delivery',
                      'delivered','completed','cancelled') NOT NULL,
    sale_completed_at DATETIME,
    delivery_fee_charged DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (activity_id) REFERENCES activity (activity_id),
    FOREIGN KEY (emergency_request_id) REFERENCES emergency_request (activity_id),
    CHECK (delivery_fee_charged >= 0),
    CHECK (fulfillment_type <> 'pickup' OR delivery_fee_charged = 0),
    CHECK (emergency_request_id IS NULL OR fulfillment_type = 'delivery'),
    CHECK (fulfillment_type <> 'delivery' OR emergency_request_id IS NOT NULL
        OR (delivery_address IS NOT NULL AND CHAR_LENGTH(TRIM(delivery_address)) > 0)),
    CHECK ((order_status NOT IN ('ready','collected') OR fulfillment_type = 'pickup')
       AND (order_status NOT IN ('out_for_delivery','delivered') OR fulfillment_type = 'delivery')),
    CHECK ((sale_completed_at IS NOT NULL) = (order_status IN ('collected','delivered','completed')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_item (
    order_id INT UNSIGNED NOT NULL,
    line_no SMALLINT UNSIGNED NOT NULL,
    battery_model_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    warranty_months_applied SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (order_id, line_no),
    UNIQUE (order_id, battery_model_id),
    FOREIGN KEY (order_id) REFERENCES battery_order (activity_id),
    FOREIGN KEY (battery_model_id) REFERENCES battery_model (battery_model_id),
    CHECK (line_no > 0 AND quantity > 0 AND unit_price >= 0)
) ENGINE=InnoDB;

-- Complete a sale in one transaction. Lock the order and check that it is
-- still open. Require at least one line, snapshot price and warranty, and
-- decrement each stock row only if it has enough units. Roll back the whole
-- sale on any shortage. Set sale_completed_at once and preserve sold lines.
-- A delivered battery request and its one sale share customer, shop and model.
-- Copy the delivery fee to the order. Record its battery payment on that order.

CREATE TABLE payment (
    payment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    activity_id INT UNSIGNED NOT NULL,
    payment_method ENUM('cash','bKash','Nagad') NOT NULL,
    payment_status ENUM('pending','settled','failed') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (activity_id) REFERENCES activity (activity_id),
    CHECK (amount >= 0)
) ENGINE=InnoDB;

-- Derived amounts and reports. None of these views adds stored transactions.

CREATE VIEW order_total AS
SELECT o.activity_id AS order_id,
       SUM(i.quantity * i.unit_price) + o.delivery_fee_charged AS total_amount
FROM battery_order AS o
JOIN order_item AS i ON i.order_id = o.activity_id
GROUP BY o.activity_id, o.delivery_fee_charged;

CREATE VIEW order_item_warranty AS
SELECT i.order_id, i.line_no,
       DATE_ADD(DATE(o.sale_completed_at), INTERVAL i.warranty_months_applied MONTH) AS warranty_end_date
FROM order_item AS i
JOIN battery_order AS o ON o.activity_id = i.order_id;

CREATE VIEW low_stock AS
SELECT shop_id, battery_model_id, quantity_on_hand, low_stock_threshold
FROM stocks
WHERE quantity_on_hand <= low_stock_threshold;

CREATE VIEW best_selling_batteries AS
SELECT i.battery_model_id, SUM(i.quantity) AS units_sold
FROM order_item AS i
JOIN battery_order AS o ON o.activity_id = i.order_id
WHERE o.sale_completed_at IS NOT NULL
GROUP BY i.battery_model_id;

CREATE VIEW shop_revenue AS
SELECT a.handling_shop_id AS shop_id, SUM(p.amount) AS settled_revenue
FROM payment AS p
JOIN activity AS a ON a.activity_id = p.activity_id
WHERE p.payment_status = 'settled' AND a.handling_shop_id IS NOT NULL
GROUP BY a.handling_shop_id;

CREATE VIEW completed_transaction AS
SELECT activity_id FROM battery_order WHERE sale_completed_at IS NOT NULL
UNION
SELECT activity_id FROM service_job WHERE job_status = 'completed'
UNION
SELECT activity_id FROM charging_session WHERE ended_at IS NOT NULL
UNION
SELECT activity_id FROM battery_swap;

CREATE VIEW busiest_areas AS
SELECT s.area, COUNT(*) AS completed_transactions
FROM completed_transaction AS t
JOIN activity AS a ON a.activity_id = t.activity_id
JOIN shop AS s ON s.shop_id = a.handling_shop_id
GROUP BY s.area;

-- Galleta Cafe - non-destructive migration for existing pink_cafe_db databases
USE pink_cafe_db;

ALTER TABLE products
  ADD COLUMN IF NOT EXISTS has_options TINYINT(1) NOT NULL DEFAULT 0 AFTER best_seller,
  ADD COLUMN IF NOT EXISTS stock_qty INT NULL DEFAULT NULL AFTER has_options,
  ADD COLUMN IF NOT EXISTS low_stock_threshold INT NOT NULL DEFAULT 5 AFTER stock_qty;

UPDATE products SET has_options = 1 WHERE category_id IN (1,2,3,4);

CREATE TABLE IF NOT EXISTS promos(
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  label VARCHAR(120) NOT NULL,
  type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value DECIMAL(10,2) NOT NULL,
  min_subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  expires_at DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO promos(code,label,type,value,min_subtotal,active) VALUES
('WELCOME10','10% off your order','percent',10,0,1),
('SWEET20','₱20 off orders ₱150+','fixed',20,150,1),
('SENIOR20','Senior / PWD 20% discount','percent',20,0,1);

ALTER TABLE orders
  MODIFY COLUMN customer_id INT NULL,
  MODIFY COLUMN payment_status ENUM('unpaid','paid','refunded') DEFAULT 'unpaid',
  ADD COLUMN IF NOT EXISTS lookup_token VARCHAR(64) NULL AFTER order_no,
  ADD COLUMN IF NOT EXISTS guest_name VARCHAR(80) NULL AFTER customer_id,
  ADD COLUMN IF NOT EXISTS table_no VARCHAR(20) NULL AFTER order_type,
  ADD COLUMN IF NOT EXISTS promo_code VARCHAR(40) NULL AFTER subtotal,
  ADD COLUMN IF NOT EXISTS payment_ref VARCHAR(80) NULL AFTER payment_method;

UPDATE orders SET lookup_token = LOWER(HEX(RANDOM_BYTES(16))) WHERE lookup_token IS NULL;

ALTER TABLE order_items
  ADD COLUMN IF NOT EXISTS options_text VARCHAR(255) NULL AFTER product_name;

ALTER TABLE payments
  ADD COLUMN IF NOT EXISTS reference_no VARCHAR(80) NULL AFTER method;

CREATE TABLE IF NOT EXISTS password_resets(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX(token_hash)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts(
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(150) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(email, attempted_at),
  INDEX(ip, attempted_at)
) ENGINE=InnoDB;

INSERT IGNORE INTO cafe_settings(k,v) VALUES
('gcash_details','GCash: 0917-000-0000 (Galleta Café). Enter your reference number below or pay at the counter.');


-- Loyalty points columns
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS loyalty_points INT NOT NULL DEFAULT 0 AFTER active;

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS points_redeemed INT NOT NULL DEFAULT 0 AFTER discount,
  ADD COLUMN IF NOT EXISTS points_earned INT NOT NULL DEFAULT 0 AFTER points_redeemed;

UPDATE users SET loyalty_points = 42 WHERE email = 'customer@galleta.cafe' AND loyalty_points = 0;


-- Scheduled pickup, cash change, favorites, and customer feedback
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS pickup_time VARCHAR(40) NULL AFTER table_no,
  ADD COLUMN IF NOT EXISTS cash_tendered DECIMAL(10,2) NULL AFTER payment_ref,
  ADD COLUMN IF NOT EXISTS change_due DECIMAL(10,2) NULL AFTER cash_tendered;

CREATE TABLE IF NOT EXISTS favorites(
  user_id INT NOT NULL,
  product_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(user_id, product_id),
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_feedback(
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL UNIQUE,
  user_id INT NULL,
  rating TINYINT NOT NULL,
  comment VARCHAR(300) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- Delivery, COGS, Expenses, and Staff Shifts / Cash Drawer
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS cost_price DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER price;
UPDATE products SET cost_price = ROUND(price * 0.40, 2) WHERE cost_price = 0;

ALTER TABLE orders
  MODIFY COLUMN order_type ENUM('dine-in','takeaway','delivery') DEFAULT 'dine-in',
  ADD COLUMN IF NOT EXISTS delivery_address VARCHAR(255) NULL AFTER table_no,
  ADD COLUMN IF NOT EXISTS delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER delivery_address;

CREATE TABLE IF NOT EXISTS expenses(
  id INT AUTO_INCREMENT PRIMARY KEY,
  category VARCHAR(60) NOT NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  expense_date DATE NOT NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX(expense_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS shifts(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  clock_in DATETIME NOT NULL,
  clock_out DATETIME NULL,
  opening_cash DECIMAL(10,2) NOT NULL DEFAULT 0,
  cash_sales DECIMAL(10,2) NOT NULL DEFAULT 0,
  expected_cash DECIMAL(10,2) NOT NULL DEFAULT 0,
  closing_cash DECIMAL(10,2) NULL,
  variance DECIMAL(10,2) NULL,
  notes VARCHAR(255) NULL,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX(user_id, clock_in)
) ENGINE=InnoDB;

INSERT IGNORE INTO cafe_settings(k,v) VALUES ('delivery_fee','50');

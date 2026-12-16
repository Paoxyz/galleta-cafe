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

UPDATE orders SET lookup_token = LOWER(MD5(CONCAT(UUID(), '-', id, '-', RAND()))) WHERE lookup_token IS NULL;

ALTER TABLE order_items
  ADD COLUMN IF NOT EXISTS options_text VARCHAR(255) NULL AFTER product_name,
  ADD COLUMN IF NOT EXISTS options_json TEXT NULL AFTER options_text,
  ADD COLUMN IF NOT EXISTS ingredient_usage_json TEXT NULL AFTER options_json;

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


-- Out for delivery, rider, PayMongo session, dynamic tables/options, and recipe ingredients
ALTER TABLE orders
  MODIFY COLUMN status ENUM('pending','confirmed','preparing','ready','out_for_delivery','completed','cancelled') DEFAULT 'pending',
  ADD COLUMN IF NOT EXISTS rider_name VARCHAR(80) NULL AFTER status,
  ADD COLUMN IF NOT EXISTS gateway_session_id VARCHAR(120) NULL AFTER payment_ref;

CREATE TABLE IF NOT EXISTS ingredients(
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  unit VARCHAR(20) NOT NULL DEFAULT 'g',
  stock_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
  low_stock_threshold DECIMAL(10,2) NOT NULL DEFAULT 100,
  cost_per_unit DECIMAL(10,4) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS product_recipes(
  product_id INT NOT NULL,
  ingredient_id INT NOT NULL,
  qty_needed DECIMAL(10,2) NOT NULL,
  PRIMARY KEY(product_id, ingredient_id),
  FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY(ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS product_recipe_option_usage(
  product_id INT NOT NULL,
  option_type ENUM('size','addons') NOT NULL,
  option_name VARCHAR(80) NOT NULL,
  ingredient_id INT NOT NULL,
  qty_delta DECIMAL(10,2) NOT NULL,
  PRIMARY KEY(product_id,option_type,option_name,ingredient_id),
  FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY(ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO cafe_settings(k,v) VALUES
('table_count','12'),
('store_hours','Mon–Sun · 8:00 AM–9:00 PM'),
('store_address','Galleta Café, Philippines'),
('contact_email','hello@galleta.cafe');

INSERT IGNORE INTO ingredients(name,unit,stock_qty,low_stock_threshold,cost_per_unit) VALUES
('Espresso Beans','g',2500,500,0.95),
('Fresh Milk','ml',10000,2000,0.09),
('Matcha Powder','g',600,150,2.50),
('Iced Cups (16oz)','pcs',300,50,4.50);

INSERT IGNORE INTO ingredients(name,unit,stock_qty,low_stock_threshold,cost_per_unit) VALUES
('Large Cups (20oz)','pcs',200,40,5.50),
('Oat Milk','ml',3000,500,0.16);

INSERT IGNORE INTO product_recipes(product_id,ingredient_id,qty_needed) VALUES
(1,1,18),(1,2,180),(1,4,1),
(2,1,18),(2,2,180),(2,4,1),
(3,1,18),(3,4,1),
(4,1,18),(4,2,200),(4,4,1),
(5,1,18),(5,2,180),(5,4,1),
(7,3,8),(7,2,200),(7,4,1);

INSERT IGNORE INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'size','Large',i.id,6 FROM products p JOIN ingredients i ON i.name='Espresso Beans'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Iced Americano','Cafe Latte','Vanilla Latte','Cappuccino');
INSERT IGNORE INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'size','Large',i.id,60 FROM products p JOIN ingredients i ON i.name='Fresh Milk'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Cafe Latte','Vanilla Latte','Cappuccino','Matcha Latte');
INSERT IGNORE INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'size','Large',i.id,-1 FROM products p JOIN ingredients i ON i.name='Iced Cups (16oz)'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Iced Americano','Cafe Latte','Vanilla Latte','Cappuccino','Matcha Latte');
INSERT IGNORE INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'size','Large',i.id,1 FROM products p JOIN ingredients i ON i.name='Large Cups (20oz)'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Iced Americano','Cafe Latte','Vanilla Latte','Cappuccino','Matcha Latte');
INSERT IGNORE INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'addons','Oat Milk',i.id,-CASE WHEN p.name IN('Cafe Latte','Cappuccino','Matcha Latte') THEN 200 ELSE 180 END
FROM products p JOIN ingredients i ON i.name='Fresh Milk'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Cafe Latte','Vanilla Latte','Cappuccino','Matcha Latte');
INSERT IGNORE INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'addons','Oat Milk',i.id,CASE WHEN p.name IN('Cafe Latte','Cappuccino','Matcha Latte') THEN 200 ELSE 180 END
FROM products p JOIN ingredients i ON i.name='Oat Milk'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Cafe Latte','Vanilla Latte','Cappuccino','Matcha Latte');
INSERT IGNORE INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'addons','Extra Espresso Shot',i.id,9 FROM products p JOIN ingredients i ON i.name='Espresso Beans'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Iced Americano','Cafe Latte','Vanilla Latte','Cappuccino');

-- Historical COGS snapshot on order_items and cashier attribution on payments
ALTER TABLE order_items
  ADD COLUMN IF NOT EXISTS unit_cost DECIMAL(10,2) NULL DEFAULT NULL AFTER price;

UPDATE order_items oi
  JOIN products p ON p.id = oi.product_id
  SET oi.unit_cost = p.cost_price
  WHERE oi.unit_cost IS NULL;

ALTER TABLE payments
  ADD COLUMN IF NOT EXISTS collected_by INT NULL AFTER amount;

-- Customer-specific coupons & usage tracking
ALTER TABLE promos
  ADD COLUMN IF NOT EXISTS customer_id INT NULL DEFAULT NULL AFTER active,
  ADD COLUMN IF NOT EXISTS max_uses INT NULL DEFAULT NULL AFTER customer_id,
  ADD COLUMN IF NOT EXISTS uses_count INT NOT NULL DEFAULT 0 AFTER max_uses;

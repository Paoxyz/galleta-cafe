-- Galleta Cafe - import in phpMyAdmin (recreates the demo pink_cafe_db database)
-- WARNING: this resets all data in pink_cafe_db. For existing databases, run database/migrate.sql instead.
DROP DATABASE IF EXISTS pink_cafe_db;
CREATE DATABASE pink_cafe_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pink_cafe_db;

CREATE TABLE users(
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  phone VARCHAR(30),
  password VARCHAR(255) NOT NULL,
  role ENUM('customer','server','admin') NOT NULL DEFAULT 'customer',
  active TINYINT(1) NOT NULL DEFAULT 1,
  loyalty_points INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(role)
) ENGINE=InnoDB;

CREATE TABLE categories(
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  image VARCHAR(255),
  sort_order INT DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE products(
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  description TEXT,
  price DECIMAL(10,2) NOT NULL,
  cost_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  image VARCHAR(255),
  available TINYINT(1) DEFAULT 1,
  featured TINYINT(1) DEFAULT 0,
  best_seller TINYINT(1) DEFAULT 0,
  has_options TINYINT(1) NOT NULL DEFAULT 0,
  stock_qty INT NULL DEFAULT NULL,
  low_stock_threshold INT NOT NULL DEFAULT 5,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(category_id) REFERENCES categories(id),
  INDEX(category_id)
) ENGINE=InnoDB;

CREATE TABLE promos(
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  label VARCHAR(120) NOT NULL,
  type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value DECIMAL(10,2) NOT NULL,
  min_subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  customer_id INT NULL DEFAULT NULL,
  max_uses INT NULL DEFAULT NULL,
  uses_count INT NOT NULL DEFAULT 0,
  expires_at DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(customer_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX(customer_id)
) ENGINE=InnoDB;

CREATE TABLE orders(
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_no VARCHAR(20) NOT NULL UNIQUE,
  lookup_token VARCHAR(64) NULL,
  customer_id INT NULL,
  guest_name VARCHAR(80) NULL,
  server_id INT NULL,
  order_type ENUM('dine-in','takeaway','delivery') DEFAULT 'dine-in',
  table_no VARCHAR(20) NULL,
  delivery_address VARCHAR(255) NULL,
  delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  pickup_time VARCHAR(40) NULL,
  subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  promo_code VARCHAR(40) NULL,
  discount DECIMAL(10,2) DEFAULT 0,
  points_redeemed INT NOT NULL DEFAULT 0,
  points_earned INT NOT NULL DEFAULT 0,
  service_charge DECIMAL(10,2) DEFAULT 0,
  tax DECIMAL(10,2) DEFAULT 0,
  total DECIMAL(10,2) NOT NULL,
  payment_method VARCHAR(30),
  payment_ref VARCHAR(80) NULL,
  gateway_session_id VARCHAR(120) NULL,
  cash_tendered DECIMAL(10,2) NULL,
  change_due DECIMAL(10,2) NULL,
  payment_status ENUM('unpaid','paid','refunded') DEFAULT 'unpaid',
  status ENUM('pending','confirmed','preparing','ready','out_for_delivery','completed','cancelled') DEFAULT 'pending',
  rider_name VARCHAR(80) NULL,
  notes VARCHAR(300),
  reject_reason VARCHAR(200),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(customer_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY(server_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX(status),
  INDEX(payment_status),
  INDEX(created_at),
  INDEX(lookup_token)
) ENGINE=InnoDB;

CREATE TABLE order_items(
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  product_id INT NOT NULL,
  product_name VARCHAR(120),
  options_text VARCHAR(255) NULL,
  options_json TEXT NULL,
  ingredient_usage_json TEXT NULL,
  price DECIMAL(10,2) NOT NULL,
  unit_cost DECIMAL(10,2) NULL DEFAULT NULL,
  qty INT NOT NULL,
  FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY(product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE payments(
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  method VARCHAR(30),
  reference_no VARCHAR(80) NULL,
  amount DECIMAL(10,2),
  collected_by INT NULL,
  paid_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY(collected_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX(order_id),
  INDEX(collected_by)
) ENGINE=InnoDB;

CREATE TABLE cafe_settings(
  k VARCHAR(50) PRIMARY KEY,
  v TEXT
) ENGINE=InnoDB;

CREATE TABLE activity_logs(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(user_id)
) ENGINE=InnoDB;

CREATE TABLE password_resets(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX(token_hash)
) ENGINE=InnoDB;

CREATE TABLE login_attempts(
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(150) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(email, attempted_at),
  INDEX(ip, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE favorites(
  user_id INT NOT NULL,
  product_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(user_id, product_id),
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE order_feedback(
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL UNIQUE,
  user_id INT NULL,
  rating TINYINT NOT NULL,
  comment VARCHAR(300) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE expenses(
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

CREATE TABLE shifts(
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

CREATE TABLE ingredients(
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  unit VARCHAR(20) NOT NULL DEFAULT 'g',
  stock_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
  low_stock_threshold DECIMAL(10,2) NOT NULL DEFAULT 100,
  cost_per_unit DECIMAL(10,4) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE product_recipes(
  product_id INT NOT NULL,
  ingredient_id INT NOT NULL,
  qty_needed DECIMAL(10,2) NOT NULL,
  PRIMARY KEY(product_id, ingredient_id),
  FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY(ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE product_recipe_option_usage(
  product_id INT NOT NULL,
  option_type ENUM('size','addons') NOT NULL,
  option_name VARCHAR(80) NOT NULL,
  ingredient_id INT NOT NULL,
  qty_delta DECIMAL(10,2) NOT NULL,
  PRIMARY KEY(product_id,option_type,option_name,ingredient_id),
  FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY(ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO cafe_settings VALUES
('cafe_name','Galleta Café'),
('tagline','Fresh coffee, sweet bites, cozy moments.'),
('currency','PHP'),
('payment_methods','Cash,GCash,Card'),
('tax_rate','0'),
('service_rate','0'),
('delivery_fee','50'),
('table_count','12'),
('store_hours','Mon–Sun · 8:00 AM–9:00 PM'),
('store_address','Galleta Café, Philippines'),
('contact_email','hello@galleta.cafe'),
('gcash_details','GCash: 0917-000-0000 (Galleta Café). Enter your reference number below or pay at the counter.');

INSERT INTO users(name,email,phone,password,role,loyalty_points) VALUES
('Admin','admin@galleta.cafe','0900000001','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','admin',0),
('Server Sam','server@galleta.cafe','0900000002','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','server',0),
('Maria Cruz','customer@galleta.cafe','0900000003','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','customer',42);

INSERT INTO categories(name,sort_order) VALUES
('Coffee',1),('Non-Coffee',2),('Milk Tea',3),('Frappes',4),('Pastries',5),('Cakes and Desserts',6),('Meals',7),('Snacks',8);

INSERT INTO products(category_id,name,description,price,featured,best_seller,has_options,stock_qty) VALUES
(1,'Spanish Latte','Freshly made spanish latte from our kitchen.',140,1,1,1,NULL),
(1,'Caramel Macchiato','Freshly made caramel macchiato from our kitchen.',150,0,1,1,NULL),
(1,'Iced Americano','Freshly made iced americano from our kitchen.',110,0,0,1,NULL),
(1,'Cafe Latte','Freshly made cafe latte from our kitchen.',130,0,0,1,NULL),
(1,'Vanilla Latte','Freshly made vanilla latte from our kitchen.',145,0,0,1,NULL),
(1,'Cappuccino','Freshly made cappuccino from our kitchen.',130,0,0,1,NULL),
(2,'Matcha Latte','Freshly made matcha latte from our kitchen.',150,1,0,1,NULL),
(2,'Strawberry Milk','Freshly made strawberry milk from our kitchen.',135,0,0,1,NULL),
(2,'Chocolate Milk','Freshly made chocolate milk from our kitchen.',120,0,0,1,NULL),
(2,'Blueberry Soda','Freshly made blueberry soda from our kitchen.',110,0,0,1,NULL),
(3,'Classic Milk Tea','Freshly made classic milk tea from our kitchen.',110,0,1,1,NULL),
(3,'Wintermelon Milk Tea','Freshly made wintermelon milk tea from our kitchen.',120,0,0,1,NULL),
(3,'Okinawa Milk Tea','Freshly made okinawa milk tea from our kitchen.',125,0,0,1,NULL),
(3,'Brown Sugar Milk Tea','Freshly made brown sugar milk tea from our kitchen.',140,1,0,1,NULL),
(4,'Java Chip Frappe','Freshly made java chip frappe from our kitchen.',165,0,1,1,NULL),
(4,'Strawberry Frappe','Freshly made strawberry frappe from our kitchen.',155,0,0,1,NULL),
(4,'Cookies and Cream Frappe','Freshly made cookies and cream frappe from our kitchen.',160,0,0,1,NULL),
(5,'Butter Croissant','Freshly made butter croissant from our kitchen.',95,1,0,0,18),
(5,'Chocolate Croissant','Freshly made chocolate croissant from our kitchen.',110,0,0,0,14),
(5,'Cinnamon Roll','Freshly made cinnamon roll from our kitchen.',105,0,1,0,12),
(6,'Strawberry Cheesecake','Freshly made strawberry cheesecake from our kitchen.',150,1,0,0,8),
(6,'Chocolate Cake','Freshly made chocolate cake from our kitchen.',140,0,0,0,10),
(6,'Blueberry Cheesecake','Freshly made blueberry cheesecake from our kitchen.',155,0,0,0,6),
(7,'Chicken Alfredo','Freshly made chicken alfredo from our kitchen.',190,0,0,0,NULL),
(7,'Carbonara','Freshly made carbonara from our kitchen.',180,0,0,0,NULL),
(7,'Chicken Sandwich','Freshly made chicken sandwich from our kitchen.',145,0,0,0,NULL),
(8,'French Fries','Freshly made french fries from our kitchen.',90,0,0,0,NULL),
(8,'Nachos','Freshly made nachos from our kitchen.',120,0,0,0,NULL),
(8,'Mozzarella Sticks','Freshly made mozzarella sticks from our kitchen.',130,0,0,0,NULL);

UPDATE products SET cost_price = ROUND(price * 0.40, 2);

INSERT INTO ingredients(name,unit,stock_qty,low_stock_threshold,cost_per_unit) VALUES
('Espresso Beans','g',2500,500,0.95),
('Fresh Milk','ml',10000,2000,0.09),
('Matcha Powder','g',600,150,2.50),
('Iced Cups (16oz)','pcs',300,50,4.50),
('Large Cups (20oz)','pcs',200,40,5.50),
('Oat Milk','ml',3000,500,0.16);

INSERT INTO product_recipes(product_id,ingredient_id,qty_needed) VALUES
(1,1,18),(1,2,180),(1,4,1),
(2,1,18),(2,2,180),(2,4,1),
(3,1,18),(3,4,1),
(4,1,18),(4,2,200),(4,4,1),
(5,1,18),(5,2,180),(5,4,1),
(7,3,8),(7,2,200),(7,4,1);

INSERT INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'size','Large',i.id,6 FROM products p JOIN ingredients i ON i.name='Espresso Beans'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Iced Americano','Cafe Latte','Vanilla Latte','Cappuccino');
INSERT INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'size','Large',i.id,60 FROM products p JOIN ingredients i ON i.name='Fresh Milk'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Cafe Latte','Vanilla Latte','Cappuccino','Matcha Latte');
INSERT INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'size','Large',i.id,-1 FROM products p JOIN ingredients i ON i.name='Iced Cups (16oz)'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Iced Americano','Cafe Latte','Vanilla Latte','Cappuccino','Matcha Latte');
INSERT INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'size','Large',i.id,1 FROM products p JOIN ingredients i ON i.name='Large Cups (20oz)'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Iced Americano','Cafe Latte','Vanilla Latte','Cappuccino','Matcha Latte');
INSERT INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'addons','Oat Milk',i.id,-CASE WHEN p.name IN('Cafe Latte','Cappuccino','Matcha Latte') THEN 200 ELSE 180 END
FROM products p JOIN ingredients i ON i.name='Fresh Milk'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Cafe Latte','Vanilla Latte','Cappuccino','Matcha Latte');
INSERT INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'addons','Oat Milk',i.id,CASE WHEN p.name IN('Cafe Latte','Cappuccino','Matcha Latte') THEN 200 ELSE 180 END
FROM products p JOIN ingredients i ON i.name='Oat Milk'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Cafe Latte','Vanilla Latte','Cappuccino','Matcha Latte');
INSERT INTO product_recipe_option_usage(product_id,option_type,option_name,ingredient_id,qty_delta)
SELECT p.id,'addons','Extra Espresso Shot',i.id,9 FROM products p JOIN ingredients i ON i.name='Espresso Beans'
WHERE p.name IN('Spanish Latte','Caramel Macchiato','Iced Americano','Cafe Latte','Vanilla Latte','Cappuccino');

INSERT INTO promos(code,label,type,value,min_subtotal,active) VALUES
('WELCOME10','10% off your order','percent',10,0,1),
('SWEET20','₱20 off orders ₱150+','fixed',20,150,1),
('SENIOR20','Senior / PWD 20% discount','percent',20,0,1);

INSERT INTO orders(order_no,lookup_token,customer_id,server_id,order_type,table_no,subtotal,total,payment_method,payment_status,status,created_at) VALUES
('GC-DEMO-1','demo-token-1',3,2,'dine-in','Table 3',290,290,'Cash','paid','completed',NOW()-INTERVAL 3 DAY),
('GC-DEMO-2','demo-token-2',3,2,'takeaway',NULL,205,205,'GCash','paid','completed',NOW()-INTERVAL 2 DAY),
('GC-DEMO-3','demo-token-3',3,2,'dine-in','Table 5',340,340,'Card','paid','completed',NOW()-INTERVAL 1 DAY),
('GC-DEMO-4','demo-token-4',3,NULL,'dine-in','Table 2',150,150,'Cash','unpaid','pending',NOW()),
('GC-DEMO-5','demo-token-5',3,2,'takeaway',NULL,260,260,'GCash','unpaid','preparing',NOW());

INSERT INTO order_items(order_id,product_id,product_name,price,qty) VALUES
(1,1,'Spanish Latte',140,1),(1,2,'Caramel Macchiato',150,1),
(2,18,'Butter Croissant',95,1),(2,11,'Classic Milk Tea',110,1),
(3,24,'Chicken Alfredo',190,1),(3,21,'Strawberry Cheesecake',150,1),
(4,2,'Caramel Macchiato',150,1),
(5,1,'Spanish Latte',140,1),(5,12,'Wintermelon Milk Tea',120,1);

INSERT INTO payments(order_id,method,amount,paid_at) VALUES
(1,'Cash',290,NOW()-INTERVAL 3 DAY),
(2,'GCash',205,NOW()-INTERVAL 2 DAY),
(3,'Card',340,NOW()-INTERVAL 1 DAY);

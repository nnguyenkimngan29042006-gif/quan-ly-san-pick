-- PickleHub: kho hang, ban hang va cho thue dung cu
-- Chay 1 lan trong phpMyAdmin, chon database picklehub.
CREATE TABLE IF NOT EXISTS warehouse_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warehouse_suppliers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(120) NULL,
  address VARCHAR(255) NULL,
  note VARCHAR(500) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_wh_supplier_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warehouse_products (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  category_id INT UNSIGNED NULL,
  unit VARCHAR(30) NOT NULL DEFAULT 'cai',
  cost_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  sale_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  rent_hour_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  stock_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  rented_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  min_stock INT UNSIGNED NOT NULL DEFAULT 5,
  allow_sale TINYINT(1) NOT NULL DEFAULT 1,
  allow_rent TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  description VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_wh_product_category (category_id),
  KEY idx_wh_product_name (name),
  CONSTRAINT fk_wh_product_category FOREIGN KEY (category_id) REFERENCES warehouse_categories(id) ON DELETE SET NULL,
  CONSTRAINT chk_wh_product_rented CHECK (rented_quantity <= stock_quantity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warehouse_receipts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  receipt_code VARCHAR(50) NOT NULL UNIQUE,
  supplier_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  total_amount DECIMAL(16,2) NOT NULL DEFAULT 0,
  note VARCHAR(500) NULL,
  status ENUM('completed','cancelled') NOT NULL DEFAULT 'completed',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_wh_receipt_date (created_at),
  CONSTRAINT fk_wh_receipt_supplier FOREIGN KEY (supplier_id) REFERENCES warehouse_suppliers(id) ON DELETE SET NULL,
  CONSTRAINT fk_wh_receipt_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warehouse_receipt_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  receipt_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_cost DECIMAL(14,2) NOT NULL,
  line_total DECIMAL(16,2) NOT NULL,
  CONSTRAINT fk_wh_ri_receipt FOREIGN KEY (receipt_id) REFERENCES warehouse_receipts(id) ON DELETE CASCADE,
  CONSTRAINT fk_wh_ri_product FOREIGN KEY (product_id) REFERENCES warehouse_products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warehouse_sales (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_code VARCHAR(50) NOT NULL UNIQUE,
  customer_name VARCHAR(150) NULL,
  customer_phone VARCHAR(30) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  total_amount DECIMAL(16,2) NOT NULL DEFAULT 0,
  payment_method VARCHAR(40) NOT NULL DEFAULT 'cash',
  status ENUM('completed','cancelled') NOT NULL DEFAULT 'completed',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_wh_sales_date (created_at),
  CONSTRAINT fk_wh_sale_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warehouse_sale_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sale_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_price DECIMAL(14,2) NOT NULL,
  line_total DECIMAL(16,2) NOT NULL,
  CONSTRAINT fk_wh_si_sale FOREIGN KEY (sale_id) REFERENCES warehouse_sales(id) ON DELETE CASCADE,
  CONSTRAINT fk_wh_si_product FOREIGN KEY (product_id) REFERENCES warehouse_products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warehouse_rentals (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rental_code VARCHAR(50) NOT NULL UNIQUE,
  customer_name VARCHAR(150) NOT NULL,
  customer_phone VARCHAR(30) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  rented_at DATETIME NOT NULL,
  due_at DATETIME NOT NULL,
  returned_at DATETIME NULL,
  deposit_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  rental_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  extra_fee DECIMAL(14,2) NOT NULL DEFAULT 0,
  status ENUM('renting','returned','overdue','cancelled') NOT NULL DEFAULT 'renting',
  note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_wh_rental_status_due (status,due_at),
  CONSTRAINT fk_wh_rental_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warehouse_rental_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rental_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  hourly_rate DECIMAL(14,2) NOT NULL,
  hours_count DECIMAL(8,2) NOT NULL,
  line_total DECIMAL(16,2) NOT NULL,
  returned_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  return_condition ENUM('good','damaged','lost') NULL,
  CONSTRAINT fk_wh_rental_item_header FOREIGN KEY (rental_id) REFERENCES warehouse_rentals(id) ON DELETE CASCADE,
  CONSTRAINT fk_wh_rental_item_product FOREIGN KEY (product_id) REFERENCES warehouse_products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warehouse_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  actor_id BIGINT UNSIGNED NOT NULL,
  movement_type ENUM('receive','sale','rent','return','damage','lost','adjustment') NOT NULL,
  quantity INT NOT NULL,
  stock_after INT UNSIGNED NOT NULL,
  rented_after INT UNSIGNED NOT NULL,
  reference_code VARCHAR(50) NULL,
  note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_wh_movement_product_date (product_id,created_at),
  CONSTRAINT fk_wh_move_product FOREIGN KEY (product_id) REFERENCES warehouse_products(id) ON DELETE RESTRICT,
  CONSTRAINT fk_wh_move_user FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO warehouse_categories (name, description) VALUES
('Nước uống','Nước suối, nước điện giải và nước giải khát'),
('Đồ ăn','Bánh, snack và đồ ăn nhẹ'),
('Dụng cụ Pickleball','Vợt, bóng, lưới và phụ kiện'),
('Vật tư','Khăn, dụng cụ vệ sinh và bảo dưỡng');

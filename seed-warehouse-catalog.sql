-- Danh muc mau PickleHub: chay sau database.sql va migration-warehouse-full.sql.
-- Import file nay trong phpMyAdmin, chon dung database PickleHub.
-- INSERT IGNORE giup khong tao trung SKU/ma dich vu va khong ghi de du lieu da co.

INSERT IGNORE INTO warehouse_categories (name, description) VALUES
('Nước uống', 'Nước suối, nước điện giải và nước giải khát'),
('Đồ ăn', 'Bánh, snack và đồ ăn nhẹ'),
('Dụng cụ Pickleball', 'Vợt, bóng, lưới và phụ kiện'),
('Vật tư', 'Khăn, quấn cán và vật tư bảo dưỡng');

INSERT IGNORE INTO warehouse_products
(sku, name, category_id, unit, cost_price, sale_price, rent_hour_price, stock_quantity, rented_quantity, min_stock, allow_sale, allow_rent, is_active, description)
SELECT 'NUOC001', 'Nước suối Aquafina', id, 'chai', 0, 0, 0, 0, 0, 10, 1, 0, 1, 'Nước suối đóng chai. Cập nhật giá và nhập tồn kho thực tế.'
FROM warehouse_categories WHERE name = 'Nước uống' LIMIT 1;

INSERT IGNORE INTO warehouse_products
(sku, name, category_id, unit, cost_price, sale_price, rent_hour_price, stock_quantity, rented_quantity, min_stock, allow_sale, allow_rent, is_active, description)
SELECT 'NUOC002', 'Nước điện giải', id, 'chai', 0, 0, 0, 0, 0, 5, 1, 0, 1, 'Nước uống bù điện giải phục vụ người chơi.'
FROM warehouse_categories WHERE name = 'Nước uống' LIMIT 1;

INSERT IGNORE INTO warehouse_products
(sku, name, category_id, unit, cost_price, sale_price, rent_hour_price, stock_quantity, rented_quantity, min_stock, allow_sale, allow_rent, is_active, description)
SELECT 'SNACK001', 'Snack / đồ ăn nhẹ', id, 'gói', 0, 0, 0, 0, 0, 5, 1, 0, 1, 'Đồ ăn nhẹ bán tại quầy.'
FROM warehouse_categories WHERE name = 'Đồ ăn' LIMIT 1;

INSERT IGNORE INTO warehouse_products
(sku, name, category_id, unit, cost_price, sale_price, rent_hour_price, stock_quantity, rented_quantity, min_stock, allow_sale, allow_rent, is_active, description)
SELECT 'VOT001', 'Vợt Pickleball cho thuê', id, 'cái', 0, 0, 0, 0, 0, 2, 0, 1, 1, 'Vợt dùng cho thuê; nhập số lượng vợt thực tế trước khi cho thuê.'
FROM warehouse_categories WHERE name = 'Dụng cụ Pickleball' LIMIT 1;

INSERT IGNORE INTO warehouse_products
(sku, name, category_id, unit, cost_price, sale_price, rent_hour_price, stock_quantity, rented_quantity, min_stock, allow_sale, allow_rent, is_active, description)
SELECT 'BONG001', 'Bóng Pickleball', id, 'quả', 0, 0, 0, 0, 0, 10, 1, 0, 1, 'Bóng Pickleball bán theo quả.'
FROM warehouse_categories WHERE name = 'Dụng cụ Pickleball' LIMIT 1;

INSERT IGNORE INTO warehouse_products
(sku, name, category_id, unit, cost_price, sale_price, rent_hour_price, stock_quantity, rented_quantity, min_stock, allow_sale, allow_rent, is_active, description)
SELECT 'QUAN001', 'Quấn cán vợt', id, 'cuộn', 0, 0, 0, 0, 0, 5, 1, 0, 1, 'Phụ kiện thay thế cho vợt.'
FROM warehouse_categories WHERE name = 'Vật tư' LIMIT 1;

INSERT IGNORE INTO warehouse_products
(sku, name, category_id, unit, cost_price, sale_price, rent_hour_price, stock_quantity, rented_quantity, min_stock, allow_sale, allow_rent, is_active, description)
SELECT 'KHAN001', 'Khăn thể thao', id, 'cái', 0, 0, 0, 0, 0, 3, 1, 0, 1, 'Khăn thể thao bán tại quầy.'
FROM warehouse_categories WHERE name = 'Vật tư' LIMIT 1;

-- Bổ sung dịch vụ nhân công khách có thể gọi trong lượt đặt sân.
-- Các dịch vụ nước/vợt/bóng hiện có trong bảng services được giữ nguyên.
INSERT IGNORE INTO services (code, name, unit, price, track_stock, is_active, description) VALUES
('NHATBONG', 'Dịch vụ nhặt bóng', 'giờ', 50000, 0, 1, 'Dịch vụ hỗ trợ nhặt bóng trong thời gian chơi; không theo dõi tồn kho.');

-- Luu y: cac san pham kho moi co ton = 0 va gia = 0.
-- Quan tri vien can kiem ke, nhap ton kho thuc te va cap nhat gia truoc khi ban/cho thue.
-- Dung INSERT IGNORE nen co the import lai ma khong tao trung hoac ghi de gia/ton kho.

<?php
declare(strict_types=1);

/**
 * Đồng bộ danh mục bán/cho thuê từ kho trung tâm sang danh mục khách gọi.
 * Mã dịch vụ dùng đúng SKU của warehouse_products để không tạo bản ghi trùng.
 */
function sync_warehouse_catalog_services(PDO $pdo): void
{
    static $synced = false;
    if ($synced) {
        return;
    }
    $synced = true;

    try {
        $pdo->exec(
            "INSERT INTO services (code, name, unit, price, track_stock, stock_quantity, stock_reserved, is_active, description)
             SELECT p.sku, LEFT(p.name, 120), LEFT(p.unit, 30),
                    CASE WHEN p.allow_sale = 1 THEN p.sale_price ELSE p.rent_hour_price END,
                    1, p.stock_quantity, p.rented_quantity, p.is_active,
                    LEFT(COALESCE(p.description, CONCAT('Sản phẩm kho · ', COALESCE(c.name, 'Khác'))), 1000)
             FROM warehouse_products p
             LEFT JOIN warehouse_categories c ON c.id = p.category_id
             WHERE (p.allow_sale = 1 OR p.allow_rent = 1) AND CHAR_LENGTH(p.sku) <= 30
             ON DUPLICATE KEY UPDATE
                name = VALUES(name), unit = VALUES(unit), price = VALUES(price),
                track_stock = 1, is_active = VALUES(is_active), description = VALUES(description)"
        );

        // Tồn khả dụng = tồn kho thực tế - dụng cụ đang cho thuê - hàng đang giữ cho đơn dịch vụ.
        $pdo->exec(
            "UPDATE services s
             INNER JOIN warehouse_products p ON p.sku = s.code
             SET s.stock_quantity = p.stock_quantity,
                 s.stock_reserved = LEAST(p.stock_quantity,
                    p.rented_quantity + COALESCE((
                        SELECT SUM(so.inventory_quantity)
                        FROM service_orders so
                        WHERE so.service_id = s.id AND so.status = 'pending'
                    ), 0)
                 ),
                 s.price = CASE WHEN p.allow_sale = 1 THEN p.sale_price ELSE p.rent_hour_price END,
                 s.is_active = p.is_active,
                 s.track_stock = 1
             WHERE p.allow_sale = 1 OR p.allow_rent = 1"
        );
    } catch (PDOException $exception) {
        // Giữ nguyên các dịch vụ thủ công nếu dự án chưa import bộ migration kho.
        if ((int) ($exception->errorInfo[1] ?? 0) !== 1146) {
            throw $exception;
        }
    }
}

function warehouse_service_image(string $code, string $name): ?string
{
    $byCode = [
        'NUOC001' => 'nuoc-suoi-aquafina.png',
        'NUOC002' => 'nuoc-dien-giai.png',
        'NUOC003' => 'coca-cola.png',
        'NUOC004' => 'tra-xanh-c2.png',
        'SNACK001' => 'snack-khoai-tay.png',
        'AN001' => 'banh-chocopie.png',
        'AN002' => 'mi-ly.png',
        'AN003' => 'thanh-nang-luong.png',
        'VOT001' => 'vot-pickleball.png',
        'BONG001' => 'bong-pickleball.png',
        'QUAN001' => 'quan-can-vot.png',
        'GIAY001' => 'giay-the-thao.png',
    ];
    if (isset($byCode[$code])) {
        return 'assets/images/' . $byCode[$code];
    }
    $name = mb_strtolower($name);
    $rules = [
        ['coca', 'coca-cola.png'], ['aquafina', 'nuoc-suoi-aquafina.png'],
        ['điện giải', 'nuoc-dien-giai.png'], ['c2', 'tra-xanh-c2.png'],
        ['snack', 'snack-khoai-tay.png'], ['chocopie', 'banh-chocopie.png'],
        ['mì', 'mi-ly.png'], ['thanh năng lượng', 'thanh-nang-luong.png'],
        ['giày', 'giay-the-thao.png'], ['vợt', 'vot-pickleball.png'],
        ['bóng', 'bong-pickleball.png'], ['quấn cán', 'quan-can-vot.png'],
    ];
    foreach ($rules as [$needle, $file]) {
        if (mb_strpos($name, $needle) !== false) {
            return 'assets/images/' . $file;
        }
    }
    return null;
}

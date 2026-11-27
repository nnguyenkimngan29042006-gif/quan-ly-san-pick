<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$arguments = array_slice($argv, 1);
if (in_array('--help', $arguments, true)) {
    fwrite(STDOUT, "Cách dùng: php scripts/migrate_pickleball_catalog.php [--dry-run | --apply]\n"
        . "Mặc định chỉ xem trước. --apply chuyển đổi đúng dữ liệu mẫu và giữ nguyên lịch sử.\n");
    exit(0);
}
foreach ($arguments as $argument) {
    if (!in_array($argument, ['--apply', '--dry-run'], true)) {
        fwrite(STDERR, "Tham số không hợp lệ. Dùng --help để xem cách sử dụng.\n");
        exit(2);
    }
}
if (in_array('--apply', $arguments, true) && in_array('--dry-run', $arguments, true)) {
    fwrite(STDERR, "Chỉ chọn một chế độ: --dry-run hoặc --apply.\n");
    exit(2);
}
$apply = in_array('--apply', $arguments, true);

require __DIR__ . '/../config/database.php';

$courtTemplates = [
    'SAN01' => [
        'name' => 'Sân 01',
        'court_type' => 'Trong nhà',
        'notes' => 'Mặt sân thảm, phù hợp luyện tập và giao lưu.',
        'new_name' => 'Sân pickleball 01',
        'new_type' => 'Pickleball trong nhà',
        'new_notes' => 'Mặt sân cứng, phù hợp luyện tập và giao lưu pickleball.',
    ],
    'SAN02' => [
        'name' => 'Sân 02',
        'court_type' => 'Trong nhà',
        'notes' => 'Mặt sân thảm, phù hợp luyện tập và giao lưu.',
        'new_name' => 'Sân pickleball 02',
        'new_type' => 'Pickleball trong nhà',
        'new_notes' => 'Mặt sân cứng, phù hợp luyện tập và giao lưu pickleball.',
    ],
    'SAN03' => [
        'name' => 'Sân 03',
        'court_type' => 'Trong nhà cao cấp',
        'notes' => 'Không gian thoáng, hệ thống chiếu sáng đầy đủ.',
        'new_name' => 'Sân pickleball 03',
        'new_type' => 'Pickleball trong nhà cao cấp',
        'new_notes' => 'Không gian thoáng, hệ thống chiếu sáng đầy đủ.',
    ],
];
$serviceTemplates = [
    'VOT' => [
        'name' => 'Thuê vợt',
        'description' => 'Mượn vợt tại quầy và trả sau buổi chơi.',
        'new_name' => 'Thuê vợt pickleball',
        'new_description' => 'Mượn vợt pickleball tại quầy và trả sau buổi chơi.',
    ],
    'CAU' => [
        'name' => 'Quả cầu lông',
        'description' => 'Gọi thêm cầu trong buổi chơi.',
        'new_name' => 'Bóng pickleball',
        'new_description' => 'Gọi thêm bóng pickleball trong buổi chơi.',
    ],
];

$changes = [];
$skipped = 0;
try {
    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        'SELECT id, code, name, court_type, notes FROM courts WHERE code IN (?, ?, ?) ORDER BY code FOR UPDATE'
    );
    $statement->execute(array_keys($courtTemplates));
    $courtUpdate = $pdo->prepare('UPDATE courts SET name = ?, court_type = ?, notes = ? WHERE id = ?');
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $court) {
        if (!isset($courtTemplates[$court['code']])) {
            $skipped++;
            continue;
        }
        $template = $courtTemplates[$court['code']];
        if ($court['name'] !== $template['name']
            || $court['court_type'] !== $template['court_type']
            || $court['notes'] !== $template['notes']) {
            $skipped++;
            continue;
        }
        if ($apply) {
            $courtUpdate->execute([
                $template['new_name'], $template['new_type'], $template['new_notes'], (int) $court['id'],
            ]);
        }
        $changes[] = $court['code'] . ' (id ' . (int) $court['id'] . '): ' . $template['new_name'];
    }

    // Lock catalog rows before checking orders so new service requests cannot
    // change the stock decision while the conversion is in progress.
    $statement = $pdo->prepare(
        'SELECT id, code, name, description, track_stock, stock_quantity, stock_reserved
         FROM services WHERE code IN (?, ?) ORDER BY code FOR UPDATE'
    );
    $statement->execute(array_keys($serviceTemplates));
    $serviceUpdate = $pdo->prepare(
        'UPDATE services SET name = ?, description = ?, track_stock = ? WHERE id = ?'
    );
    $orderCount = $pdo->prepare('SELECT COUNT(*) FROM service_orders WHERE service_id = ?');
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $service) {
        if (!isset($serviceTemplates[$service['code']])) {
            $skipped++;
            continue;
        }
        $template = $serviceTemplates[$service['code']];
        $originalDemo = $service['name'] === $template['name']
            && $service['description'] === $template['description'];
        $convertedDemo = $service['name'] === $template['new_name']
            && $service['description'] === $template['new_description'];
        if (!$originalDemo && !$convertedDemo) {
            $skipped++;
            continue;
        }

        $trackStock = (int) $service['track_stock'];
        if ($service['code'] === 'CAU'
            && (int) $service['stock_quantity'] === 0
            && (int) $service['stock_reserved'] === 0) {
            $orderCount->execute([(int) $service['id']]);
            if ((int) $orderCount->fetchColumn() === 0) {
                $trackStock = 1;
            }
        }
        if ($convertedDemo && $trackStock === (int) $service['track_stock']) {
            $skipped++;
            continue;
        }
        if ($apply) {
            $serviceUpdate->execute([
                $template['new_name'], $template['new_description'], $trackStock, (int) $service['id'],
            ]);
        }
        $changes[] = $service['code'] . ' (id ' . (int) $service['id'] . '): ' . $template['new_name']
            . ($trackStock !== (int) $service['track_stock'] ? ' · bật theo dõi kho, tồn kho vẫn là 0' : '');
    }

    if ($apply) {
        $pdo->commit();
    } else {
        $pdo->rollBack();
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Không thể chuyển đổi danh mục. Giao dịch đã được hoàn tác.\n");
    exit(1);
}

fwrite(STDOUT, $apply ? "Đã áp dụng chuyển đổi danh mục pickleball.\n" : "Xem trước: chưa thay đổi dữ liệu. Dùng --apply để áp dụng.\n");
foreach ($changes as $change) {
    fwrite(STDOUT, '- ' . $change . "\n");
}
fwrite(STDOUT, 'Số bản ghi ' . ($apply ? 'đã cập nhật' : 'dự kiến cập nhật') . ': ' . count($changes) . ".\n");
if ($skipped > 0) {
    fwrite(STDOUT, 'Bỏ qua ' . $skipped . " bản ghi đã chuyển đổi hoặc không còn đúng dữ liệu mẫu.\n");
}
if (!$changes) {
    fwrite(STDOUT, "Không có dữ liệu mẫu cần chuyển đổi.\n");
}

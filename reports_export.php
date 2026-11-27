<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();
require_once __DIR__ . '/includes/report_data.php';

$filters = report_filters($_GET);
$report = report_load($pdo, $filters);
$summary = ($_GET['format'] ?? '') === 'summary';
$methodNames = ['cash' => 'Tiền mặt', 'transfer' => 'Chuyển khoản', 'card' => 'Thẻ', 'other' => 'Khác'];

function csv_text(?string $value): string
{
    $text = (string) $value;
    return preg_match('/^[\s]*[=+\-@]/u', $text) ? "'" . $text : $text;
}

$kind = $summary ? 'tong-hop-' . ($filters['group'] === 'month' ? 'thang' : 'ngay') : 'chi-tiet';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="doanh-thu-' . $kind . '-' . $filters['start_date'] . '-den-' . $filters['end_date'] . '.csv"');
$output = fopen('php://output', 'wb');
fwrite($output, "\xEF\xBB\xBF");
if ($summary) {
    fputcsv($output, [$filters['group'] === 'month' ? 'Tháng' : 'Ngày', 'Số giao dịch', 'Doanh thu (VND)']);
    foreach ($report['buckets'] as $bucket) {
        fputcsv($output, [
            report_period_label($bucket['period'], $filters['group']),
            $bucket['count'],
            number_format($bucket['amount_cents'] / 100, 2, '.', ''),
        ]);
    }
    fputcsv($output, ['Tổng cộng', count($report['payments']), number_format($report['total'], 2, '.', '')]);
} else {
    fputcsv($output, ['Mã thanh toán', 'Mã lượt đặt', 'Ngày thu', 'Ngày đặt sân', 'Mã sân', 'Tên sân', 'Khách hàng', 'Phương thức', 'Mã giao dịch', 'Người ghi nhận', 'Số tiền (VND)']);
    foreach ($report['payments'] as $payment) {
        fputcsv($output, [
            $payment['id'], $payment['booking_id'], $payment['paid_at'], $payment['booking_start'],
            csv_text($payment['court_code']), csv_text($payment['court_name']),
            csv_text($payment['customer_name']), $methodNames[$payment['method']] ?? 'Khác',
            csv_text($payment['reference']), csv_text($payment['staff_name']), $payment['amount'],
        ]);
    }
}
fclose($output);
exit;

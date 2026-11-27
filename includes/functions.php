<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pickleball_icon(int $size = 32): string
{
    static $version = null;
    $version ??= (int) filemtime(__DIR__ . '/../assets/images/pickleball.svg');
    return '<img class="sport-icon" src="assets/images/pickleball.svg?v=' . $version . '" width="' . $size . '" height="' . $size . '" alt="">';
}


function court_illustration(int $courtId = 1): array
{
    static $photos = null;
    if ($photos === null) {
        $file = __DIR__ . '/../assets/images/courts/credits.json';
        $decoded = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $photos = is_array($decoded) ? array_values($decoded) : [];
    }
    // All courts belong to one venue and share its illustration.
    $photo = $photos[0] ?? [];
    $filename = (string) ($photo['file'] ?? '');
    if (!preg_match('/^pickleball-(?:court-[123]|venue-3-courts)[.](?:webp|jpg|png)$/D', $filename) || !is_file(__DIR__ . '/../assets/images/courts/' . $filename)) {
        return ['src' => 'assets/images/pickleball-court.svg', 'author' => '', 'license' => '', 'source' => '', 'license_url' => ''];
    }
    return [
        'src' => 'assets/images/courts/' . $filename,
        'author' => (string) ($photo['author'] ?? ''),
        'license' => (string) ($photo['license'] ?? ''),
        'source' => preg_match('~^https://commons[.]wikimedia[.]org/~', (string) ($photo['source'] ?? '')) ? (string) $photo['source'] : '',
        'license_url' => preg_match('~^https://creativecommons[.]org/~', (string) ($photo['license_url'] ?? '')) ? (string) $photo['license_url'] : '',
    ];
}

function court_photo_credit(array $photo): string
{
    $credit = 'Ảnh minh họa';
    if ($photo['author'] !== '') {
        $credit .= ' · ' . e($photo['author']);
    }
    if ($photo['source'] !== '') {
        $credit = '<a href="' . e($photo['source']) . '" target="_blank" rel="noopener noreferrer">' . $credit . '</a>';
    }
    if ($photo['license'] !== '') {
        $license = e($photo['license']);
        if ($photo['license_url'] !== '') {
            $license = '<a href="' . e($photo['license_url']) . '" target="_blank" rel="noopener noreferrer">' . $license . '</a>';
        }
        $credit .= ' · ' . $license;
    }
    if ($photo['source'] !== '') {
        $credit .= ' · Đã cắt/thu nhỏ';
    }
    return $credit;
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $submitted = $_POST['_csrf'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(419);
        exit('Phiên biểu mẫu đã hết hạn. Hãy quay lại và thử lại.');
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    $flash = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    return is_array($flash) ? $flash : null;
}

function format_money(int|float|string|null $amount): string
{
    return number_format((float) $amount, 0, ',', '.') . ' ₫';
}

function format_datetime(string|null $value, string $format = 'd/m/Y H:i'): string
{
    if ($value === null || $value === '') {
        return '—';
    }

    $timestamp = strtotime($value);
    return $timestamp === false ? '—' : date($format, $timestamp);
}

function valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

/** Midnight closes the start date's playing day; later overnight times are never allowed. */
function booking_range_minutes(DateTimeImmutable $start, DateTimeImmutable $end): int
{
    $day = $start->setTime(0, 0);
    $midnightClosing = CLOSING_TIME === '24:00' && $end == $day->modify('+1 day');
    if ($start->format('Y-m-d') !== $end->format('Y-m-d') && !$midnightClosing) {
        throw new RuntimeException('Giờ kết thúc phải trong ngày chơi hoặc đúng 00:00 ngày kế tiếp (24:00).');
    }
    if (!in_array($start->format('i'), ['00', '30'], true) || !in_array($end->format('i'), ['00', '30'], true)) {
        throw new RuntimeException('Hãy chọn giờ ở mốc :00 hoặc :30.');
    }
    $minutes = (int) (($end->getTimestamp() - $start->getTimestamp()) / 60);
    if ($minutes < 30 || $minutes % 30 !== 0) {
        throw new RuntimeException('Thời lượng đặt tối thiểu 30 phút, theo bước 30 phút.');
    }
    $opening = $day->modify('+' . ((int) substr(OPENING_TIME, 0, 2) * 60 + (int) substr(OPENING_TIME, 3, 2)) . ' minutes');
    $closing = $day->modify('+' . ((int) substr(CLOSING_TIME, 0, 2) * 60 + (int) substr(CLOSING_TIME, 3, 2)) . ' minutes');
    if ($start < $opening || $end > $closing) {
        throw new RuntimeException('Giờ hoạt động: ' . OPENING_TIME . '–' . CLOSING_TIME . '.');
    }
    return $minutes;
}

/** Show the closing midnight as 24:00 on the date where play started. */
function format_booking_end_time(string $startValue, string $endValue): string
{
    $start = strtotime($startValue);
    $end = strtotime($endValue);
    if ($start === false || $end === false) {
        return '—';
    }
    if (date('H:i:s', $end) === '00:00:00'
        && date('Y-m-d', $end) === date('Y-m-d', strtotime('+1 day', $start))) {
        return '24:00';
    }
    return date(date('Y-m-d', $start) === date('Y-m-d', $end) ? 'H:i' : 'd/m/Y H:i', $end);
}

function booking_default_range(string $selectedDate, DateTimeImmutable $now): array
{
    $openingMinutes = (int) substr(OPENING_TIME, 0, 2) * 60 + (int) substr(OPENING_TIME, 3, 2);
    $closingMinutes = (int) substr(CLOSING_TIME, 0, 2) * 60 + (int) substr(CLOSING_TIME, 3, 2);
    $preferredMinutes = max($openingMinutes, 8 * 60);
    $slotMinutes = $preferredMinutes;
    if ($selectedDate === $now->format('Y-m-d')) {
        $clockMinutes = (int) $now->format('H') * 60 + (int) $now->format('i');
        $slotMinutes = max($preferredMinutes, (int) ceil(($clockMinutes + 1) / 30) * 30);
        if ($slotMinutes + 30 > $closingMinutes) {
            $selectedDate = $now->modify('+1 day')->format('Y-m-d');
            $slotMinutes = $preferredMinutes;
        }
    }
    $day = new DateTimeImmutable($selectedDate . ' 00:00:00', $now->getTimezone());
    return [
        'date' => $selectedDate,
        'start_at' => $day->modify('+' . $slotMinutes . ' minutes')->format('Y-m-d\TH:i'),
        'end_at' => $day->modify('+' . ($slotMinutes + 30) . ' minutes')->format('Y-m-d\TH:i'),
    ];
}

function booking_status_label(string $status): string
{
    return match ($status) {
        'awaiting_payment' => 'Chờ thanh toán',
        'pending' => 'Chờ xác nhận',
        'expired' => 'Hết hạn thanh toán',
        'confirmed' => 'Đã xác nhận',
        'completed' => 'Đã hoàn thành',
        'cancelled' => 'Đã hủy',
        default => 'Không xác định',
    };
}

function booking_status_class(string $status): string
{
    return match ($status) {
        'awaiting_payment' => 'info',
        'pending' => 'warning',
        'expired' => 'secondary',
        'confirmed' => 'primary',
        'completed' => 'success',
        'cancelled' => 'secondary',
        default => 'secondary',
    };
}

function payment_status_label(float $paid, float $total): string
{
    if ($paid <= 0) {
        return 'Chưa thanh toán';
    }
    return $paid + 0.009 >= $total ? 'Đã thanh toán' : 'Thanh toán một phần';
}

function payment_status_class(float $paid, float $total): string
{
    if ($paid <= 0) {
        return 'danger';
    }
    return $paid + 0.009 >= $total ? 'success' : 'warning';
}

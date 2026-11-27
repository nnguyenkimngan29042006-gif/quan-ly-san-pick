<?php
declare(strict_types=1);

function booking_draft_has_range(array $input): bool
{
    return array_key_exists('start_at', $input) || array_key_exists('end_at', $input);
}

function booking_draft_fields(array $input): array
{
    return [
        'court_id' => filter_var($input['court_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0,
        'start_at' => is_string($input['start_at'] ?? null) ? substr($input['start_at'], 0, 16) : '',
        'end_at' => is_string($input['end_at'] ?? null) ? substr($input['end_at'], 0, 16) : '',
    ];
}

function booking_draft_validate(PDO $pdo, array $input): array
{
    expire_unpaid_bookings($pdo);
    $draft = booking_draft_fields($input);
    $startInput = is_string($input['start_at'] ?? null) ? $input['start_at'] : '';
    $endInput = is_string($input['end_at'] ?? null) ? $input['end_at'] : '';
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D', $startInput)
        || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D', $endInput)) {
        throw new RuntimeException('Ngày giờ đã chọn không hợp lệ. Hãy chọn lại trên lịch sân.');
    }
    $start = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $startInput);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $endInput);
    if ($draft['court_id'] < 1 || !$start || !$end
        || $start->format('Y-m-d\TH:i') !== $startInput || $end->format('Y-m-d\TH:i') !== $endInput) {
        throw new RuntimeException('Lựa chọn sân hoặc ngày giờ không hợp lệ. Hãy chọn lại trên lịch sân.');
    }
    if ($start <= new DateTimeImmutable('now')) {
        throw new RuntimeException('Khung giờ bạn chọn đã qua. Hãy chọn một khung giờ trong tương lai.');
    }
    if (isset($input['date']) && (!is_string($input['date']) || $input['date'] !== $start->format('Y-m-d'))) {
        throw new RuntimeException('Ngày chơi không khớp với khung giờ đã chọn. Hãy chọn lại trên lịch sân.');
    }
    booking_range_minutes($start, $end);
    $statement = $pdo->prepare('SELECT id FROM courts WHERE id = ? AND is_active = 1');
    $statement->execute([$draft['court_id']]);
    if (!$statement->fetchColumn()) {
        throw new RuntimeException('Sân đã tạm ngừng hoặc không còn tồn tại. Hãy chọn sân khác.');
    }
    $statement = $pdo->prepare("SELECT id FROM bookings WHERE court_id = ? AND status NOT IN ('cancelled', 'expired') AND start_at < ? AND end_at > ? LIMIT 1");
    $statement->execute([$draft['court_id'], $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
    if ($statement->fetchColumn()) {
        throw new RuntimeException('Khung giờ này đã có người đặt. Hãy chọn khung giờ khác trên lịch sân.');
    }
    $draft['date'] = $start->format('Y-m-d');
    return $draft;
}

function booking_draft_save(array $draft): void
{
    $_SESSION['booking_draft'] = [
        'fields' => booking_draft_fields($draft),
        'expires_at' => time() + 30 * 60,
    ];
}

function booking_draft_clear(): void
{
    unset($_SESSION['booking_draft']);
}

function booking_draft_after_login(PDO $pdo, array $user): string
{
    $saved = $_SESSION['booking_draft'] ?? null;
    booking_draft_clear();
    if (($user['role'] ?? '') !== 'customer' || !is_array($saved)) {
        return user_home($user);
    }
    if (!is_int($saved['expires_at'] ?? null) || $saved['expires_at'] <= time() || !is_array($saved['fields'] ?? null)) {
        set_flash('warning', 'Lựa chọn sân đã hết hạn sau 30 phút. Vui lòng chọn lại khung giờ trên lịch sân.');
        return 'explore.php';
    }
    try {
        $draft = booking_draft_validate($pdo, $saved['fields']);
        return 'reserve.php?' . http_build_query($draft, '', '&', PHP_QUERY_RFC3986);
    } catch (PDOException $exception) {
        error_log('Booking draft check failed: ' . $exception->getMessage());
        set_flash('warning', 'Chưa thể kiểm tra lại khung giờ đã chọn. Vui lòng chọn lại trên lịch sân.');
    } catch (RuntimeException $exception) {
        set_flash('warning', $exception->getMessage());
    }
    return 'explore.php';
}

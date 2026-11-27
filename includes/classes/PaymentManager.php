<?php
declare(strict_types=1);

/** Ảnh chuyển khoản, duyệt tiền và ghi nhận khoản thu của lượt đặt sân. */
final class PaymentManager
{
    public static function proofStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Chờ duyệt thanh toán',
            'approved' => 'Đã duyệt',
            'rejected' => 'Đã từ chối',
            default => 'Không xác định',
        };
    }
    
    public static function proofStatusClass(string $status): string
    {
        return match ($status) {
            'pending' => 'warning',
            'approved' => 'success',
            'rejected' => 'danger',
            default => 'secondary',
        };
    }
    
    public static function transferReference(int $bookingId): string
    {
        return 'SAN' . $bookingId;
    }
    
    public static function pendingProof(PDO $pdo, int $bookingId): ?array
    {
        $statement = $pdo->prepare("SELECT * FROM payment_proofs WHERE booking_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
        $statement->execute([$bookingId]);
        $proof = $statement->fetch();
        return $proof ?: null;
    }
    
    public static function proofHistory(PDO $pdo, int $bookingId): array
    {
        $statement = $pdo->prepare('SELECT pp.*, u.full_name AS reviewer_name FROM payment_proofs pp LEFT JOIN users u ON u.id = pp.reviewed_by WHERE pp.booking_id = ? ORDER BY pp.id DESC');
        $statement->execute([$bookingId]);
        return $statement->fetchAll();
    }
    
    public static function assertActor(PDO $pdo, array $actor, array $booking, bool $staffOnly = false): void
    {
        $statement = $pdo->prepare('SELECT id, role, customer_id, is_active FROM users WHERE id = ?');
        $statement->execute([(int) ($actor['id'] ?? 0)]);
        $account = $statement->fetch();
        if (!$account || (int) $account['is_active'] !== 1) {
            throw new RuntimeException('Tài khoản đã bị khóa hoặc không còn tồn tại.');
        }
        if ($staffOnly) {
            if ($account['role'] !== 'admin') {
                throw new RuntimeException('Chỉ quản trị viên được duyệt thanh toán sân.');
            }
        } elseif ($account['role'] !== 'customer' || (int) ($account['customer_id'] ?? 0) < 1
            || (int) $account['customer_id'] !== (int) $booking['customer_id']) {
            throw new RuntimeException('Không tìm thấy lượt đặt sân của bạn.');
        }
    }
    
    public static function storeProofImage(array $upload): array
    {
        $uploadError = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($uploadError !== UPLOAD_ERR_OK) {
            throw new RuntimeException(match ($uploadError) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ảnh thanh toán quá lớn. Hãy chọn ảnh không quá 5 MB.',
                UPLOAD_ERR_NO_FILE => 'Vui lòng chọn ảnh chuyển khoản để gửi quản lý.',
                default => 'Không tải được ảnh thanh toán. Hãy chọn lại ảnh và thử lại.',
            });
        }
        $temporaryPath = is_string($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : '';
        if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
            throw new RuntimeException('Tệp ảnh tải lên không hợp lệ.');
        }
        $size = filesize($temporaryPath);
        if ($size === false || $size < 1 || $size > 5 * 1024 * 1024) {
            throw new RuntimeException('Ảnh thanh toán phải có dung lượng từ 1 byte đến 5 MB.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $dimensions = @getimagesize($temporaryPath);
        if (!is_string($mime) || !isset($types[$mime]) || !$dimensions || ($dimensions['mime'] ?? '') !== $mime) {
            throw new RuntimeException('Chỉ nhận ảnh JPG, PNG hoặc WebP hợp lệ. Không gửi PDF hay tệp khác.');
        }
        [$width, $height] = $dimensions;
        if ($width < 1 || $height < 1 || $width > 6000 || $height > 6000 || $width * $height > 8000000) {
            throw new RuntimeException('Ảnh có kích thước quá lớn. Hãy dùng ảnh tối đa 8 triệu điểm ảnh và mỗi chiều không quá 6.000.');
        }
        $imageHash = hash_file('sha256', $temporaryPath);
        if ($imageHash === false) {
            throw new RuntimeException('Chưa thể đọc ảnh thanh toán. Hãy thử lại.');
        }
        $directory = dirname(__DIR__, 2) . '/storage/payment-proofs';
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Chưa thể lưu ảnh thanh toán. Vui lòng liên hệ quản lý.');
        }
        // Never serve this directory directly: image access goes through payment_proof_image.php.
        $filename = bin2hex(random_bytes(16)) . '.' . $types[$mime];
        $path = $directory . '/' . $filename;
        $source = null;
        $canvas = null;
        try {
            if (extension_loaded('gd') && function_exists('imagecreatefromstring')) {
                $bytes = file_get_contents($temporaryPath);
                $source = $bytes === false ? false : @imagecreatefromstring($bytes);
                if (!$source) {
                    throw new RuntimeException('Ảnh không đọc được. Hãy chọn ảnh chuyển khoản khác.');
                }
                $scale = min(1, 2000 / max($width, $height));
                $outputWidth = max(1, (int) floor($width * $scale));
                $outputHeight = max(1, (int) floor($height * $scale));
                $canvas = imagecreatetruecolor($outputWidth, $outputHeight);
                if (!$canvas) {
                    throw new RuntimeException('Chưa thể xử lý ảnh thanh toán. Hãy thử ảnh nhỏ hơn.');
                }
                imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
                imagecopyresampled($canvas, $source, 0, 0, 0, 0, $outputWidth, $outputHeight, $width, $height);
                $filename = pathinfo($filename, PATHINFO_FILENAME) . '.jpg';
                $path = $directory . '/' . $filename;
                if (!imagejpeg($canvas, $path, 90)) {
                    throw new RuntimeException('Chưa thể lưu ảnh thanh toán. Vui lòng liên hệ quản lý.');
                }
            } elseif (!move_uploaded_file($temporaryPath, $path)) {
                throw new RuntimeException('Chưa thể lưu ảnh thanh toán. Vui lòng liên hệ quản lý.');
            }
            return ['file_name' => $filename, 'path' => $path, 'image_sha256' => $imageHash];
        } catch (Throwable $exception) {
            if (is_file($path)) {
                @unlink($path);
            }
            throw $exception;
        } finally {
            if ($source instanceof GdImage) {
                imagedestroy($source);
            }
            if ($canvas instanceof GdImage) {
                imagedestroy($canvas);
            }
        }
    }
    
    public static function submitProof(PDO $pdo, int $bookingId, array $actor, array $input, array $upload): int
    {
        $amount = filter_var($input['amount'] ?? null, FILTER_VALIDATE_INT);
        $requestKey = is_string($input['request_key'] ?? null) ? $input['request_key'] : '';
        if ($bookingId < 1 || $amount === false || $amount < 1 || $amount > 9999999999 || !preg_match('/^[a-f0-9]{32}$/D', $requestKey)) {
            throw new RuntimeException('Số tiền chuyển khoản không hợp lệ. Hãy tải lại trang và nhập số tiền bằng đồng.');
        }
        $stored = null;
        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
            $statement->execute([$bookingId]);
            $booking = $statement->fetch();
            if (!$booking) {
                throw new RuntimeException('Không tìm thấy lượt đặt sân.');
            }
            self::assertActor($pdo, $actor, $booking);
            $statement = $pdo->prepare('SELECT * FROM payment_proofs WHERE request_key = ?');
            $statement->execute([$requestKey]);
            $previous = $statement->fetch();
            if ($previous) {
                if ((int) $previous['booking_id'] !== $bookingId || (int) $previous['submitted_by'] !== (int) $actor['id'] || (int) $previous['amount'] !== $amount) {
                    throw new RuntimeException('Biểu mẫu này đã được sử dụng. Hãy tải lại trang thanh toán.');
                }
                $pdo->commit();
                return (int) $previous['id'];
            }
            booking_assert_not_expired($pdo, $booking);
            if (booking_closed($booking['status'])) {
                throw new RuntimeException('Không thể gửi thanh toán cho lượt đặt đã hủy.');
            }
            if (self::pendingProof($pdo, $bookingId)) {
                throw new RuntimeException('Ảnh thanh toán trước đang chờ quản lý duyệt. Vui lòng theo dõi kết quả trước khi gửi thêm.');
            }
            $totals = booking_totals($pdo, $bookingId);
            if ($totals['due'] < 0.01 || $amount > $totals['due'] + 0.009) {
                throw new RuntimeException('Số tiền gửi vượt phần còn thanh toán (' . format_money($totals['due']) . ').');
            }
            $paidStmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE booking_id = ? FOR UPDATE');
            $paidStmt->execute([$bookingId]);
            $paidSoFar = (float)$paidStmt->fetchColumn();
            $serviceStmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM service_orders WHERE booking_id = ? AND status <> 'cancelled'");
            $serviceStmt->execute([$bookingId]);
            $serviceDue = (float)$serviceStmt->fetchColumn();
            $hoursBeforeStart = (strtotime((string)$booking['start_at']) - time()) / 3600;
            $requiredTotal = $hoursBeforeStart >= 48 ? ((float)$booking['total_amount'] * 0.5 + $serviceDue) : ((float)$booking['total_amount'] + $serviceDue);
            $minimumNow = max(0, $requiredTotal - $paidSoFar);
            if ($amount + 0.009 < $minimumNow) {
                throw new RuntimeException('Số tiền thanh toán tối thiểu lúc này là ' . format_money($minimumNow) . '. Đặt trước ít nhất 48 giờ cần thanh toán tối thiểu 50% tiền sân và toàn bộ dịch vụ; đặt gần hơn cần thanh toán đủ.');
            }
            $stored = self::storeProofImage($upload);
            booking_assert_not_expired($pdo, $booking);
            $statement = $pdo->prepare("INSERT INTO payment_proofs (booking_id, submitted_by, amount, file_name, image_sha256, request_key, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')");
            $statement->execute([$bookingId, (int) $actor['id'], $amount, $stored['file_name'], $stored['image_sha256'], $requestKey]);
            $id = (int) $pdo->lastInsertId();
            refresh_booking_payment_state($pdo, $booking);
            $pdo->commit();
            $stored = null;
            return $id;
        } catch (Throwable $exception) {
            booking_finish_failed_action($pdo, $exception);
            if ($stored !== null && is_file($stored['path'])) {
                @unlink($stored['path']);
            }
            throw $exception;
        }
    }
    
    public static function confirmBookingAfterPayment(PDO $pdo, array $booking): bool
    {
        return refresh_booking_payment_state($pdo, $booking);
    }
    
    public static function reviewProof(PDO $pdo, int $proofId, array $actor, string $action, string $note = ''): array
    {
        $note = trim($note);
        if ($proofId < 1 || !in_array($action, ['approve', 'reject'], true) || mb_strlen($note) > 500 || ($action === 'reject' && $note === '')) {
            throw new RuntimeException('Chọn thao tác hợp lệ và nhập lý do từ chối không quá 500 ký tự.');
        }
        $statement = $pdo->prepare('SELECT booking_id FROM payment_proofs WHERE id = ?');
        $statement->execute([$proofId]);
        $bookingId = (int) $statement->fetchColumn();
        if ($bookingId < 1) {
            throw new RuntimeException('Không tìm thấy ảnh thanh toán.');
        }
        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
            $statement->execute([$bookingId]);
            $booking = $statement->fetch();
            if (!$booking) {
                throw new RuntimeException('Không tìm thấy lượt đặt sân.');
            }
            self::assertActor($pdo, $actor, $booking, true);
            $statement = $pdo->prepare('SELECT * FROM payment_proofs WHERE id = ? AND booking_id = ? FOR UPDATE');
            $statement->execute([$proofId, $bookingId]);
            $proof = $statement->fetch();
            if (!$proof) {
                throw new RuntimeException('Không tìm thấy ảnh thanh toán.');
            }
            if (($proof['status'] === 'approved' && $action === 'approve') || ($proof['status'] === 'rejected' && $action === 'reject')) {
                $pdo->commit();
                return ['booking_id' => $bookingId, 'confirmed' => false, 'already_reviewed' => true];
            }
            if ($proof['status'] !== 'pending') {
                throw new RuntimeException('Ảnh thanh toán này đã được xử lý. Hãy tải lại trang.');
            }
            $confirmed = false;
            if ($action === 'approve') {
                booking_assert_not_expired($pdo, $booking);
            if (booking_closed($booking['status'])) {
                    throw new RuntimeException('Lượt đặt đã hủy. Không thể duyệt thanh toán; hãy từ chối ảnh và liên hệ khách.');
                }
                $totals = booking_totals($pdo, $bookingId);
                $amount = (float) $proof['amount'];
                if ($amount > $totals['due'] + 0.009 || $amount <= 0) {
                    throw new RuntimeException('Số tiền ảnh thanh toán vượt phần còn phải thu. Hãy kiểm tra lại, từ chối ảnh nếu thông tin không còn đúng.');
                }
                $statement = $pdo->prepare("INSERT INTO payments (booking_id, created_by, amount, method, reference, paid_at) VALUES (?, ?, ?, 'transfer', ?, NOW())");
                $statement->execute([$bookingId, (int) $actor['id'], $proof['amount'], self::transferReference($bookingId) . '-ANH' . $proofId]);
                $paymentId = (int) $pdo->lastInsertId();
                loyalty_award_payment($pdo, $paymentId);
                $statement = $pdo->prepare("UPDATE payment_proofs SET status = 'approved', payment_id = ?, reviewed_by = ?, review_note = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'");
                $statement->execute([$paymentId, (int) $actor['id'], $note ?: null, $proofId]);
                $confirmed = self::confirmBookingAfterPayment($pdo, $booking);
            } else {
                $statement = $pdo->prepare("UPDATE payment_proofs SET status = 'rejected', reviewed_by = ?, review_note = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'");
                $statement->execute([(int) $actor['id'], $note, $proofId]);
                refresh_booking_payment_state($pdo, $booking);
            }
            $pdo->commit();
            return ['booking_id' => $bookingId, 'confirmed' => $confirmed, 'already_reviewed' => false];
        } catch (Throwable $exception) {
            booking_finish_failed_action($pdo, $exception);
            throw $exception;
        }
    }
    
    public static function createManualPaymentRequest(int $bookingId): string
    {
        $requests = is_array($_SESSION['_manual_payment_requests'] ?? null) ? $_SESSION['_manual_payment_requests'] : [];
        foreach ($requests as $key => $request) {
            if (!is_array($request) || (int) ($request['expires_at'] ?? 0) < time()) {
                unset($requests[$key]);
            }
        }
        while (count($requests) >= 50) {
            array_shift($requests);
        }
        $key = bin2hex(random_bytes(16));
        $requests[$key] = ['booking_id' => $bookingId, 'expires_at' => time() + 1800];
        $_SESSION['_manual_payment_requests'] = $requests;
        return $key;
    }
    
    public static function verifyManualPaymentRequest(int $bookingId, string $requestKey): void
    {
        $request = $_SESSION['_manual_payment_requests'][$requestKey] ?? null;
        if (!preg_match('/^[a-f0-9]{32}$/D', $requestKey) || !is_array($request)
            || (int) ($request['booking_id'] ?? 0) !== $bookingId || (int) ($request['expires_at'] ?? 0) < time()) {
            throw new RuntimeException('Biểu mẫu thanh toán đã được xử lý hoặc hết hạn. Hãy tải lại chi tiết lượt đặt.');
        }
    }

    /**
     * Thu tiền trực tiếp do quản trị viên nhập. Khóa lượt đặt và cộng điểm trong
     * cùng transaction để tổng đã thu, trạng thái sân và điểm luôn khớp nhau.
     *
     * @return array{confirmed: bool, awarded_points: int}
     */
    public static function recordManualPayment(PDO $pdo, int $bookingId, array $actor, int $amount, string $method, string $reference, string $requestKey): array
    {
        $reference = trim($reference);
        if ($bookingId < 1 || $amount < 1 || $amount > 9999999999
            || !in_array($method, ['cash', 'transfer', 'card', 'other'], true)
            || mb_strlen($reference) > 120) {
            throw new RuntimeException('Thông tin thanh toán không hợp lệ.');
        }
        self::verifyManualPaymentRequest($bookingId, $requestKey);
        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
            $statement->execute([$bookingId]);
            $booking = $statement->fetch();
            if (!$booking || booking_closed($booking['status'])) {
                throw new RuntimeException('Không thể thanh toán cho lượt đặt này.');
            }
            self::assertActor($pdo, $actor, $booking, true);
            booking_assert_not_expired($pdo, $booking);
            if (self::pendingProof($pdo, $bookingId)) {
                throw new RuntimeException('Khách có ảnh chuyển khoản đang chờ duyệt. Hãy xử lý ảnh trước khi ghi nhận khoản thu khác.');
            }
            $totals = booking_totals($pdo, $bookingId);
            if ($amount > $totals['due'] + 0.009) {
                throw new RuntimeException('Số tiền vượt quá phần còn phải thu (' . format_money(max(0, $totals['due'])) . ').');
            }
            $statement = $pdo->prepare('INSERT INTO payments (booking_id, created_by, amount, method, reference, paid_at) VALUES (?, ?, ?, ?, ?, NOW())');
            $statement->execute([$bookingId, (int) $actor['id'], $amount, $method, $reference ?: null]);
            $paymentId = (int) $pdo->lastInsertId();
            $awardedPoints = loyalty_award_payment($pdo, $paymentId);
            $confirmed = self::confirmBookingAfterPayment($pdo, $booking);
            $pdo->commit();
            unset($_SESSION['_manual_payment_requests'][$requestKey]);
            return ['confirmed' => $confirmed, 'awarded_points' => $awardedPoints];
        } catch (Throwable $exception) {
            booking_finish_failed_action($pdo, $exception);
            throw $exception;
        }
    }
}

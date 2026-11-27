<?php
require_once __DIR__ . '/bootstrap.php';
require_customer();
$user = current_user();
$customerId = (int)$user['customer_id'];
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $courtId = filter_var($_POST['court_id'] ?? null, FILTER_VALIDATE_INT);
        $month = (string)($_POST['month_key'] ?? '');
        $days = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['weekdays'] ?? [])), fn($d)=>$d>=1&&$d<=7)));
        $startTime = (string)($_POST['start_time'] ?? '');
        $endTime = (string)($_POST['end_time'] ?? '');
        if (!$courtId || !preg_match('/^\d{4}-\d{2}$/D',$month) || !$days || !preg_match('/^([01]\d|2[0-3]):(00|30)$/D',$startTime) || !preg_match('/^([01]\d|2[0-3]):(00|30)$/D',$endTime)) throw new RuntimeException('Vui lòng chọn sân, tháng, ngày trong tuần và giờ hợp lệ.');
        $monthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $month.'-01');
        $nowMonth = new DateTimeImmutable(date('Y-m-01'));
        if (!$monthDate || $monthDate < $nowMonth || $monthDate > $nowMonth->modify('+12 months')) throw new RuntimeException('Chỉ được chọn tháng hiện tại hoặc trong 12 tháng tiếp theo.');
        $startClock = DateTimeImmutable::createFromFormat('!H:i',$startTime); $endClock = DateTimeImmutable::createFromFormat('!H:i',$endTime);
        if (!$startClock || !$endClock || $endClock <= $startClock) throw new RuntimeException('Giờ kết thúc phải sau giờ bắt đầu.');
        $pdo->beginTransaction();
        $cs=$pdo->prepare('SELECT id,hourly_rate,is_active FROM courts WHERE id=? FOR UPDATE');$cs->execute([$courtId]);$court=$cs->fetch();
        if(!$court || !(int)$court['is_active']) throw new RuntimeException('Sân không hoạt động.');
        $customer=$pdo->prepare('SELECT id FROM customers WHERE id=?');$customer->execute([$customerId]);if(!$customer->fetchColumn())throw new RuntimeException('Không tìm thấy hồ sơ khách hàng.');
        $groupCode='THANG'.strtoupper(bin2hex(random_bytes(4)));
        $deadline = $monthDate->format('Y-m') === date('Y-m') ? date('Y-m-d H:i:s',strtotime('+3 days')) : date('Y-m-d H:i:s',strtotime('+3 days'));
        $g=$pdo->prepare("INSERT INTO monthly_groups(customer_id,court_id,month_key,group_code,total_amount,status,payment_deadline_at) VALUES(?,?,?,?,0,'awaiting_payment',?)");$g->execute([$customerId,$courtId,$month,$groupCode,$deadline]);$groupId=(int)$pdo->lastInsertId();
        $cursor=$monthDate; $last=$monthDate->modify('last day of this month'); $created=[]; $total=0;
        while($cursor<=$last){
            $weekday=(int)$cursor->format('N');
            if(in_array($weekday,$days,true) && ($cursor->format('Y-m-d')>date('Y-m-d') || ($cursor->format('Y-m-d')===date('Y-m-d') && $startTime>date('H:i')))){
                $a=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$cursor->format('Y-m-d').' '.$startTime);
                $b=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$cursor->format('Y-m-d').' '.$endTime);
                if($a && $b){
                    $open=DateTimeImmutable::createFromFormat('!H:i',OPENING_TIME); $close=DateTimeImmutable::createFromFormat('!H:i','23:59');
                    if($a->format('H:i') < OPENING_TIME || $b->format('H:i') > '24:00') throw new RuntimeException('Buổi chơi phải nằm trong giờ hoạt động của sân.');
                    $conf=$pdo->prepare("SELECT id FROM bookings WHERE court_id=? AND status NOT IN('cancelled','expired') AND start_at<? AND end_at>? LIMIT 1 FOR UPDATE");$conf->execute([$courtId,$b->format('Y-m-d H:i:s'),$a->format('Y-m-d H:i:s')]);
                    if($conf->fetchColumn()) throw new RuntimeException('Có buổi bị trùng vào ngày '.$cursor->format('d/m/Y').'. Không tạo lịch tháng dở dang.');
                    $membership=booking_membership($pdo,$customerId,true);$price=booking_price_for_range((string)$court['hourly_rate'],$a,$b,$membership);$total+=(float)$price['total_amount'];
                    $ins=$pdo->prepare("INSERT INTO bookings(customer_id,court_id,created_by,booking_source,start_at,end_at,status,payment_deadline_at,hourly_rate,membership_tier,discount_percent,subtotal_amount,discount_amount,total_amount,notes) VALUES(?,?,?,'customer',?,?,'awaiting_payment',?,?, ?,?,?,?,?,?)");
                    $ins->execute([$customerId,$courtId,(int)$user['id'],$a->format('Y-m-d H:i:s'),$b->format('Y-m-d H:i:s'),$deadline,(string)$court['hourly_rate'],$price['membership_tier'],$price['discount_percent'],$price['subtotal_amount'],$price['discount_amount'],$price['total_amount'],'Lịch cố định '.$month]);
                    $bookingId=(int)$pdo->lastInsertId();$link=$pdo->prepare('INSERT INTO monthly_group_bookings(group_id,booking_id) VALUES(?,?)');$link->execute([$groupId,$bookingId]);$created[]=$bookingId;
                }
            }
            $cursor=$cursor->modify('+1 day');
        }
        if(!$created) throw new RuntimeException('Không có buổi nào phù hợp trong tháng đã chọn.');
        $up=$pdo->prepare('UPDATE monthly_groups SET total_amount=? WHERE id=?');$up->execute([number_format($total,2,'.',''),$groupId]);
        $pdo->commit();redirect('monthly_group.php?id='.$groupId);
    } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof PDOException?'Không thể tạo lịch tháng. Vui lòng kiểm tra cấu trúc database và thử lại.':$e->getMessage();}
}
$courts=$pdo->query('SELECT id,code,name,hourly_rate FROM courts WHERE is_active=1 ORDER BY code')->fetchAll();
$pageTitle='Lịch cố định theo tháng';require __DIR__.'/includes/header.php';
?>
<div class="portal-page"><div class="portal-list-heading portal-page-heading"><div><span class="portal-kicker">ĐẶT SÂN ĐỊNH KỲ</span><h1>Lịch cố định theo tháng</h1><p>Chọn các ngày trong tuần và giờ chơi; hệ thống kiểm tra tất cả buổi trước khi tạo.</p></div></div>
<?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?>
<section class="portal-panel p-4"><form method="post"><?=csrf_field()?>
<div class="row g-3"><div class="col-md-6"><label class="form-label">Sân</label><select class="form-select" name="court_id" required><?php foreach($courts as $c):?><option value="<?=$c['id']?>"><?=e($c['code'].' · '.$c['name'].' · '.format_money($c['hourly_rate']).'/giờ')?></option><?php endforeach;?></select></div><div class="col-md-6"><label class="form-label">Tháng</label><input class="form-control" type="month" name="month_key" min="<?=date('Y-m')?>" max="<?=date('Y-m',strtotime('+12 months'))?>" value="<?=date('Y-m')?>" required></div>
<div class="col-12"><label class="form-label d-block">Các ngày trong tuần</label><?php foreach([1=>'Thứ 2',2=>'Thứ 3',3=>'Thứ 4',4=>'Thứ 5',5=>'Thứ 6',6=>'Thứ 7',7=>'Chủ nhật'] as $d=>$label):?><label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="weekdays[]" value="<?=$d?>" <?=$d===1?'checked':''?>><?=$label?></label><?php endforeach;?></div>
<div class="col-md-6"><label class="form-label">Giờ bắt đầu</label><input class="form-control" type="time" name="start_time" step="1800" value="18:00" required></div><div class="col-md-6"><label class="form-label">Giờ kết thúc</label><input class="form-control" type="time" name="end_time" step="1800" value="19:00" required></div></div>
<div class="alert alert-info mt-3 mb-3">Nếu một buổi bị trùng, toàn bộ nhóm lịch sẽ bị từ chối. Mỗi buổi được tạo thành một lượt đặt riêng để theo dõi trạng thái.</div><button class="btn btn-success" type="submit">Tạo lịch tháng</button></form></section></div>
<?php require __DIR__.'/includes/footer.php'; ?>

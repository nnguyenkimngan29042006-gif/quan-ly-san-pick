<?php
$athleteFile = __DIR__ . '/../assets/images/campaign/athlete.json';
$athlete = is_file($athleteFile) ? json_decode((string) file_get_contents($athleteFile), true) : null;
$athleteImage = is_array($athlete) ? (string) ($athlete['file'] ?? '') : '';
$athleteReady = preg_match('/^pickleball-athlete[.](jpg|png|webp)$/D', $athleteImage) && is_file(__DIR__ . '/../assets/images/campaign/' . $athleteImage);
$campaignCourt = court_illustration(1);
?>
<?php if ($athleteReady): ?>
<section class="sports-campaign is-motion-paused" data-sports-campaign aria-label="Cảm hứng pickleball">
    <div class="sports-campaign-court" style="background-image:url('<?= e($campaignCourt['src']) ?>')"></div>
    <div class="sports-campaign-glow" aria-hidden="true"></div>
    <div class="sports-campaign-copy">
        <span class="sports-campaign-kicker"><i aria-hidden="true"></i> DUKECUOI_PICKLEHUB · PLAY YOUR WAY</span>
        <h2>BƯỚC RA SÂN.<br><em>BẬT CHẤT RIÊNG.</em></h2>
        <p>Hẹn nhau trên sân.<br>Kết nối qua từng pha bóng.</p>
        <div class="sports-campaign-actions"><a href="#bookingPanel" class="sports-campaign-cta">CHỌN GIỜ CHƠI <span aria-hidden="true">↗</span></a><a href="#courtPrices" class="sports-campaign-secondary">Khám phá khu sân <span aria-hidden="true">↓</span></a></div>
    </div>
    <div class="sports-visual">
        <div class="sports-scene-floor" aria-hidden="true"></div>
        <span class="sports-orbit-ball sports-orbit-ball--large" aria-hidden="true"></span>
        <span class="sports-orbit-ball sports-orbit-ball--small" aria-hidden="true"></span>
        <figure class="sports-athlete-card" data-sports-tilt>
            <img src="assets/images/campaign/<?= e($athleteImage) ?>" width="<?= (int) $athlete['width'] ?>" height="<?= (int) $athlete['height'] ?>" alt="Vận động viên pickleball <?= e($athlete['name']) ?>" fetchpriority="high">
            <figcaption><span>GƯƠNG MẶT PICKLEBALL</span><strong><?= e($athlete['name']) ?></strong><small>Ảnh minh họa môn pickleball</small></figcaption>
            <span class="sports-athlete-tag" aria-hidden="true">GAME<br>ON.</span>
        </figure>
    </div>
    <div class="sports-campaign-footer">
        <span><?= court_photo_credit($athlete) ?></span>
        <div class="sports-motion-control"><span data-motion-status aria-live="polite">Hiệu ứng đang tắt</span><button type="button" data-motion-toggle aria-pressed="false" aria-label="Bật hiệu ứng chuyển động 3D"><i aria-hidden="true"></i><span data-motion-label>Bật hiệu ứng</span></button></div>
    </div>
</section>
<?php endif; ?>

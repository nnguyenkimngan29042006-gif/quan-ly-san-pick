<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
function photo_fetch(string $url, int $redirects = 0): string {
    $parts = parse_url($url);
    if (($parts['scheme'] ?? '') !== 'https' || !in_array($parts['host'] ?? '', ['commons.wikimedia.org', 'upload.wikimedia.org', 'thumb.wikimedia.org', 'en.wikipedia.org'], true)) throw new RuntimeException('Nguồn ảnh không được hỗ trợ: ' . $url);
    if (!function_exists('curl_init')) throw new RuntimeException('Cần bật extension curl trong PHP XAMPP.');
    $handle = curl_init($url); $bytes = ''; $location = '';
    curl_setopt_array($handle, [CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 35, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_USERAGENT => 'DukeCuoi-PickleHub/1.0 (local student project; licensed sports illustration)',
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$bytes): int { if (strlen($bytes) + strlen($chunk) > 16 * 1024 * 1024) return 0; $bytes .= $chunk; return strlen($chunk); },
        CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$location): int { if (stripos($header, 'Location:') === 0) $location = trim(substr($header, 9)); return strlen($header); },
    ]);
    $ok = curl_exec($handle); $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE); $error = curl_error($handle); curl_close($handle);
    if ($ok === false) throw new RuntimeException('Không tải được ảnh: ' . $error);
    if ($status >= 300 && $status < 400 && $location !== '' && $redirects < 4) {
        if (str_starts_with($location, '//')) $location = 'https:' . $location;
        elseif (str_starts_with($location, '/')) $location = 'https://' . $parts['host'] . $location;
        return photo_fetch($location, $redirects + 1);
    }
    if ($status !== 200) throw new RuntimeException('Nguồn ảnh trả HTTP ' . $status);
    return $bytes;
}
function photo_api(string $host, array $query): array { return json_decode(photo_fetch('https://' . $host . '/w/api.php?' . http_build_query(['action'=>'query','format'=>'json'] + $query)), true, 512, JSON_THROW_ON_ERROR); }
function photo_plain(string $s): string { return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'))); }
function photo_license(array $info): ?array {
    $license = photo_plain($info['extmetadata']['LicenseShortName']['value'] ?? '');
    if (preg_match('/^CC BY(-SA)?\s+([0-9.]+)$/i', $license, $m)) return [$license, 'https://creativecommons.org/licenses/' . (!empty($m[1]) ? 'by-sa' : 'by') . '/' . $m[2] . '/'];
    if (preg_match('/^CC0(?: 1.0)?$/i', $license)) return [$license, 'https://creativecommons.org/publicdomain/zero/1.0/'];
    if (strcasecmp($license, 'Public domain') === 0) return [$license, 'https://creativecommons.org/publicdomain/mark/1.0/'];
    return null;
}
function photo_save(array $info, string $title, string $stem, string $directory): array {
    $license = photo_license($info); if (!$license) throw new RuntimeException('Ảnh chưa có giấy phép phù hợp.');
    $bytes = photo_fetch($info['thumburl'] ?? $info['url']); $size = @getimagesizefromstring($bytes);
    $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!$size || $size[0] < 300 || $size[1] < 250 || !isset($extensions[$size['mime'] ?? ''])) throw new RuntimeException('Ảnh tải về không hợp lệ.');
    $filename = $stem . '.' . $extensions[$size['mime']];
    if (!is_dir($directory) && !mkdir($directory, 0750, true)) throw new RuntimeException('Không tạo được thư mục ảnh.');
    if (file_put_contents($directory . '/' . $filename, $bytes) !== strlen($bytes)) throw new RuntimeException('Không lưu được ảnh.');
    return ['file'=>$filename,'title'=>$title,'author'=>photo_plain($info['extmetadata']['Artist']['value'] ?? 'Wikimedia Commons contributor'),
        'license'=>$license[0], 'license_url'=>$license[1], 'source'=>'https://commons.wikimedia.org/wiki/' . rawurlencode($title),
        'width'=>$size[0], 'height'=>$size[1], 'changes'=>'Displayed with a responsive crop; original colors retained.'];
}
try {
    $root = __DIR__ . '/../assets/images';
    $credits = []; $seen = [];
    $searches = [
        ['titles'=>'File:Harry B. Anderson Tennis Center - Pickleball Courts 1-3.jpg'],
    ];
    foreach ($searches as $query) {
        $data = photo_api('commons.wikimedia.org', $query + ['prop'=>'imageinfo','iiprop'=>'url|size|mime|extmetadata','iiurlwidth'=>1400]);
        foreach ($data['query']['pages'] ?? [] as $page) {
            $info = $page['imageinfo'][0] ?? []; $title = $page['title'] ?? '';
            if (isset($seen[$title]) || !preg_match('/pickleball/i', $title) || !preg_match('/court/i', $title) || preg_match('/entrance|rules|diagram|map|sign|dimensions/i', $title) || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/webp'], true) || !photo_license($info) || ($info['width'] ?? 0) < 700 || ($info['height'] ?? 0) < 400) continue;
            $seen[$title] = true;
            try { $credits[] = photo_save($info, $title, 'pickleball-venue-3-courts', $root . '/courts'); }
            catch (Throwable $e) { fwrite(STDERR, $title . ': ' . $e->getMessage() . "\n"); }
            if (count($credits) === 1) break 2;
        }
    }
    if (count($credits) !== 1) throw new RuntimeException('Chưa tải được ảnh minh họa khu sân. Hãy thử lại khi mạng ổn định.');
    file_put_contents($root . '/courts/credits.json', json_encode($credits, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $athlete = null;
    foreach (['Ben Johns', 'Anna Leigh Waters', 'Catherine Parenteau', 'Tyson McGuffin'] as $name) {
        try {
            $article = photo_api('en.wikipedia.org', ['titles'=>$name,'redirects'=>1,'prop'=>'pageimages','piprop'=>'name|original']);
            $page = array_values($article['query']['pages'] ?? [])[0] ?? [];
            if (empty($page['pageimage'])) continue;
            $title = 'File:' . $page['pageimage'];
            $image = photo_api('commons.wikimedia.org', ['titles'=>$title,'prop'=>'imageinfo','iiprop'=>'url|size|mime|extmetadata','iiurlwidth'=>1200]);
            $photo = array_values($image['query']['pages'] ?? [])[0]['imageinfo'][0] ?? [];
            if (!photo_license($photo)) continue;
            $athlete = photo_save($photo, $title, 'pickleball-athlete', $root . '/campaign');
            $athlete['name'] = str_contains($title, 'Ben_Johns_and_Collin_Johns') ? 'Ben & Collin Johns' : $name;
            $athlete['profile'] = 'https://en.wikipedia.org/wiki/' . rawurlencode(str_replace(' ', '_', $name));
            break;
        } catch (Throwable $e) { fwrite(STDERR, $name . ': ' . $e->getMessage() . "\n"); }
    }
    if (!$athlete) throw new RuntimeException('Chưa tìm được ảnh vận động viên có giấy phép phù hợp. Không dùng ảnh khác để gán tên người chơi.');
    file_put_contents($root . '/campaign/athlete.json', json_encode($athlete, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    echo 'Đã tải ảnh chung của khu sân và ảnh vận động viên ' . $athlete['name'] . ".\n";
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }

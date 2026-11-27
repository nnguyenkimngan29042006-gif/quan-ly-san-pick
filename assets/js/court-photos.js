(() => {
    'use strict';
    const figures = [...document.querySelectorAll('.court-photo, .auth-court-photo')]
        .filter(figure => figure.querySelector('img[src="assets/images/pickleball-court.svg"]'));
    if (!figures.length) return;
    const api = 'https://commons.wikimedia.org/w/api.php?action=query&format=json&titles=' +
        encodeURIComponent('File:Harry B. Anderson Tennis Center - Pickleball Courts 1-3.jpg') +
        '&prop=imageinfo&iiprop=url%7Csize%7Cmime%7Cextmetadata&iiurlwidth=1200&origin=*';
    const plain = value => String(value || '').replace(/<[^>]*>/g, ' ').replace(/&amp;/g, '&')
        .replace(/&quot;/g, '"').replace(/&#39;|&apos;/g, "'").replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
    const safeUrl = (value, host) => {
        try {
            const url = new URL(value);
            return url.protocol === 'https:' && url.hostname === host ? url.href : '';
        } catch { return ''; }
    };
    const license = name => {
        const cc = name.match(/^CC BY(-SA)?\s+([\d.]+)$/i);
        if (cc) return 'https://creativecommons.org/licenses/' + (cc[1] ? 'by-sa' : 'by') + '/' + cc[2] + '/';
        if (/^CC0(?: 1\.0)?$/i.test(name)) return 'https://creativecommons.org/publicdomain/zero/1.0/';
        if (/^Public domain$/i.test(name)) return 'https://creativecommons.org/publicdomain/mark/1.0/';
        return '';
    };
    const link = (label, href) => {
        const a = document.createElement('a');
        a.href = href;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        a.textContent = label;
        return a;
    };
    function credit(figure, photo) {
        const caption = figure.querySelector('figcaption');
        if (!caption) return;
        const author = plain(photo.meta.Artist?.value) || 'Wikimedia Commons contributor';
        caption.replaceChildren(link('Ảnh minh họa: ' + author, photo.source),
            document.createTextNode(' · '), link(photo.license, photo.licenseUrl),
            document.createTextNode(' · Đã cắt theo khung hiển thị'));
    }
    (async () => {
        const response = await fetch(api, { signal: AbortSignal.timeout(9000), credentials: 'omit' });
        if (!response.ok) return;
        const data = await response.json();
        const candidates = Object.values(data.query?.pages || {}).map(page => {
            const info = page.imageinfo?.[0];
            if (!info) return null;
            const name = plain(info.extmetadata?.LicenseShortName?.value);
            const licenseUrl = license(name);
            const source = safeUrl(info.descriptionurl, 'commons.wikimedia.org');
            const url = safeUrl(info.thumburl || info.url, 'upload.wikimedia.org') || safeUrl(info.thumburl || info.url, 'thumb.wikimedia.org');
            const subject = plain(page.title + ' ' + (info.extmetadata?.ImageDescription?.value || ''));
            if (!/pickleball/i.test(subject) || !/court/i.test(subject) || !licenseUrl || !source || !url ||
                !['image/jpeg', 'image/png', 'image/webp'].includes(info.mime) || info.width < 600 || info.height < 300) return null;
            return { url, source, license: name, licenseUrl, meta: info.extmetadata, title: page.title };
        }).filter(Boolean).sort((a, b) => Number(/court/i.test(b.title)) - Number(/court/i.test(a.title)) || a.title.localeCompare(b.title));
        const ready = [];
        for (const candidate of candidates) {
            if (ready.length >= 1) break;
            const probe = new Image();
            probe.src = candidate.url;
            try { await probe.decode(); ready.push(candidate); } catch { /* Keep the local illustration if a photo is unavailable. */ }
        }
        if (!ready.length) return;
        figures.forEach((figure, index) => {
            const photo = ready[0];
            const image = figure.querySelector('img');
            image.src = photo.url;
            image.alt = 'Ảnh tham khảo sân pickleball';
            credit(figure, photo);
        });
    })().catch(() => { /* The local illustration remains available offline. */ });
})();

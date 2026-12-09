<?php
declare(strict_types=1);

/**
 * Google Analytics (GA4), AdSense ve çerez bildirimi.
 *
 * Site sahibinin istegi (29.10.2026): "tiklanma sayisi artmasi lazim";
 * kaydirma akisinda gelen her haber Google Analytics'te de ayri sayfa
 * goruntulemesi sayilsin, reklam gosterilsin. Kimlikler panelden
 * (Yonetim > Arama motoru ayarlari); bos ise hicbir betik yuklenmiyor.
 *
 * Izin (KVKK): Google'in izin kipi (Consent Mode v2) varsayilan "red".
 *
 * OLCUM HER ZAMAN CEREZSIZ (09.12.2026, site sahibi: "dersyuvasinda
 * kurdugun ziyaretci sayisi platformunun aynisini valentra icin de kur").
 * Dersyuvasi'ndaki duzen: analytics_storage dahil butun olcum depolamasi
 * her zaman "denied"; tarayiciya Analytics cerezi yazilmaz, ziyaretciye
 * kalici kimlik verilmez, Google yalnizca cerezsiz, kimliksiz sinyal alir.
 * Google Signals ve reklam kisisellestirme sinyalleri kapali. Sayfa adresi
 * Google'a yalnizca yol ve utm etiketleriyle gider (?q=, ?kod= gibi
 * degerler gitmez; vzTemizAdres). Yonetici oturumunda hic yuklenmez.
 * Olaylar tek kapidan: window.vzOlay(ad, parametreler); yalnizca
 * VZ_OLAYLAR'daki olay adlari ve parametreleri gonderilir.
 *
 * Cerez bildirimi artik yalnizca REKLAM icin (AdSense tanimliysa):
 * "Kabul et" kisisellestirilmis reklami acar, olcumu degistirmez.
 * Secim tarayicida saklaniyor.
 */

require_once __DIR__ . '/ayarlar.php';

/** GA4 ölçüm kimliği (G-XXXXXXX); tanımsızsa boş. */
function olcum_ga4(): string
{
    $k = strtoupper(trim(ayar_oku('ga4_kimlik')));

    return preg_match('/^G-[A-Z0-9]{4,15}$/', $k) === 1 ? $k : '';
}

/** AdSense yayıncı kimliği (ca-pub-…); tanımsızsa boş. */
function reklam_istemci(): string
{
    $k = trim(ayar_oku('adsense_kimlik'));

    if (preg_match('/^pub-\d{10,20}$/', $k) === 1) {
        $k = 'ca-' . $k;
    }

    return preg_match('/^ca-pub-\d{10,20}$/', $k) === 1 ? $k : '';
}

/** Haber içi reklam biriminin kimliği (data-ad-slot); yoksa boş (otomatik reklam). */
function reklam_birim(): string
{
    $k = trim(ayar_oku('adsense_birim'));

    return preg_match('/^\d{6,12}$/', $k) === 1 ? $k : '';
}

/**
 * Bu istekte Google ölçümü yüklenmemeli mi? Yönetici oturumu (panel ya da
 * V Network'te yönetici üye): kendi gezintimiz Analytics'i şişirmesin.
 * Sayfa önbelleği bu çerezler varken devre dışı (sayfa_onbellek), yani
 * önbellekteki kopyaya yönetici kararı karışmaz.
 */
function olcum_yasak(): bool
{
    static $yasak = null;

    if ($yasak !== null) {
        return $yasak;
    }

    $yasak = false;

    try {
        if (isset($_COOKIE['valentra_admin'])) {
            require_once __DIR__ . '/auth.php';
            oturum_baslat();
            $yasak = oturum_acik();
        }

        if (!$yasak && isset($_COOKIE['valentra_uye'])) {
            require_once __DIR__ . '/uyelik.php';
            $yasak = uye_yonetici_mi();
        }
    } catch (Throwable $e) {
        $yasak = false;
    }

    return $yasak;
}

/**
 * Google'a gönderilebilecek olaylar ve parametreleri (başkası atılır).
 * Ad, e-posta, üye kimliği, arama metni gibi kişisel bilgi gönderilmez.
 */
const VZ_OLAYLAR = [
    'page_view'         => ['page_location', 'page_path', 'page_title', 'page_referrer'],
    'sonraki_haber'     => ['haber_sirasi'],
    'share'             => ['method', 'content_type'],
    'bildirim_abone'    => [],
    'uygulama_yukle'    => ['sonuc'],
    'senin_icin_kaydet' => ['sehir', 'konu_sayisi'],
    'sign_up'           => ['method'],
];

/**
 * Sonraki sayfada bir kez "sign_up" olayı gönderilsin (olcum_ga4_betigi okur ve
 * siler). Yalnızca yöntemi taşır (eposta | google); kişisel bilgi yok.
 */
function olcum_olay_birak(string $yontem): void
{
    if (!in_array($yontem, ['eposta', 'google'], true) || headers_sent()) {
        return;
    }

    setcookie('vz_olay', 'sign_up.' . $yontem, [
        'expires'  => time() + 600,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => false,   // sayfadaki olcum betigi okuyup siliyor
        'samesite' => 'Lax',
    ]);
}

/** GA4 kurulum betiği: çerezsiz, temiz adres, olay kapısı (bkz. dosya başı). */
function olcum_ga4_betigi(string $ga): string
{
    $olaylar = json_encode(VZ_OLAYLAR, JSON_UNESCAPED_SLASHES);
    $kimlik = json_encode($ga);

    return <<<JS
<script>
(function () {
    // Adres yalniz yol ve kampanya etiketleriyle gider; diger sorgu degerleri atilir.
    window.vzTemizAdres = function (adres) {
        try {
            var u = new URL(adres || location.href, location.href), t = new URLSearchParams();
            ['utm_source', 'utm_medium', 'utm_campaign'].forEach(function (a) { if (u.searchParams.get(a)) { t.set(a, u.searchParams.get(a).slice(0, 60)); } });
            var s = t.toString();
            return u.origin + u.pathname + (s ? '?' + s : '');
        } catch (e) { return location.origin + location.pathname; }
    };
    var oto = navigator.webdriver === true || /HeadlessChrome|Lighthouse|bot|crawl|spider/i.test(navigator.userAgent);
    gtag('set', 'ads_data_redaction', true);
    gtag('js', new Date());
    var ayar = { page_location: vzTemizAdres(location.href), page_title: document.title, allow_google_signals: false, allow_ad_personalization_signals: false };
    if (oto) { ayar.trafik_turu = 'otomasyon'; }
    gtag('config', {$kimlik}, ayar);
    var OLAYLAR = {$olaylar};
    // Tek olay kapisi: listede olmayan olay ya da parametre gonderilmez.
    window.vzOlay = function (ad, p) {
        if (!OLAYLAR[ad]) { return false; }
        var v = {};
        OLAYLAR[ad].forEach(function (k) {
            if (!p || p[k] === undefined || p[k] === null || p[k] === '') { return; }
            v[k] = typeof p[k] === 'number' ? Math.round(p[k]) : String(p[k]).slice(0, 150);
        });
        if (v.page_location) { v.page_location = vzTemizAdres(v.page_location); }
        if (v.page_referrer) { v.page_referrer = vzTemizAdres(v.page_referrer); }
        if (ad === 'page_view') { var g = {}; ['page_location', 'page_title', 'page_referrer'].forEach(function (k) { if (v[k]) { g[k] = v[k]; } }); gtag('set', g); }
        if (oto) { v.trafik_turu = 'otomasyon'; }
        try { gtag('event', ad, v); } catch (e) {}
        return true;
    };
    // Sunucunun sonraki sayfaya biraktigi olay (vz_olay=sign_up.<yontem>); okunup silinir.
    var m = /(?:^|;\s*)vz_olay=(sign_up)\.(eposta|google)(?:;|$)/.exec(document.cookie);
    if (m) {
        document.cookie = 'vz_olay=; Max-Age=0; path=/; SameSite=Lax';
        vzOlay(m[1], { method: m[2] });
    }
})();
</script>

JS;
}

/** <head> içine: izin varsayılanları, GA4 ve AdSense betikleri. */
function olcum_head_html(): string
{
    $ga = olcum_yasak() ? '' : olcum_ga4();
    $ad = reklam_istemci();

    if ($ga === '' && $ad === '') {
        return '';
    }

    // vzGecmis: tarayicinin kendi pushState/replaceState'i, gtag.js yuklenmeden
    // once saklaniyor. Haber akisi (haber.php) adres cubugunu bunlarla
    // degistiriyor; Analytics'in "gecmis olaylari" dinleyicisi ayni degisikligi
    // ikinci kez saymasin, sayfa goruntulemesini akis betigi kendisi gonderiyor.
    $html = "<script>\nwindow.vzGecmis = {p: history.pushState, r: history.replaceState};\n"
        . "window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\n"
        // Olcum depolamasi her zaman kapali (cerezsiz olcum); okurun izni yalnizca reklami etkiler.
        . "gtag('consent', 'default', {ad_storage: 'denied', analytics_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', functionality_storage: 'denied', personalization_storage: 'denied'});\n"
        . ($ad !== '' ? "try { if (localStorage.getItem('vz_cerez') === 'evet') { gtag('consent', 'update', {ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted'}); } } catch (e) {}\n" : '')
        . "</script>\n";

    /*
     * Betikler sayfa yuklendikten sonra (08.11.2026, Lighthouse mobil: toplam
     * engelleme 226 ms, ilk icerik 3,9 sn). async olsalar da gtag.js ve
     * adsbygoogle.js sayfanin kendisiyle yarisip ana is parcacigini
     * tutuyordu. Kuyruklar (dataLayer, adsbygoogle) hazir; betik gelince
     * birikenleri isliyor, olcum ve reklam kaybolmuyor. Okur daha once
     * dokunur ya da kaydirirsa hemen yukleniyor.
     */
    /*
     * Reklam betigi daha da gec (11.11.2026, site sahibi: "sayfa acma
     * performansini cok iyi hale getir"). 08.11'deki 1,5 sn'lik erteleme
     * ilk icerigi hizlandirdi ama toplam engellemeyi 226 ms'den ~600 ms'ye
     * cikardi: adsbygoogle.js'in uzun isleri tam okurun sayfayi okumaya
     * basladigi ana kaydi. Yerel olcumde sitenin kendi kodunun engellemesi
     * 0 ms; ~600 ms'nin tamami ucuncu taraf betikleri.
     *   - Olcum (gtag.js): o da ayni gun gec gruba alindi (asagida).
     *   - Reklam (adsbygoogle.js, agir): okur dokununca/kaydirinca ya da
     *     yuklemeden 8 sn sonra. Bedeli: sayfaya hic dokunmadan 8 sn icinde
     *     cikan okura reklam gosterilmez.
     * "gec": 1 olan betik bu ikinci gruba girer.
     */
    $betikler = [];

    if ($ga !== '') {
        $html .= olcum_ga4_betigi($ga);
        // Olcum betigi de gec grupta (11.11.2026, site sahibinin karari). 1,5 sn'de
        // yuklenirken mobil olcumde toplam engelleme 443 ms kaliyordu (reklam
        // ertelendikten sonra kalan tek ucuncu taraf betigi). Bedeli: sayfaya hic
        // dokunmadan 8 sn icinde cikan ziyaretci Analytics'te sayilmaz. Sitenin
        // kendi ziyaret sayaci (includes/ziyaret.php) bundan etkilenmiyor.
        $betikler[] = ['src' => 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode($ga), 'gec' => 1];
    }

    if ($ad !== '') {
        /*
         * Reklam yalnizca okur sayfayla etkilesince (20.11.2026, Lighthouse
         * mobil: engelleme 16.11'de 25 ms, reklamlar gelmeye baslayinca 534 ms,
         * sunucu yuku altinda 5.143 ms; masaustu sayfa 11,5 MB). 8 sn'lik
         * zamanlayici kalkti: okur kaydirinca/dokununca ya da haberdeki reklam
         * alani ekrana yaklasinca yuklenir. Hic etkilesmeden cikan okur reklam
         * zaten gormuyordu.
         */
        $betikler[] = ['src' => 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . rawurlencode($ad), 'co' => 1, 'gec' => 2];
    }

    $html .= '<script>(function(){var b=' . json_encode($betikler, JSON_UNESCAPED_SLASHES) . ',y={};'
        . 'function yukle(g){if(y[g]){return;}y[g]=true;b.forEach(function(x){if((x.gec||0)!==g){return;}var s=document.createElement("script");s.async=true;s.src=x.src;if(x.co){s.crossOrigin="anonymous";}document.head.appendChild(s);});}'
        . 'function bosta(g,ms){setTimeout(function(){if(window.requestIdleCallback){requestIdleCallback(function(){yukle(g);},{timeout:3000});}else{yukle(g);}},ms);}'
        . 'function sonra(){bosta(0,1500);bosta(1,8000);}'
        . 'if(document.readyState==="complete"){sonra();}else{addEventListener("load",sonra);}'
        . '["pointerdown","keydown","scroll","touchstart"].forEach(function(o){addEventListener(o,function(){yukle(0);yukle(1);yukle(2);},{once:true,passive:true});});'
        // Bekleyen reklam alani ekrana yaklasinca (600 px) betik yuklenir ve alan doldurulur.
        . 'function doldur(r){if(r.getAttribute("data-vz-dolu")){return;}r.setAttribute("data-vz-dolu","1");yukle(2);try{(window.adsbygoogle=window.adsbygoogle||[]).push({});}catch(e){}}'
        . 'function izle(){var a=document.querySelectorAll("ins.adsbygoogle[data-vz-bekle]");if(!a.length){return;}'
        . 'if(!("IntersectionObserver" in window)){[].forEach.call(a,doldur);return;}'
        . 'var g=new IntersectionObserver(function(e){e.forEach(function(x){if(x.isIntersecting){g.unobserve(x.target);doldur(x.target);}});},{rootMargin:"600px 0px"});'
        . '[].forEach.call(a,function(r){g.observe(r);});}'
        . 'if(document.readyState==="loading"){addEventListener("DOMContentLoaded",izle);}else{izle();}'
        . "})();</script>\n";

    return $html;
}

/**
 * Haber içi reklam alanı; AdSense tanımsızsa boş.
 *
 * $hemen: betikle hemen doldur (sayfanin kendi haberi). Kaydirmayla gelen
 * haberde innerHTML ile eklenen betik calismadigi icin akis betigi
 * yeni alanlari kendisi dolduruyor (haber.php).
 */
function reklam_alani_html(bool $hemen = true): string
{
    $istemci = reklam_istemci();

    if ($istemci === '') {
        return '';
    }

    $birim = reklam_birim();

    return '<div class="reklam-alani"><span class="reklam-etiket">Reklam</span>'
        . '<ins class="adsbygoogle" style="display:block" data-ad-client="' . e($istemci) . '"'
        . ($birim !== '' ? ' data-ad-slot="' . e($birim) . '"' : '')
        // Sayfanin kendi reklam alani ekrana yaklasinca doldurulur (data-vz-bekle; bkz. olcum_head_html).
        . ' data-ad-format="auto" data-full-width-responsive="true"' . ($hemen ? ' data-vz-bekle="1"' : '') . '></ins></div>';
}

/** Çerez bildirimi (yalnızca AdSense açıksa; ölçüm çerezsiz). */
function cerez_bildirimi_html(): string
{
    // Olcum cerezsiz oldugu icin bildirim yalnizca reklam icin gerekiyor.
    if (reklam_istemci() === '') {
        return '';
    }

    require_once __DIR__ . '/kurumsal.php';

    $gizlilik = e(kurumsal_yolu('gizlilik'));

    return <<<HTML
<div class="cerez-bildirimi" id="cerezBildirimi" hidden role="dialog" aria-label="Çerez bildirimi">
    <p>Valentra, reklam göstermek için çerez kullanır. Kabul ederseniz reklamlar size göre kişiselleştirilebilir. Ziyaret ölçümü çerezsizdir.
        <a href="{$gizlilik}">Ayrıntılar</a></p>
    <div class="cerez-dugmeler">
        <button type="button" data-cerez="hayir">Reddet</button>
        <button type="button" data-cerez="evet" class="ana">Kabul et</button>
    </div>
</div>
<script>
(function () {
    var k = document.getElementById('cerezBildirimi'), s = null;
    try { s = localStorage.getItem('vz_cerez'); } catch (e) {}
    if (!k || s) { return; }
    k.hidden = false;
    k.addEventListener('click', function (o) {
        var c = o.target.getAttribute('data-cerez');
        if (!c) { return; }
        try { localStorage.setItem('vz_cerez', c); } catch (e) {}
        if (c === 'evet' && window.gtag) {
            gtag('consent', 'update', {ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted'});
        }
        k.hidden = true;
    });
})();
</script>
HTML;
}

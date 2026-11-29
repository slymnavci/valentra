<?php
declare(strict_types=1);

/**
 * IP adresinden ulke ve il (yalnizca Turkiye icin il).
 *
 * Site sahibinin istegi (29.11.2026): "hangi ziyaretci nereden geldi,
 * hangi il hangi ulke". Adres HICBIR ucuncu tarafa gonderilmiyor (bkz.
 * includes/ziyaret.php, KVKK notu): konum, sunucudaki onbellek/ip-konum/
 * dosyalarindan bulunuyor. Dosyalari .github/workflows/ip-konum.yml her ay
 * DB-IP "IP to City Lite" verisinden (CC BY 4.0) uretip yukluyor
 * (.github/ip-konum/olustur.py). Dosya yoksa konum bos doner, panel calismaya devam eder.
 *
 * Bicim: ip4.bin 6 baytlik, ip6.bin 18 baytlik kayitlar (baslangic adresi ag
 * sirasinda + 2 bayt yer numarasi), adrese gore sirali; adres, kendisinden kucuk
 * ya da esit son kaydin yerindedir. yerler.json: [[ulke_kodu, il], ...].
 */

const IP_KONUM_KLASORU = __DIR__ . '/../onbellek/ip-konum';
const IP_KONUM_BILINMEYEN = 0xFFFF;

/** @return array{ulke:string, ulke_ad:string, il:string}|null */
function ip_konum(string $ip): ?array
{
    static $onbellek = [];

    if (isset($onbellek[$ip]) || array_key_exists($ip, $onbellek)) {
        return $onbellek[$ip];
    }

    if (count($onbellek) > 5000) {
        $onbellek = [];
    }

    return $onbellek[$ip] = ip_konum_bul($ip);
}

/** @return array{ulke:string, ulke_ad:string, il:string}|null */
function ip_konum_bul(string $ip): ?array
{
    $ikili = @inet_pton(trim($ip));

    if ($ikili === false) {
        return null;
    }

    // IPv4'e eslenmis IPv6 (::ffff:1.2.3.4) IPv4 gibi aranir
    if (strlen($ikili) === 16 && str_starts_with($ikili, str_repeat("\0", 10) . "\xff\xff")) {
        $ikili = substr($ikili, 12);
    }

    $uzunluk = strlen($ikili);
    $dosya = ip_konum_dosya($uzunluk === 4 ? 'ip4.bin' : 'ip6.bin');

    if ($dosya === null) {
        return null;
    }

    [$tutamac, $adet] = $dosya;
    $boy = $uzunluk + 2;
    $alt = 0;
    $ust = $adet - 1;
    $bulunan = -1;

    while ($alt <= $ust) {
        $orta = intdiv($alt + $ust, 2);
        fseek($tutamac, $orta * $boy);
        $bas = (string) fread($tutamac, $uzunluk);

        if (strcmp($bas, $ikili) <= 0) {
            $bulunan = $orta;
            $alt = $orta + 1;
        } else {
            $ust = $orta - 1;
        }
    }

    if ($bulunan < 0) {
        return null;
    }

    fseek($tutamac, $bulunan * $boy + $uzunluk);
    $no = unpack('n', (string) fread($tutamac, 2))[1] ?? IP_KONUM_BILINMEYEN;
    $yer = ip_konum_yerler()[$no] ?? null;

    if ($no === IP_KONUM_BILINMEYEN || !is_array($yer)) {
        return null;
    }

    $ulke = (string) $yer[0];

    return ['ulke' => $ulke, 'ulke_ad' => ip_konum_ulke_adi($ulke), 'il' => ip_konum_il_adi((string) ($yer[1] ?? ''))];
}

/** @return array{0:resource,1:int}|null */
function ip_konum_dosya(string $ad): ?array
{
    static $acik = [];

    if (!array_key_exists($ad, $acik)) {
        $yol = IP_KONUM_KLASORU . '/' . $ad;
        $t = is_file($yol) ? @fopen($yol, 'rb') : false;
        $acik[$ad] = $t === false ? null : [$t, intdiv((int) filesize($yol), $ad === 'ip4.bin' ? 6 : 18)];
    }

    return $acik[$ad];
}

/** @return list<array{0:string,1:string}> */
function ip_konum_yerler(): array
{
    static $yerler = null;

    if ($yerler === null) {
        $json = @file_get_contents(IP_KONUM_KLASORU . '/yerler.json');
        $yerler = is_string($json) ? (json_decode($json, true) ?: []) : [];
    }

    return $yerler;
}

/** Konum verisi sunucuda var mi (panelde bilgi notu icin). */
function ip_konum_hazir(): bool
{
    return ip_konum_dosya('ip4.bin') !== null && ip_konum_yerler() !== [];
}

/** "Istanbul" -> "İstanbul": DB-IP il adlarini Turkce yazima cevirir. */
function ip_konum_il_adi(string $il): string
{
    static $duzelt = [
        'Istanbul' => 'İstanbul', 'Izmir' => 'İzmir', 'Igdir' => 'Iğdır', 'Isparta' => 'Isparta',
        'Agri' => 'Ağrı', 'Aydin' => 'Aydın', 'Balikesir' => 'Balıkesir', 'Bingoel' => 'Bingöl', 'Bingol' => 'Bingöl',
        'Canakkale' => 'Çanakkale', 'Cankiri' => 'Çankırı', 'Corum' => 'Çorum', 'Diyarbakir' => 'Diyarbakır',
        'Duezce' => 'Düzce', 'Duzce' => 'Düzce', 'Elazig' => 'Elazığ', 'Eskisehir' => 'Eskişehir', 'Guemueshane' => 'Gümüşhane',
        'Gumushane' => 'Gümüşhane', 'Kahramanmaras' => 'Kahramanmaraş', 'Karabuek' => 'Karabük', 'Karabuk' => 'Karabük',
        'Kirikkale' => 'Kırıkkale', 'Kirklareli' => 'Kırklareli', 'Kirsehir' => 'Kırşehir', 'Kuetahya' => 'Kütahya',
        'Kutahya' => 'Kütahya', 'Mugla' => 'Muğla', 'Mus' => 'Muş', 'Nevsehir' => 'Nevşehir', 'Nigde' => 'Niğde',
        'Sanliurfa' => 'Şanlıurfa', 'Sirnak' => 'Şırnak', 'Tekirdag' => 'Tekirdağ', 'Usak' => 'Uşak',
        'Guemuesane' => 'Gümüşhane', 'Bartin' => 'Bartın', 'Mersin' => 'Mersin', 'Icel' => 'Mersin',
    ];
    $il = trim(preg_replace('/\s+(Province|İli|Ili)$/u', '', $il) ?? $il);

    return $duzelt[$il] ?? $il;
}

/** Ülke kodundan Türkçe ad (bilinmeyende kod). */
function ip_konum_ulke_adi(string $kod): string
{
    static $adlar = [
        'TR' => 'Türkiye', 'DE' => 'Almanya', 'NL' => 'Hollanda', 'US' => 'ABD', 'GB' => 'Birleşik Krallık', 'FR' => 'Fransa',
        'BE' => 'Belçika', 'AT' => 'Avusturya', 'CH' => 'İsviçre', 'SE' => 'İsveç', 'NO' => 'Norveç', 'DK' => 'Danimarka',
        'FI' => 'Finlandiya', 'IT' => 'İtalya', 'ES' => 'İspanya', 'PT' => 'Portekiz', 'IE' => 'İrlanda', 'PL' => 'Polonya',
        'CZ' => 'Çekya', 'HU' => 'Macaristan', 'RO' => 'Romanya', 'BG' => 'Bulgaristan', 'GR' => 'Yunanistan', 'CY' => 'Kıbrıs',
        'AZ' => 'Azerbaycan', 'GE' => 'Gürcistan', 'RU' => 'Rusya', 'UA' => 'Ukrayna', 'KZ' => 'Kazakistan', 'UZ' => 'Özbekistan',
        'TM' => 'Türkmenistan', 'KG' => 'Kırgızistan', 'IR' => 'İran', 'IQ' => 'Irak', 'SY' => 'Suriye', 'SA' => 'Suudi Arabistan',
        'AE' => 'BAE', 'QA' => 'Katar', 'KW' => 'Kuveyt', 'IL' => 'İsrail', 'EG' => 'Mısır', 'LY' => 'Libya', 'TN' => 'Tunus',
        'DZ' => 'Cezayir', 'MA' => 'Fas', 'CN' => 'Çin', 'JP' => 'Japonya', 'KR' => 'Güney Kore', 'IN' => 'Hindistan',
        'PK' => 'Pakistan', 'SG' => 'Singapur', 'HK' => 'Hong Kong', 'ID' => 'Endonezya', 'MY' => 'Malezya', 'TH' => 'Tayland',
        'VN' => 'Vietnam', 'PH' => 'Filipinler', 'AU' => 'Avustralya', 'NZ' => 'Yeni Zelanda', 'CA' => 'Kanada', 'MX' => 'Meksika',
        'BR' => 'Brezilya', 'AR' => 'Arjantin', 'ZA' => 'Güney Afrika', 'NG' => 'Nijerya', 'MK' => 'Kuzey Makedonya',
        'BA' => 'Bosna-Hersek', 'RS' => 'Sırbistan', 'AL' => 'Arnavutluk', 'XK' => 'Kosova', 'HR' => 'Hırvatistan',
        'SI' => 'Slovenya', 'SK' => 'Slovakya', 'LT' => 'Litvanya', 'LV' => 'Letonya', 'EE' => 'Estonya', 'LU' => 'Lüksemburg',
        'MD' => 'Moldova', 'BY' => 'Belarus', 'JO' => 'Ürdün', 'LB' => 'Lübnan', 'OM' => 'Umman', 'BH' => 'Bahreyn',
    ];

    return $adlar[$kod] ?? $kod;
}

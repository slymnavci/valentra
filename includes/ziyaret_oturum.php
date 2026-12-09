<?php
declare(strict_types=1);

/**
 * Ziyaretçi oturumları, konumlar ve saatler (panel: istatistik.php sekmeleri).
 *
 * Site sahibinin istegi (29.11.2026): "hangi ziyaretci nereden geldi, hangi
 * il hangi ulke; hangi saatler arasinda sitede kaldi, ne zaman girdi ne zaman
 * ayrildi. Ziyaretciler sayfasinda sekmeler koy, raporlar vs."
 *
 * OTURUM: ayni ziyaretcinin (zr_kimlik) arka arkaya sayfalari; iki sayfa
 * arasinda ZO_OTURUM_ARASI dakikadan uzun ara varsa yeni oturum baslar.
 * Giris = ilk sayfanin zamani, cikis = son sayfanin zamani + o sayfada gecen
 * sure (api/gorunum.php'nin olctugu; olculmediyse son sayfanin zamani).
 *
 * KONUM: includes/ip_konum.php (sunucudaki DB-IP verisi; adres disariya
 * gitmiyor). Kaydedilen adres bazen okurun degil ara sunucunun adresi
 * (bkz. ziyaret_kimlik_ifadesi notu): ayni adresten cok sayida farkli cihaz
 * geliyorsa o adres "ara sunucu" diye isaretlenir, konumu okurun konumu sayilmaz.
 */

require_once __DIR__ . '/ziyaret_rapor.php';
require_once __DIR__ . '/ip_konum.php';

const ZO_OTURUM_ARASI = 30;      // dakika
const ZO_ARA_SUNUCU_CIHAZ = 25;  // bir adreste aralikta bu kadar farkli cihaz ve ustu: ara sunucu
const ZO_KONUM_ADRES_TAVANI = 50000;

/**
 * Son ziyaretçilerin oturumları (en yeni önce).
 *
 * @return list<array<string,mixed>> kimlik, giris, cikis, sure, sayfa, ip, konum, cihaz, yonlendiren, ilk_sayfa, son_sayfa, ara_sunucu
 */
function zo_oturumlar(array $a, bool $ham, int $kisiAdedi = 150): array
{
    $id = zr_kimlik();
    $yeni = ziyaret_yeni_sema();
    $kosul = zr_kosul($a['bas'], $a['bit'], $ham);

    $kisiler = zr_sorgu(
        'SELECT ' . $id . ' AS kimlik, MAX(z.id) AS son_id
           FROM ziyaretler z
          WHERE ' . $kosul . '
          GROUP BY kimlik
          ORDER BY son_id DESC
          LIMIT ' . max(1, min(500, $kisiAdedi))
    );

    if ($kisiler === []) {
        return [];
    }

    $liste = implode(',', array_map(static fn (array $k): string => db()->quote((string) $k['kimlik']), $kisiler));
    $satirlar = zr_sorgu(
        'SELECT ' . $id . ' AS kimlik, z.id, z.zaman, z.ip, z.yol, z.baslik, z.yonlendiren'
        . ($yeni ? ', z.sure, z.cihaz' : ", 0 AS sure, '' AS cihaz") . '
           FROM ziyaretler z
          WHERE ' . $kosul . ' AND ' . $id . ' IN (' . $liste . ')
          ORDER BY kimlik, z.zaman, z.id
          LIMIT 20000'
    );

    $araSunucu = zo_ara_sunucular($a, $ham);
    $oturumlar = [];
    $o = null;

    $kapat = static function (?array $o) use (&$oturumlar, $araSunucu): void {
        if ($o === null) {
            return;
        }

        $cikis = $o['son_zaman'] + $o['son_sure'];
        $o['cikis'] = date('Y-m-d H:i:s', $cikis);
        $o['sure'] = max(0, $cikis - $o['giris_zaman']);
        $o['ara_sunucu'] = $o['ip'] !== '' && isset($araSunucu[$o['ip']]);
        $o['konum'] = $o['ip'] !== '' && !$o['ara_sunucu'] ? ip_konum($o['ip']) : null;
        unset($o['son_zaman'], $o['son_sure'], $o['giris_zaman']);
        $oturumlar[] = $o;
    };

    foreach ($satirlar as $s) {
        $t = strtotime((string) $s['zaman']) ?: 0;
        $yeniOturum = $o === null || $o['kimlik'] !== (string) $s['kimlik'] || $t - $o['son_zaman'] > ZO_OTURUM_ARASI * 60;

        if ($yeniOturum) {
            $kapat($o);
            $o = [
                'kimlik' => (string) $s['kimlik'], 'giris' => (string) $s['zaman'], 'giris_zaman' => $t,
                'sayfa' => 0, 'ip' => (string) $s['ip'], 'cihaz' => (string) $s['cihaz'], 'yonlendiren' => '',
                'ilk_sayfa' => (string) ($s['baslik'] !== '' ? $s['baslik'] : $s['yol']), 'son_sayfa' => '',
                'son_zaman' => $t, 'son_sure' => 0,
            ];
        }

        $o['sayfa']++;
        $o['son_zaman'] = $t;
        $o['son_sure'] = (int) $s['sure'];
        $o['son_sayfa'] = (string) ($s['baslik'] !== '' ? $s['baslik'] : $s['yol']);

        if ($o['ip'] === '' && $s['ip'] !== '') {
            $o['ip'] = (string) $s['ip'];
        }

        $y = (string) $s['yonlendiren'];

        if ($o['yonlendiren'] === '' && $y !== '' && $y !== ZIYARET_IC_GECIS) {
            $o['yonlendiren'] = $y;
        }
    }

    $kapat($o);
    usort($oturumlar, static fn (array $x, array $y): int => strcmp((string) $y['giris'], (string) $x['giris']));

    return $oturumlar;
}

/**
 * Aralıkta çok sayıda farklı cihazın paylaştığı adresler (ara sunucu / hosting önü).
 *
 * @return array<string,int> ip => cihaz sayısı
 */
function zo_ara_sunucular(array $a, bool $ham): array
{
    static $onbellek = [];
    $anahtar = $a['bas'] . $a['bit'] . (int) $ham;

    if (isset($onbellek[$anahtar])) {
        return $onbellek[$anahtar];
    }

    if (!ziyaret_yeni_sema()) {
        return $onbellek[$anahtar] = [];
    }

    $sonuc = [];

    foreach (zr_sorgu(
        "SELECT z.ip, COUNT(DISTINCT NULLIF(z.tarayici_id, '')) AS cihaz
           FROM ziyaretler z
          WHERE " . zr_kosul($a['bas'], $a['bit'], $ham) . " AND z.ip <> ''
          GROUP BY z.ip
         HAVING cihaz >= " . ZO_ARA_SUNUCU_CIHAZ
    ) as $r) {
        $sonuc[(string) $r['ip']] = (int) $r['cihaz'];
    }

    return $onbellek[$anahtar] = $sonuc;
}

/**
 * Ülke ve il dağılımı (tekil ziyaretçi ve sayfa).
 *
 * @return array{ulkeler:list<array>, iller:list<array>, bilinmeyen:int, ara_sunucu:int, ara_sunucu_adres:int, kesik:bool, toplam:int}
 */
function zo_konumlar(array $a, bool $ham): array
{
    $id = zr_kimlik();
    $sonuc = ['ulkeler' => [], 'iller' => [], 'bilinmeyen' => 0, 'ara_sunucu' => 0, 'ara_sunucu_adres' => 0, 'kesik' => false, 'toplam' => 0];

    $satirlar = zr_sorgu(
        'SELECT z.ip, COUNT(DISTINCT ' . $id . ') AS kisi, COUNT(*) AS sayfa
           FROM ziyaretler z
          WHERE ' . zr_kosul($a['bas'], $a['bit'], $ham) . "
          GROUP BY z.ip
          ORDER BY kisi DESC
          LIMIT " . (ZO_KONUM_ADRES_TAVANI + 1)
    );

    if (count($satirlar) > ZO_KONUM_ADRES_TAVANI) {
        $sonuc['kesik'] = true;
        array_pop($satirlar);
    }

    $araSunucu = zo_ara_sunucular($a, $ham);
    $ulke = [];
    $il = [];

    foreach ($satirlar as $s) {
        $ip = (string) $s['ip'];
        $kisi = (int) $s['kisi'];
        $sayfa = (int) $s['sayfa'];
        $sonuc['toplam'] += $kisi;

        if ($ip !== '' && isset($araSunucu[$ip])) {
            $sonuc['ara_sunucu'] += $kisi;
            $sonuc['ara_sunucu_adres']++;
            continue;
        }

        $k = $ip !== '' ? ip_konum($ip) : null;

        if ($k === null) {
            $sonuc['bilinmeyen'] += $kisi;
            continue;
        }

        $ulke[$k['ulke']] ??= ['kod' => $k['ulke'], 'ad' => $k['ulke_ad'], 'kisi' => 0, 'sayfa' => 0];
        $ulke[$k['ulke']]['kisi'] += $kisi;
        $ulke[$k['ulke']]['sayfa'] += $sayfa;

        if ($k['ulke'] === 'TR') {
            $ad = $k['il'] !== '' ? $k['il'] : 'İl bilinmiyor';
            $il[$ad] ??= ['ad' => $ad, 'kisi' => 0, 'sayfa' => 0];
            $il[$ad]['kisi'] += $kisi;
            $il[$ad]['sayfa'] += $sayfa;
        }
    }

    $sirala = static function (array $l): array {
        usort($l, static fn (array $x, array $y): int => $y['kisi'] <=> $x['kisi']);

        return array_values($l);
    };
    $sonuc['ulkeler'] = $sirala($ulke);
    $sonuc['iller'] = $sirala($il);

    return $sonuc;
}

/**
 * Saatler: giriş saatine göre oturum, ortalama kalma süresi ve kalma süresi dağılımı.
 * Oturum burada günlük yaklaşık değerdir: aynı ziyaretçinin aynı gündeki sayfaları.
 *
 * @return array{saat:list<array{saat:int,oturum:int,ort_sure:?float}>, dilim:list<array{ad:string,oturum:int}>, ortalama:?float, oturum:int}
 */
function zo_saatler(array $a, bool $ham): array
{
    $id = zr_kimlik();
    $sureAlan = ziyaret_yeni_sema() ? 'MAX(z.sure)' : '0';
    $sonuc = ['saat' => [], 'dilim' => [], 'ortalama' => null, 'oturum' => 0];
    $saat = array_fill(0, 24, ['oturum' => 0, 'sure' => 0]);
    $dilimler = [[60, '1 dakikadan az'], [300, '1–5 dakika'], [900, '5–15 dakika'], [1800, '15–30 dakika'], [3600, '30–60 dakika'], [PHP_INT_MAX, '1 saatten fazla']];
    $dilim = array_fill(0, count($dilimler), 0);
    $toplamSure = 0;

    // Oturumlar veritabaninda toplanir (buyuk araliklarda satirlar PHP'ye tasinmasin)
    $ic = 'SELECT HOUR(MIN(z.zaman)) AS saat,
                  TIMESTAMPDIFF(SECOND, MIN(z.zaman), MAX(z.zaman)) + ' . $sureAlan . ' AS sure
             FROM ziyaretler z
            WHERE ' . zr_kosul($a['bas'], $a['bit'], $ham) . '
            GROUP BY ' . $id . ', DATE(z.zaman)';

    foreach (zr_sorgu('SELECT t.saat, COUNT(*) AS n, SUM(GREATEST(t.sure, 0)) AS toplam FROM (' . $ic . ') t GROUP BY t.saat') as $r) {
        $saat[(int) $r['saat']] = ['oturum' => (int) $r['n'], 'sure' => (int) $r['toplam']];
        $toplamSure += (int) $r['toplam'];
    }

    $durum = 'CASE';
    foreach ($dilimler as $i => [$ust]) {
        $durum .= $ust === PHP_INT_MAX ? ' ELSE ' . $i : ' WHEN t.sure < ' . $ust . ' THEN ' . $i;
    }
    $durum .= ' END';

    foreach (zr_sorgu('SELECT ' . $durum . ' AS d, COUNT(*) AS n FROM (' . $ic . ') t GROUP BY d') as $r) {
        $dilim[(int) $r['d']] = (int) $r['n'];
    }

    $sonuc['oturum'] = array_sum(array_column($saat, 'oturum'));
    $sonuc['ortalama'] = $sonuc['oturum'] > 0 ? $toplamSure / $sonuc['oturum'] : null;

    foreach ($saat as $i => $v) {
        $sonuc['saat'][] = ['saat' => $i, 'oturum' => $v['oturum'], 'ort_sure' => $v['oturum'] > 0 ? $v['sure'] / $v['oturum'] : null];
    }

    foreach ($dilimler as $i => [, $ad]) {
        $sonuc['dilim'][] = ['ad' => $ad, 'oturum' => $dilim[$i]];
    }

    return $sonuc;
}

/** "2 sa 5 dk" / "4 dk 10 sn" / "12 sn" */
function zo_sure(int $saniye): string
{
    if ($saniye <= 0) {
        return 'tek sayfa';
    }

    if ($saniye >= 3600) {
        return intdiv($saniye, 3600) . ' sa ' . intdiv($saniye % 3600, 60) . ' dk';
    }

    return zr_sure((float) $saniye);
}

/* ------------------------------------------------------------------ *
 * Gunluk ziyaretciler (panel: istatistik.php > Gunluk ziyaretciler)
 * ------------------------------------------------------------------ */

const ZO_GUNLUK_KISI_TAVANI = 20000;
const ZO_GUNLUK_YOL_TAVANI = 100;

/**
 * Seçilen günün ziyaretçileri: her satır bir cihaz/tarayıcı, en son görülen önce.
 *
 * Dersyuvasi'ndaki "Yonetim > Ziyaretciler" gorunumunun Valentra karsiligi
 * (09.12.2026, site sahibi: "dersyuvasinda kurdugun ziyaretci sayisi
 * platformunun aynisini valentra icin de kur"). Oturumlar sekmesinden farki:
 * bir gunun butun ziyaretcileri tek tabloda; il, ulke, kanal ve adrese gore
 * suzulebiliyor.
 *
 * HIZ (09.12.2026, site sahibi: "ekranlar calismiyor, neden bu kadar yavas"):
 * ilk surum gunun butun sayfa goruntulemelerini (60 bine kadar satir, her
 * birinde kanal hesabi) PHP'ye cekiyordu; paylasimli sunucuda bellek/sure
 * sinirina takiliyordu. Artik kisi basina ozet veritabaninda cikariliyor
 * (GROUP BY), ilk/son/giris satirlari kimlikle birlestiriliyor ve kanal
 * yalnizca her kisinin giris satiri icin hesaplaniyor. Gezilen sayfalarin
 * listesi ayri: yalnizca ekranda gosterilen kisiler icin (zo_gunluk_yollar).
 *
 * @return array{kisiler:list<array<string,mixed>>, kesik:bool}
 */
function zo_gunluk(string $gun, bool $ham): array
{
    $id = zr_kimlik();
    $yeni = ziyaret_yeni_sema();
    $ic = db()->quote(ZIYARET_IC_GECIS);

    $ozet = 'SELECT ' . $id . ' AS kimlik, MIN(z.id) AS ilk_id, MAX(z.id) AS son_id, COUNT(*) AS sayfa,
                    MIN(CASE WHEN z.yonlendiren <> ' . $ic . ' THEN z.id END) AS giris_id, MAX(z.ip) AS ip
               FROM ziyaretler z
              WHERE ' . zr_kosul($gun, $gun, $ham) . '
              GROUP BY kimlik
              ORDER BY son_id DESC
              LIMIT ' . (ZO_GUNLUK_KISI_TAVANI + 1);

    $satirlar = zr_sorgu(
        'SELECT t.kimlik, t.sayfa, t.ip, t.giris_id, f.zaman AS ilk, l.zaman AS son,
                f.yol AS ilk_yol, f.baslik AS ilk_baslik, l.yol AS son_yol, l.baslik AS son_baslik, '
        . ($yeni ? 'l.sure AS son_sure, f.cihaz, f.tarayici, f.isletim, ' : "0 AS son_sure, '' AS cihaz, '' AS tarayici, '' AS isletim, ")
        . 'g.yonlendiren, ' . zr_kanal_ifadesi('g') . ' AS kanal
           FROM (' . $ozet . ') t
           JOIN ziyaretler f ON f.id = t.ilk_id
           JOIN ziyaretler l ON l.id = t.son_id
           LEFT JOIN ziyaretler g ON g.id = t.giris_id
          ORDER BY t.son_id DESC'
    );

    $kesik = count($satirlar) > ZO_GUNLUK_KISI_TAVANI;

    if ($kesik) {
        array_pop($satirlar);
    }

    $araSunucu = zo_ara_sunucular(['bas' => $gun, 'bit' => $gun], $ham);
    $kisiler = [];

    foreach ($satirlar as $s) {
        $ip = (string) $s['ip'];
        $ara = $ip !== '' && isset($araSunucu[$ip]);
        $konum = $ip !== '' && !$ara ? ip_konum($ip) : null;
        $ilk = substr((string) $s['ilk'], 11, 8);
        $son = substr((string) $s['son'], 11, 8);

        $kisiler[] = [
            'kimlik'      => (string) $s['kimlik'],
            'ip'          => $ip,
            'ilk'         => $ilk,
            'son'         => $son,
            'cihaz'       => (string) $s['cihaz'],
            'tarayici'    => (string) $s['tarayici'],
            'isletim'     => (string) $s['isletim'],
            // Gunun butun sayfalari site ici gecisse (dun gelip gece yarisini gecen okur) kanal "site ici".
            'kanal'       => $s['giris_id'] === null ? 'ic' : (string) $s['kanal'],
            'yonlendiren' => (string) ($s['yonlendiren'] ?? ''),
            'giris'       => (string) ($s['ilk_baslik'] !== '' ? $s['ilk_baslik'] : $s['ilk_yol']),
            'cikis'       => (string) ($s['son_baslik'] !== '' ? $s['son_baslik'] : $s['son_yol']),
            'sayfa'       => (int) $s['sayfa'],
            'il'          => $ara ? 'Ara sunucu' : ($konum === null
                ? 'Bilinmiyor'
                : ($konum['ulke'] === 'TR' ? ($konum['il'] !== '' ? $konum['il'] : 'Türkiye (il bilinmiyor)') : 'Yurt dışı: ' . $konum['ulke_ad'])),
            // Sitede kalma: ilk sayfadan son sayfanin acilisina + son sayfada gecen sure.
            'sure'        => max(0, zo_saniye($son) - zo_saniye($ilk)) + (int) $s['son_sure'],
        ];
    }

    return ['kisiler' => $kisiler, 'kesik' => $kesik];
}

/**
 * Verilen ziyaretçilerin o gün gezdiği sayfalar, sırasıyla.
 *
 * @param list<string> $kimlikler
 * @return array<string, list<array{0:string,1:string,2:string}>> kimlik => [[saat, yol, başlık], ...]
 */
function zo_gunluk_yollar(string $gun, bool $ham, array $kimlikler): array
{
    $kimlikler = array_values(array_unique(array_filter($kimlikler, static fn ($k): bool => $k !== '')));

    if ($kimlikler === []) {
        return [];
    }

    $id = zr_kimlik();
    $liste = implode(',', array_map(static fn (string $k): string => db()->quote($k), $kimlikler));
    $sonuc = [];

    foreach (zr_sorgu(
        'SELECT ' . $id . ' AS kimlik, z.zaman, z.yol, z.baslik
           FROM ziyaretler z
          WHERE ' . zr_kosul($gun, $gun, $ham) . ' AND ' . $id . ' IN (' . $liste . ')
          ORDER BY z.id
          LIMIT 40000'
    ) as $s) {
        $k = (string) $s['kimlik'];

        if (count($sonuc[$k] ?? []) < ZO_GUNLUK_YOL_TAVANI) {
            $sonuc[$k][] = [substr((string) $s['zaman'], 11, 8), (string) $s['yol'], (string) $s['baslik']];
        }
    }

    return $sonuc;
}

/** "SS:DD:ss" -> gün içindeki saniye */
function zo_saniye(string $saat): int
{
    $p = array_map('intval', explode(':', $saat));

    return $p[0] * 3600 + ($p[1] ?? 0) * 60 + ($p[2] ?? 0);
}

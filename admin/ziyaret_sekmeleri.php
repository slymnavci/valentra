<?php
declare(strict_types=1);

/**
 * istatistik.php'nin Ziyaretçiler / Konumlar / Saatler sekmeleri (29.11.2026);
 * Günlük ziyaretçiler ve Botlar (09.12.2026).
 * Değişkenler istatistik.php'den gelir: $sekme, $sekmeVeri, $a, $ham, $adres.
 * Veri: includes/ziyaret_oturum.php, includes/ziyaret_bot.php.
 */

$sayiB = static fn (int|float $n): string => number_format((float) $n, 0, ',', '.');
$saatB = static fn (string $t): string => date('H:i', strtotime($t) ?: 0);
$gunB = static fn (string $t): string => date('d.m.Y', strtotime($t) ?: 0);
$cihazAd = ['mobil' => 'Telefon', 'masaustu' => 'Bilgisayar', 'tablet' => 'Tablet'];
$konumNotu = ip_konum_hazir()
    ? ''
    : 'Konum verisi sunucuya henüz yüklenmedi; “IP konum verisi” iş akışı çalışınca il ve ülke görünür.';
?>

<?php if ($konumNotu !== '' && !in_array($sekme, ['saatler', 'botlar'], true)): ?>
    <div class="uyari" style="margin-top:14px;"><?= e($konumNotu) ?></div>
<?php endif; ?>

<?php if ($sekme === 'ziyaretciler'): ?>
<div class="kutu" style="margin-top:14px;">
    <div class="rapor-baslik">
        <h2 style="margin:0;">Ziyaretçiler: ne zaman girdi, ne zaman ayrıldı, nereden geldi</h2>
        <span class="ipucu">son <?= count($sekmeVeri) ?> oturum, en yeni önce</span>
    </div>
    <p class="ipucu">Bir oturum: aynı cihazın art arda açtığı sayfalar; <?= ZO_OTURUM_ARASI ?> dakikadan uzun ara verilirse yeni oturum sayılır.
        Ayrılma zamanı son sayfanın açıldığı an + o sayfada geçirdiği süredir.</p>
    <?php if ($sekmeVeri === []): ?>
        <p class="ipucu">Bu aralıkta ziyaretçi yok.</p>
    <?php else: ?>
        <div class="tablo-kaydir">
            <table class="liste-tablo">
                <thead><tr>
                    <th>Gün</th><th>Giriş</th><th>Ayrılış</th><th class="sag">Sitede kaldı</th><th class="sag">Sayfa</th>
                    <th>Konum</th><th>Geldiği yer</th><th>İlk / son sayfa</th><th>Cihaz</th><th>IP</th><th></th>
                </tr></thead>
                <tbody>
                <?php foreach ($sekmeVeri as $o): ?>
                    <tr>
                        <td style="white-space:nowrap;"><?= e($gunB((string) $o['giris'])) ?></td>
                        <td><strong><?= e($saatB((string) $o['giris'])) ?></strong></td>
                        <td><?= e($saatB((string) $o['cikis'])) ?></td>
                        <td class="sag" style="white-space:nowrap;"><?= e(zo_sure((int) $o['sure'])) ?></td>
                        <td class="sag"><?= (int) $o['sayfa'] ?></td>
                        <td style="white-space:nowrap;">
                            <?php if ($o['ara_sunucu']): ?>
                                <span class="ipucu" title="Bu adresi çok sayıda farklı cihaz kullanıyor (hosting/ara sunucu); konumu okurun konumu değil.">ara sunucu</span>
                            <?php elseif (is_array($o['konum'])): ?>
                                <?= e($o['konum']['il'] !== '' ? $o['konum']['il'] . ', ' : '') ?><?= e($o['konum']['ulke_ad']) ?>
                            <?php else: ?>
                                <span class="ipucu">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="kirp"><?= e($o['yonlendiren'] !== '' ? (string) $o['yonlendiren'] : 'doğrudan') ?></td>
                        <td class="kirp" title="<?= e((string) $o['ilk_sayfa'] . ' → ' . (string) $o['son_sayfa']) ?>">
                            <?= e((string) $o['ilk_sayfa']) ?><?php if ((int) $o['sayfa'] > 1): ?> <span class="ipucu">→ <?= e((string) $o['son_sayfa']) ?></span><?php endif; ?>
                        </td>
                        <td><?= e($cihazAd[(string) $o['cihaz']] ?? '') ?></td>
                        <td><code><?= e((string) $o['ip']) ?></code></td>
                        <td><a href="<?= e($adres(['sekme' => null, 'kisi' => (string) $o['kimlik']])) ?>#ziyaretciler">gezinti</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php elseif ($sekme === 'konumlar'): ?>
<?php
$kv = $sekmeVeri;
$bilinen = max(1, $kv['toplam'] - $kv['bilinmeyen'] - $kv['ara_sunucu']);
$cubuk = static function (int $deger, int $enCok): string {
    $y = $enCok > 0 ? max(1, (int) round($deger / $enCok * 100)) : 0;

    return '<span style="display:inline-block;height:10px;border-radius:5px;background:var(--altin,#c9a227);width:' . $y . '%;max-width:100%;"></span>';
};
?>
<div class="kutu" style="margin-top:14px;">
    <p class="ipucu" style="margin-top:0;">Konum, ziyaretçinin IP adresinden sitenin kendi sunucusundaki veriyle bulunur; adres dışarıya gönderilmez.
        İl bilgisi yaklaşıktır (mobil hatlarda operatörün merkezi görünebilir).
        <?php if ($kv['ara_sunucu'] > 0): ?>
            <?= $sayiB($kv['ara_sunucu']) ?> ziyaretçi, çok sayıda cihazın paylaştığı <?= $sayiB($kv['ara_sunucu_adres']) ?> adresten (hosting / ara sunucu) geldiği için konuma katılmadı.
        <?php endif; ?>
        <?php if ($kv['bilinmeyen'] > 0): ?><?= $sayiB($kv['bilinmeyen']) ?> ziyaretçinin konumu bulunamadı.<?php endif; ?>
        <?php if ($kv['kesik']): ?>Çok büyük aralık: en çok ziyaret eden <?= $sayiB(ZO_KONUM_ADRES_TAVANI) ?> adres hesaba katıldı.<?php endif; ?>
    </p>
    <div class="rapor-iki" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:18px;">
        <div>
            <h2 style="margin-top:0;">Ülkeler</h2>
            <?php if ($kv['ulkeler'] === []): ?><p class="ipucu">Veri yok.</p><?php else: $enCok = (int) $kv['ulkeler'][0]['kisi']; ?>
            <table class="liste-tablo">
                <thead><tr><th>Ülke</th><th class="sag">Ziyaretçi</th><th class="sag">Pay</th><th style="width:35%;"></th><th class="sag">Sayfa</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($kv['ulkeler'], 0, 40) as $u): ?>
                    <tr><td><?= e((string) $u['ad']) ?></td><td class="sag"><strong><?= $sayiB($u['kisi']) ?></strong></td>
                        <td class="sag">%<?= number_format($u['kisi'] / $bilinen * 100, 1, ',', '.') ?></td>
                        <td><?= $cubuk((int) $u['kisi'], $enCok) ?></td><td class="sag"><?= $sayiB($u['sayfa']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <div>
            <h2 style="margin-top:0;">Türkiye’de iller</h2>
            <?php if ($kv['iller'] === []): ?><p class="ipucu">Veri yok.</p><?php else: $enCok = (int) $kv['iller'][0]['kisi']; $trToplam = max(1, array_sum(array_column($kv['iller'], 'kisi'))); ?>
            <table class="liste-tablo">
                <thead><tr><th>İl</th><th class="sag">Ziyaretçi</th><th class="sag">Pay</th><th style="width:35%;"></th><th class="sag">Sayfa</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($kv['iller'], 0, 81) as $i): ?>
                    <tr><td><?= e((string) $i['ad']) ?></td><td class="sag"><strong><?= $sayiB($i['kisi']) ?></strong></td>
                        <td class="sag">%<?= number_format($i['kisi'] / $trToplam * 100, 1, ',', '.') ?></td>
                        <td><?= $cubuk((int) $i['kisi'], $enCok) ?></td><td class="sag"><?= $sayiB($i['sayfa']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php elseif ($sekme === 'saatler'): ?>
<?php
$sv = $sekmeVeri;
$enCokSaat = max(1, max(array_column($sv['saat'], 'oturum') ?: [1]));
$enCokDilim = max(1, max(array_column($sv['dilim'], 'oturum') ?: [1]));
?>
<div class="kutu" style="margin-top:14px;">
    <div class="rapor-baslik">
        <h2 style="margin:0;">Ziyaretçiler hangi saatlerde geliyor, ne kadar kalıyor</h2>
        <span class="ipucu"><?= $sayiB($sv['oturum']) ?> günlük oturum · ortalama kalma: <strong><?= e($sv['ortalama'] !== null ? zo_sure((int) round($sv['ortalama'])) : '—') ?></strong></span>
    </div>
    <p class="ipucu">Burada bir oturum, aynı cihazın aynı gün açtığı sayfaların tamamıdır (ilk giriş ile son sayfadan ayrılış arası).</p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:18px;">
        <div>
            <h3>Giriş saatine göre</h3>
            <table class="liste-tablo">
                <thead><tr><th>Saat</th><th class="sag">Oturum</th><th style="width:45%;"></th><th class="sag">Ort. kalma</th></tr></thead>
                <tbody>
                <?php foreach ($sv['saat'] as $s): ?>
                    <tr><td style="white-space:nowrap;"><?= sprintf('%02d:00–%02d:59', $s['saat'], $s['saat']) ?></td>
                        <td class="sag"><?= $sayiB($s['oturum']) ?></td>
                        <td><span style="display:inline-block;height:10px;border-radius:5px;background:var(--altin,#c9a227);width:<?= max($s['oturum'] > 0 ? 1 : 0, (int) round($s['oturum'] / $enCokSaat * 100)) ?>%;"></span></td>
                        <td class="sag"><?= e($s['ort_sure'] !== null ? zo_sure((int) round($s['ort_sure'])) : '—') ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div>
            <h3>Sitede kalma süresi</h3>
            <table class="liste-tablo">
                <thead><tr><th>Süre</th><th class="sag">Oturum</th><th class="sag">Pay</th><th style="width:40%;"></th></tr></thead>
                <tbody>
                <?php foreach ($sv['dilim'] as $d): ?>
                    <tr><td><?= e($d['ad']) ?></td><td class="sag"><?= $sayiB($d['oturum']) ?></td>
                        <td class="sag">%<?= number_format($d['oturum'] / max(1, $sv['oturum']) * 100, 1, ',', '.') ?></td>
                        <td><span style="display:inline-block;height:10px;border-radius:5px;background:var(--altin,#c9a227);width:<?= max($d['oturum'] > 0 ? 1 : 0, (int) round($d['oturum'] / $enCokDilim * 100)) ?>%;"></span></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="ipucu">“1 dakikadan az” içinde tek sayfa açıp hemen çıkanlar da var.</p>
        </div>
    </div>
</div>
<?php elseif ($sekme === 'gunluk'): ?>
<?php
$kisiler = $sekmeVeri['kisiler'];
$kanalAd = zr_kanal_adlari();
// Suzgec: kanal, il (konum etiketi), adres
$sKanal = (string) ($_GET['kanal'] ?? '');
$sKanal = isset($kanalAd[$sKanal]) ? $sKanal : '';
$sIl = mb_substr(trim((string) ($_GET['il'] ?? '')), 0, 80, 'UTF-8');
$sIp = (string) preg_replace('/[^0-9a-fA-F:.]/', '', (string) ($_GET['ip'] ?? ''));
$gosterilen = array_values(array_filter($kisiler, static fn (array $z): bool =>
    ($sKanal === '' || $z['kanal'] === $sKanal) && ($sIl === '' || $z['il'] === $sIl) && ($sIp === '' || $z['ip'] === $sIp)));
// Gezilen sayfalar yalnizca ekrandaki (ilk 400) ve birden cok sayfa acan ziyaretciler icin okunur.
$yollar = zo_gunluk_yollar($gGun, $ham, array_column(array_filter(array_slice($gosterilen, 0, 400), static fn (array $z): bool => $z['sayfa'] > 1), 'kimlik'));
$say = static function (array $liste, string $alan): array {
    $c = [];
    foreach ($liste as $z) {
        $v = (string) $z[$alan] !== '' ? (string) $z[$alan] : 'Bilinmiyor';
        $c[$v] = ($c[$v] ?? 0) + 1;
    }
    arsort($c);

    return $c;
};
$iller = $say($kisiler, 'il');
$kanallar = $say($kisiler, 'kanal');
$cihazlar = $say($kisiler, 'cihaz');
$toplam = max(1, count($kisiler));
$yuzde = static fn (int $n): string => '%' . number_format($n / $toplam * 100, 1, ',', '.');
$gAdres = static fn (array $d): string => $adres(array_merge(['gun' => $gGun, 'kanal' => $sKanal, 'il' => $sIl, 'ip' => $sIp], $d));
$gunler = [];
for ($g = new DateTimeImmutable($a['bit']); $g->format('Y-m-d') >= $a['bas'] && count($gunler) < 31; $g = $g->modify('-1 day')) {
    $gunler[] = $g->format('Y-m-d');
}
?>
<div class="kutu" style="margin-top:14px;">
    <div class="rapor-baslik">
        <h2 style="margin:0;">Günlük ziyaretçiler · <?= e($gunB($gGun)) ?> <span class="rozet"><?= $sayiB(count($kisiler)) ?><?= $sekmeVeri['kesik'] ? '+' : '' ?> kişi</span></h2>
        <?php if (count($gunler) > 1): ?>
            <form method="get" action="istatistik.php" style="display:flex;gap:6px;align-items:center;">
                <?php foreach (array_filter(['aralik' => $a['anahtar'], 'bas' => $a['anahtar'] === 'ozel' ? $a['bas'] : '', 'bit' => $a['anahtar'] === 'ozel' ? $a['bit'] : '', 'ham' => $ham ? '' : '0', 'sekme' => 'gunluk']) as $ad => $deger): ?>
                    <input type="hidden" name="<?= e($ad) ?>" value="<?= e((string) $deger) ?>">
                <?php endforeach; ?>
                <label>Gün <select name="gun" onchange="this.form.submit()">
                    <?php foreach ($gunler as $g): ?><option value="<?= e($g) ?>" <?= $g === $gGun ? 'selected' : '' ?>><?= e($gunB($g)) ?></option><?php endforeach; ?>
                </select></label>
            </form>
        <?php endif; ?>
    </div>
    <p class="ipucu">Her satır bir cihaz/tarayıcıdır; o günün bütün sayfaları sırasıyla görünür. İl ve ülke IP adresinden sitenin kendi sunucusundaki veriyle bulunur
        (yaklaşıktır; mobil hatlarda operatörün merkezi görünebilir). Çok sayıda cihazın paylaştığı adresler “ara sunucu” diye ayrılır.
        <?php if ($sekmeVeri['kesik']): ?><strong>Çok yoğun gün: en son görülen <?= $sayiB(ZO_GUNLUK_KISI_TAVANI) ?> ziyaretçi hesaba katıldı.</strong><?php endif; ?></p>
</div>

<?php if ($kisiler !== []): ?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;margin-top:14px;">
    <div class="kutu">
        <h3 style="margin-top:0;">Hangi ilden?</h3>
        <table class="liste-tablo"><tbody>
            <?php foreach (array_slice($iller, 0, 12, true) as $il => $n): ?>
                <tr><td><a href="<?= e($gAdres(['il' => $sIl === (string) $il ? null : (string) $il])) ?>"><?= e((string) $il) ?></a></td>
                    <td class="sag"><?= $sayiB($n) ?></td><td class="sag ipucu"><?= $yuzde($n) ?></td></tr>
            <?php endforeach; ?>
        </tbody></table>
        <?php if (count($iller) > 12): ?>
            <details><summary>Tümü (<?= count($iller) ?>)</summary><table class="liste-tablo"><tbody>
                <?php foreach (array_slice($iller, 12, null, true) as $il => $n): ?>
                    <tr><td><a href="<?= e($gAdres(['il' => (string) $il])) ?>"><?= e((string) $il) ?></a></td><td class="sag"><?= $sayiB($n) ?></td></tr>
                <?php endforeach; ?>
            </tbody></table></details>
        <?php endif; ?>
    </div>
    <div class="kutu">
        <h3 style="margin-top:0;">Nereden geldiler?</h3>
        <table class="liste-tablo"><tbody>
            <?php foreach ($kanallar as $k => $n): ?>
                <tr><td><a href="<?= e($gAdres(['kanal' => $sKanal === (string) $k ? null : (string) $k])) ?>"><?= e($kanalAd[(string) $k] ?? (string) $k) ?></a></td>
                    <td class="sag"><?= $sayiB($n) ?></td><td class="sag ipucu"><?= $yuzde($n) ?></td></tr>
            <?php endforeach; ?>
        </tbody></table>
    </div>
    <div class="kutu">
        <h3 style="margin-top:0;">Cihaz</h3>
        <table class="liste-tablo"><tbody>
            <?php foreach ($cihazlar as $c => $n): ?>
                <tr><td><?= e($cihazAd[(string) $c] ?? (string) $c) ?></td><td class="sag"><?= $sayiB($n) ?></td><td class="sag ipucu"><?= $yuzde($n) ?></td></tr>
            <?php endforeach; ?>
        </tbody></table>
    </div>
</div>
<?php endif; ?>

<div class="kutu" style="margin-top:14px;">
    <form method="get" action="istatistik.php" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:10px;">
        <?php foreach (array_filter(['aralik' => $a['anahtar'], 'bas' => $a['anahtar'] === 'ozel' ? $a['bas'] : '', 'bit' => $a['anahtar'] === 'ozel' ? $a['bit'] : '', 'ham' => $ham ? '' : '0', 'sekme' => 'gunluk', 'gun' => $gGun]) as $ad => $deger): ?>
            <input type="hidden" name="<?= e($ad) ?>" value="<?= e((string) $deger) ?>">
        <?php endforeach; ?>
        <label>Kaynak <select name="kanal"><option value="">Hepsi</option>
            <?php foreach ($kanalAd as $k => $ad): if ($k === 'ic') { continue; } ?><option value="<?= e($k) ?>" <?= $k === $sKanal ? 'selected' : '' ?>><?= e($ad) ?></option><?php endforeach; ?>
        </select></label>
        <label>İl <select name="il"><option value="">Hepsi</option>
            <?php foreach ($iller as $il => $n): ?><option <?= (string) $il === $sIl ? 'selected' : '' ?>><?= e((string) $il) ?></option><?php endforeach; ?>
        </select></label>
        <label>IP <input type="text" name="ip" value="<?= e($sIp) ?>" placeholder="ör. 85.105.1.2" size="16"></label>
        <button type="submit" class="dugme">Süz</button>
        <?php if ($sKanal !== '' || $sIl !== '' || $sIp !== ''): ?><a href="<?= e($adres(['gun' => $gGun])) ?>">Süzgeci kaldır</a><?php endif; ?>
    </form>
    <?php if ($gosterilen === []): ?>
        <p class="ipucu">Bu seçime uyan ziyaretçi yok.</p>
    <?php else: ?>
        <div class="tablo-kaydir">
            <table class="liste-tablo">
                <thead><tr><th>Saat</th><th>Cihaz</th><th>Konum</th><th>Geldiği yer</th><th class="sag">Sayfa</th><th class="sag">Sitede kaldı</th><th>Gezdiği sayfalar</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($gosterilen, 0, 400) as $z): ?>
                    <tr>
                        <td style="white-space:nowrap;"><?= e(substr((string) $z['ilk'], 0, 5)) ?>–<?= e(substr((string) $z['son'], 0, 5)) ?></td>
                        <td><?= e($cihazAd[(string) $z['cihaz']] ?? '—') ?>
                            <?php if ($z['tarayici'] !== '' || $z['isletim'] !== ''): ?><br><small class="ipucu"><?= e(trim($z['tarayici'] . ' · ' . $z['isletim'], ' ·')) ?></small><?php endif; ?></td>
                        <td style="white-space:nowrap;"><?= e((string) $z['il']) ?>
                            <?php if ($z['ip'] !== ''): ?><br><small><a href="<?= e($gAdres(['ip' => $sIp === $z['ip'] ? null : (string) $z['ip']])) ?>"><code><?= e((string) $z['ip']) ?></code></a></small><?php endif; ?></td>
                        <td><?= e($kanalAd[(string) $z['kanal']] ?? (string) $z['kanal']) ?>
                            <?php if ($z['yonlendiren'] !== '' && $z['yonlendiren'] !== ZIYARET_IC_GECIS): ?><br><small class="ipucu"><?= e(mb_strimwidth((string) $z['yonlendiren'], 0, 50, '…', 'UTF-8')) ?></small><?php endif; ?></td>
                        <td class="sag"><strong><?= $sayiB((int) $z['sayfa']) ?></strong></td>
                        <td class="sag" style="white-space:nowrap;"><?= e(zo_sure((int) $z['sure'])) ?></td>
                        <td class="kirp" style="max-width:420px;">
                            <span class="ipucu">Girdi:</span> <?= e((string) $z['giris']) ?>
                            <?php if ((int) $z['sayfa'] > 1): ?><br><span class="ipucu">Son baktığı:</span> <strong><?= e((string) $z['cikis']) ?></strong><?php endif; ?>
                            <?php $zy = $yollar[$z['kimlik']] ?? []; if (count($zy) > 1): ?>
                                <details><summary><?= (int) $z['sayfa'] > count($zy) ? 'İlk ' . count($zy) . ' sayfa' : count($zy) . ' sayfanın hepsi' ?></summary>
                                    <ol style="margin:6px 0 0;padding-left:20px;">
                                        <?php foreach ($zy as [$saat, $yol, $baslik]): ?>
                                            <li><small><?= e(substr((string) $saat, 0, 5)) ?></small> <a href="<?= e((string) $yol) ?>" target="_blank" rel="noopener"><?= e((string) ($baslik !== '' ? $baslik : $yol)) ?></a></li>
                                        <?php endforeach; ?>
                                    </ol>
                                </details>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="ipucu"><?= $sayiB(count($gosterilen)) ?> ziyaretçi<?= count($gosterilen) > 400 ? ' (en son görülen 400 tanesi gösteriliyor)' : '' ?>.
            “Sitede kaldı”: ilk sayfadan son sayfaya kadar geçen süre + son sayfada geçirdiği süre (tarayıcının ölçtüğü). Bir ziyaretçinin en çok <?= ZO_GUNLUK_YOL_TAVANI ?> sayfası listelenir.</p>
    <?php endif; ?>
</div>

<?php elseif ($sekme === 'botlar'): ?>
<?php
$bv = $sekmeVeri;
$durumKisa = ['dogrulandi' => 'doğrulandı', 'sahte' => 'sahte', 'dogrulanamadi' => 'doğrulanamadı'];
?>
<div class="kutu" style="margin-top:14px;">
    <div class="rapor-baslik">
        <h2 style="margin:0;">Botlar: kim geldi, hangi sayfalara baktı</h2>
        <span class="ipucu"><?= $sayiB($bv['toplam']) ?> istek</span>
    </div>
    <p class="ipucu">Arama motoru tarayıcıları, yapay zekâ botları, bağlantı önizlemeleri ve otomatik programlar. Bunlar ziyaretçi sayısına hiç eklenmez; burada ayrıca sayılır.
        Googlebot'un düzenli gelmesi sitenin Google'da güncel kalması için iyidir.
        <strong>Googlebot, Bingbot, YandexBot ve Applebot adresinden (ters DNS) denetlenir:</strong> “doğrulandı” gerçek arama motorudur,
        “sahte” kendini öyle tanıtan başka bir programdır. Adresler saklanmaz; kayıtlar <?= ZIYARET_BOT_SAKLAMA_GUN ?> gün tutulur.</p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;">
        <?php foreach (BOT_TURLERI as $t => $ad): ?>
            <div class="kutu" style="margin:0;background:#f7f9fc;">
                <div class="ipucu"><?= e($ad) ?></div>
                <div style="font-size:1.5em;font-weight:700;<?= $t === 'sahte' && $bv['turler'][$t] > 0 ? 'color:#b3261e;' : '' ?>"><?= $sayiB($bv['turler'][$t]) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:14px;margin-top:14px;">
    <div class="kutu">
        <h3 style="margin-top:0;">Botlar</h3>
        <?php if ($bv['botlar'] === []): ?>
            <p class="ipucu">Bu aralıkta bot kaydı yok. (Kayıt bu özellikle başladı; önceki günler boş görünür.)</p>
        <?php else: ?>
            <table class="liste-tablo">
                <thead><tr><th>Bot</th><th>Tür</th><th class="sag">İstek</th><th>Doğrulama</th><th>Son görülme</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($bv['botlar'], 0, 60) as $b): ?>
                    <tr>
                        <td><?= e((string) $b['ad']) ?></td>
                        <td class="ipucu"><?= e(BOT_TURLERI[$b['tur']] ?? '') ?></td>
                        <td class="sag"><strong><?= $sayiB((int) $b['istek']) ?></strong></td>
                        <td><?php $p = []; foreach ($b['durumlar'] as $d => $n) { $p[] = $sayiB($n) . ' ' . ($durumKisa[$d] ?? $d); } ?>
                            <?= $p !== [] ? e(implode(' · ', $p)) : '<span class="ipucu">—</span>' ?></td>
                        <td style="white-space:nowrap;"><?= e(date('d.m H:i', strtotime((string) $b['son']) ?: 0)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <div class="kutu">
        <h3 style="margin-top:0;">Doğrulanmış arama botlarının taradığı sayfalar</h3>
        <?php if ($bv['sayfalar'] === []): ?>
            <p class="ipucu">Veri yok.</p>
        <?php else: ?>
            <table class="liste-tablo">
                <thead><tr><th>Adres</th><th class="sag">İstek</th></tr></thead>
                <tbody>
                <?php foreach ($bv['sayfalar'] as $s): ?>
                    <tr><td class="kirp"><a href="<?= e($s['yol']) ?>" target="_blank" rel="noopener"><?= e($s['yol']) ?></a></td><td class="sag"><?= $sayiB($s['istek']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php if (count($bv['gunler']) > 1): ?>
            <h3>Günlere göre</h3>
            <table class="liste-tablo"><tbody>
                <?php foreach (array_reverse($bv['gunler'], true) as $g => $n): ?>
                    <tr><td><?= e($gunB($g)) ?></td><td class="sag"><?= $sayiB($n) ?></td></tr>
                <?php endforeach; ?>
            </tbody></table>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>


<p class="ipucu" style="margin-top:18px;">Konum verisi: <a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a> (CC BY 4.0).</p>

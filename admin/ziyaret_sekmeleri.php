<?php
declare(strict_types=1);

/**
 * istatistik.php'nin Ziyaretçiler / Konumlar / Saatler sekmeleri (29.11.2026).
 * Değişkenler istatistik.php'den gelir: $sekme, $sekmeVeri, $a, $ham, $adres.
 * Veri: includes/ziyaret_oturum.php.
 */

$sayiB = static fn (int|float $n): string => number_format((float) $n, 0, ',', '.');
$saatB = static fn (string $t): string => date('H:i', strtotime($t) ?: 0);
$gunB = static fn (string $t): string => date('d.m.Y', strtotime($t) ?: 0);
$cihazAd = ['mobil' => 'Telefon', 'masaustu' => 'Bilgisayar', 'tablet' => 'Tablet'];
$konumNotu = ip_konum_hazir()
    ? ''
    : 'Konum verisi sunucuya henüz yüklenmedi; “IP konum verisi” iş akışı çalışınca il ve ülke görünür.';
?>

<?php if ($konumNotu !== '' && $sekme !== 'saatler'): ?>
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
<?php endif; ?>

<p class="ipucu" style="margin-top:18px;">Konum verisi: <a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a> (CC BY 4.0).</p>

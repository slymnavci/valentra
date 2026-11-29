#!/usr/bin/env python3
"""DB-IP "IP to City Lite" CSV'sinden sitenin kullandigi kucuk konum dosyalarini uretir.

Kullanim: olustur.py dbip-city-lite.csv.gz cikti_klasoru

Cikti (bkz. includes/ip_konum.php):
  ip4.bin    6 baytlik kayitlar: 4 bayt baslangic adresi (ag sirasi) + 2 bayt yer numarasi
  ip6.bin   18 baytlik kayitlar: 16 bayt baslangic adresi + 2 bayt yer numarasi
  yerler.json  [[ulke_kodu, il], ...]  (yer numarasi bu listedeki sira)

Turkiye icin il (DB-IP "stateprov"), diger ulkeler icin yalnizca ulke tutulur;
yan yana ayni yere dusen araliklar birlestirilir. Bos araliklar 0xFFFF ile isaretlenir.
Veri: DB-IP.com, CC BY 4.0 (panelde kaynak baglantisi var).
"""
import csv, gzip, ipaddress, json, os, struct, sys

BILINMEYEN = 0xFFFF


def main(kaynak, klasor):
    yerler, yer_no = [], {}

    def yer(ulke, il):
        anahtar = (ulke, il)
        if anahtar not in yer_no:
            yer_no[anahtar] = len(yerler)
            yerler.append([ulke, il])
        return yer_no[anahtar]

    araliklar = {4: [], 6: []}
    with gzip.open(kaynak, 'rt', encoding='utf-8', newline='') as f:
        for satir in csv.reader(f):
            if len(satir) < 6:
                continue
            bas, son, _kita, ulke, il_adi = satir[0], satir[1], satir[2], satir[3].strip().upper(), satir[4].strip()
            try:
                b, s = ipaddress.ip_address(bas), ipaddress.ip_address(son)
            except ValueError:
                continue
            if not ulke or ulke == 'ZZ':
                continue
            araliklar[b.version].append((int(b), int(s), yer(ulke, il_adi if ulke == 'TR' else '')))

    if len(yerler) >= BILINMEYEN:
        sys.exit('cok fazla yer')

    os.makedirs(klasor, exist_ok=True)
    for surum, uzunluk, dosya in ((4, 4, 'ip4.bin'), (6, 16, 'ip6.bin')):
        liste = sorted(araliklar[surum])
        kayit, onceki_son, onceki_yer = [], None, None
        for b, s, y in liste:
            if onceki_son is not None and b <= onceki_son:
                b = onceki_son + 1          # cakisan araliklar: oncekinin bittigi yerden
                if b > s:
                    continue
            if onceki_son is None or b > onceki_son + 1:
                if onceki_son is not None or b > 0:
                    bos = 0 if onceki_son is None else onceki_son + 1
                    if not kayit or kayit[-1][1] != BILINMEYEN:
                        kayit.append((bos, BILINMEYEN))
                onceki_yer = BILINMEYEN
            if y != onceki_yer:
                kayit.append((b, y))
                onceki_yer = y
            onceki_son = s
        if onceki_son is not None and onceki_son < (1 << (8 * uzunluk)) - 1:
            kayit.append((onceki_son + 1, BILINMEYEN))
        with open(os.path.join(klasor, dosya), 'wb') as f:
            for b, y in kayit:
                f.write(b.to_bytes(uzunluk, 'big') + struct.pack('>H', y))
        print(f'{dosya}: {len(liste)} aralik -> {len(kayit)} kayit, {len(kayit) * (uzunluk + 2) / 1048576:.1f} MB')

    with open(os.path.join(klasor, 'yerler.json'), 'w', encoding='utf-8') as f:
        json.dump(yerler, f, ensure_ascii=False, separators=(',', ':'))
    print(f'yerler.json: {len(yerler)} yer')


if __name__ == '__main__':
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    main(sys.argv[1], sys.argv[2])

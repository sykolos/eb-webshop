# Nyitott termékadat-problémák (az ügyfélnek megoldandó)

Állapot: 2026-12-13. Forrás: staging adatbázis (`https://ebtest.dekor26.hu`, 280 termék), a 2026-12-09-i admin import-próba és a publikus katalógus.
A fájl bővíthető: új problémát új szakaszként vagy új táblázatsorként kell hozzáadni, a megoldott sort pedig az „Állapot” oszlopban „Megoldva (dátum)” jelöléssel lezárni.

| Problématípus | Érintett termékek | Állapot |
|---|---|---|
| A. Duplikált cikkszám | 2 termék (1 cikkszám) | Nyitott |
| B. Érvénytelen cikkszám („.”) | 9 termék | Nyitott, tételes lista hiányzik |
| C. Hiányzó termékkép | 81 termék | Nyitott, tételes lista hiányzik |

Miért számít: az admin export → import visszatöltéskor ezek miatt 11 sor hibás (A + B), a kép nélküli termékek pedig szürke helyőrzővel jelennek meg a webshopban.

---

## A. Duplikált cikkszám

Ugyanaz a cikkszám két külön terméken. Az ügyfélnek el kell döntenie, hogy ez egy termék kétszer felvéve (az egyik törölhető/archiválható), vagy két különböző termék (akkor az egyik cikkszáma hibás).

| Cikkszám | Termék ID | Terméknév | Kiszerelés | Van kép? | Teendő | Állapot |
|---|---|---|---|---|---|---|
| 19-20343-200 | 222 | Courbi Kábeltálca fedél PG200 | szál (3 m) | igen | Valószínűleg ez marad | Nyitott |
| 19-20343-200 | 101 | Courbi Kábeltálca fedél PG200 | szál (3 m) | nem | Valószínűleg duplikátum: archiválni, vagy helyes cikkszámot adni | Nyitott |

Ellenőrizve 2026-12-13-án a publikus katalógus keresőjével (2 találat, azonos név és kiszerelés).

## B. Érvénytelen cikkszám: „.”

9 terméknél a cikkszám mező értéke egyetlen pont. Az ügyfélnek minden ilyen termékhez meg kell adnia a valódi gyártói/saját cikkszámot.

| Termék ID | Terméknév | Helyes cikkszám (ügyfél tölti) | Állapot |
|---|---|---|---|
| _(kitöltendő)_ | | | Nyitott |

A tételes lista a forrásadatból még nincs kigyűjtve (lásd „Hogyan frissítsük” lent).

## C. Hiányzó termékkép

81 termékhez nincs sem főkép, sem nyilvános galériakép. Az ügyfél adja a képeket (lehetőleg fehér vagy semleges háttér, legalább 800 px, JPG/PNG/WebP, max. 10 MB; SVG nem tölthető fel).

| Cikkszám | Termék ID | Terméknév | Kép beérkezett? | Állapot |
|---|---|---|---|---|
| 19-20343-200 | 101 | Courbi Kábeltálca fedél PG200 | – | Lehet, hogy nem kell (A. pont) |
| VP50 | 298 | Villámhárító pálca 50cm ( VP50 ) | | Nyitott |
| VP60 | – | Villámhárító pálca 60cm ( VP60 ) | | Nyitott |
| _(további ~78 tétel kitöltendő)_ | | | | |

A fenti három a 2026-12-13-i ellenőrzés közben előkerült példa, a teljes lista még kigyűjtendő.

---

## D. Hivatkozott, de hiányzó képfájl (éles adat, 2026-12-13)

Az éles adatbázis másolatán (főpróba) 14 termék 7 olyan régi képfájlra hivatkozik, ami az éles tárhelyen sincs meg (`storage/app/public/products/`). Ezek a termékek most is és a kiadás után is helyőrző képpel jelennek meg; nem a kiadás okozza. Teendő: új kép feltöltése az adminban (a C. ponttal együtt kezelhető).

| Cikkszám | Termék ID | Terméknév | Hiányzó fájl |
|---|---|---|---|
| 19-20211-156 | 98 | Courbi Kábeltálca PG100x60 | products/17212325207735.jpg |
| 19-20212-206 | 99 | Courbi Kábeltálca PG200x60 | products/17212325207735.jpg |
| 19-20341-100 | 100 | Courbi Kábeltálca fedél PG100 | products/17212326768999.jpg |
| 19-20343-200 | 101 | Courbi Kábeltálca fedél PG200 | products/17212326768999.jpg |
| KS20 | 115 | Sorolható bilincs 20mm | products/17213091048506.png |
| KS25 | 116 | Sorolható bilincs 25mm | products/17213091048506.png |
| KS32 | 117 | Sorolható bilincs 32mm | products/17213091048506.png |
| KS40 | 118 | Sorolható bilincs 40mm | products/17213091048506.png |
| KS50 | 119 | Sorolható bilincs 50mm | products/17213091048506.png |
| BS-2 | 151 | BS2 sorkapocs, kettes | products/17213119429385.png |
| CMT19 | 153 | Földelőbilincs 1/2 "19-22mm ( CMT19 ) | products/17213121877165.jpg |
| CMT25 | 154 | Földelőbilincs 3/4 "25-28mm ( CMT25 ) | products/17213121877165.jpg |
| CMT31 | 155 | Földelőbilincs 3/8 "31-36mm ( CMT31 ) | products/17213121877165.jpg |
| . | 177 | 3-4 Modulos ajtó nélküli elosztódoboz | products/17213141026378.jpg |

---

## Hogyan frissítsük a tételes listákat

A termékadatok csak a staging (és később az éles) adatbázisban vannak, a helyi mappában nincs forrásfájl. Két út:

1. **SQL a tárhely phpMyAdmin felületén** (a legpontosabb, a nem publikált termékeket is mutatja). Az eredményt CSV-ként a `docs/` mappába mentve a lista kitölthető:

```sql
-- B. "." cikkszám
SELECT id, serial_number, title, is_published, is_archived
FROM products
WHERE TRIM(serial_number) IN ('.', '')
ORDER BY title;

-- A. duplikált cikkszámok
SELECT p.serial_number, p.id, p.title, p.is_published, p.is_archived
FROM products p
JOIN (SELECT LOWER(TRIM(serial_number)) s FROM products GROUP BY s HAVING COUNT(*) > 1) d
  ON LOWER(TRIM(p.serial_number)) = d.s
ORDER BY p.serial_number, p.id;

-- C. kép nélküli termékek (nincs főkép és nincs nyilvános galériakép)
SELECT p.id, p.serial_number, p.title, p.is_published, p.is_archived
FROM products p
WHERE (p.image IS NULL OR p.image = '')
  AND NOT EXISTS (
    SELECT 1 FROM product_media m
    WHERE m.product_id = p.id AND m.kind = 'image' AND m.is_public = 1
  )
ORDER BY p.serial_number;
```

(A tábla- és oszlopnevek a migrációkból ellenőrizve.) Megjegyzés: a C. lekérdezés a fájl meglétét nem nézi, csak az adatbázis-hivatkozást; a webshop a hiányzó fájlt is helyőrzővel mutatja.

2. **A publikus katalógus végigolvasása** (bejelentkezés nélkül, kb. 24 oldal): csak a publikált termékeket látja, de belépés nem kell hozzá.

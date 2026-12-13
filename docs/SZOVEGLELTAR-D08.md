# Szövegleltár – D08 végleges tartalmak

Készült: 2026-12-13. Forrás: a `resources/views` Blade nézetek, az `app/Mail` levélosztályok, a `config/site.php` és a `docs/FEJLESZTESI-CHECKLIST.md` (D08, M14, M22.14).
Kód nem módosult. Ez a lista azt mutatja, **hova kell végleges szöveg vagy adat**, és **ki adja**.

**Jelmagyarázat (Ki adja):**
- **Ügyfél** = Electro Business (cégadatok, üzleti állítások, saját szöveg)
- **Jogász** = jogilag ellenőrzött szöveg (ÁSZF, adatkezelés, elállás)
- **Fejlesztő** = a szöveg megérkezése után a beillesztés, vagy technikai javítás

**Prioritás:** P1 = élesítés előtt kötelező (jogi/hibás adat), P2 = élesítés előtt erősen ajánlott, P3 = később is ráér.

---

## 1. Jogi oldalak (P1)

A jelenleg élő útvonalak mind a `pages/m14/info.blade.php` közös nézetet adják, ami a jogi oldalakon csak ezt írja: *„A jogilag ellenőrzött végleges szöveget a jóváhagyás után kell ide beemelni.”* A régi (2024-es) szövegek megvannak a régi nézetekben, de **nem jelennek meg**. A bennük szereplő cégadatokat a felhasználó 2026-12-13-án megerősítette (székhely Sas utca 4., engedélyszám, tárhelyszolgáltató).

| # | Oldal / hely | URL | Fájl | Jelenlegi állapot | Mi kell | Ki adja | Megjegyzés |
|---|---|---|---|---|---|---|---|
| J1 | ÁSZF | `/aszf` | `pages/m14/info.blade.php` (slug `aszf`) | Helyőrző, „Hatálybalépés: Jóváhagyás után töltendő.” | Teljes, B2B webshopra szabott ÁSZF + hatálybalépés dátuma + verziószám | Jogász (ügyfél adataival) | A régi `pages/aszf.blade.php` (2024.07.25.) kiindulásnak jó, a cégadatai megerősítve. Jogászi átnézést kér: fogyasztói 14 napos elállás és „1 hónap garancia” B2B partnereknél jogászi átnézést kér, a rendelés menete a régi felületet írja le, a szállítás „saját futárral, 3 munkanap” (ez a vállalt határidő; a főoldali 24–48 óra átlag, lásd F4). |
| J2 | Adatkezelési tájékoztató | `/adatkezelesi-nyilatkozat` | `pages/m14/info.blade.php` (slug `adatkezeles`) | Csak a mérésről szóló technikai bekezdés + „jóváhagyás után kerül kiadásra” | Teljes GDPR-tájékoztató: adatkezelő, célok, jogalapok, megőrzés, adatfeldolgozók (tárhely, e-mail), érintetti jogok, NAIH | Jogász | A mérés (D11) most ki van kapcsolva, a jelenlegi „Weboldal-mérés” bekezdés ehhez igazítandó. A régi ÁSZF `www.electrobusiness.hu/adatkezelesi-tajekoztato` címre hivatkozik, ilyen útvonal nincs. |
| J3 | Impresszum | `/impresszum` | `pages/m14/info.blade.php` (slug `impresszum`) | Helyőrző | Cégnév, székhely, levelezési cím, cégjegyzékszám, adószám, cégbíróság, kamara, telefon, e-mail, tárhelyszolgáltató adatai | Ügyfél | A régi `pages/impresszum.blade.php` adatai megerősítve (2026-12-13): székhely 2600 Vác, Sas utca 4., telephely 2600 Vác, Naszály út 18; engedélyszám és tárhelyszolgáltató jó. Csak be kell emelni. |
| J4 | Elállás és ügyintézés | `/elallasi-nyilatkozat` | `pages/m14/info.blade.php` (slug `elallas`) | Helyőrző | Elállási tájékoztató + letölthető elállási nyilatkozat minta (PDF/DOCX), vagy döntés, hogy B2B miatt nem kell | Jogász + ügyfél | A régi `pages/eny.blade.php` letölthető nyilatkozatra hivatkozott; a fájl jelenleg nincs a rendszerben. |
| J5 | Cookie / mérési hozzájárulás | sáv a lap alján | `components/consent.blade.php`, `lang/vendor/cookie-consent/hu/texts.php` | Kész szöveg, de a mérés ki van kapcsolva, így nem jelenik meg | Csak ha a mérés bekapcsol (D11 később) | Jogász | Most nincs teendő. |
| J6 | Checkout elfogadó jelölőnégyzet | `/checkout` | `pages/checkout.blade.php` | „Elfogadom az ÁSZF-et és az Adatkezelési nyilatkozatot.” | Ellenőrizni a végleges dokumentumnevekkel (pl. „Adatkezelési tájékoztató”) | Jogász → Fejlesztő | Apró egyeztetés. |

## 2. Cégadatok (P1) – egy helyen, `config/site.php`

Ezek a fejlécben, láblécben, kapcsolat oldalon jelennek meg. Ide elég egyszer beírni.

| # | Adat | Jelenlegi érték | Teendő | Ki adja |
|---|---|---|---|---|
| C1 | Telephely | 2600 Vác, Naszály út 18 | Megerősítve (2026-12-09) | – |
| C2 | Székhely (jogi oldalakra) | 2600 Vác, Sas utca 4. | Megerősítve (2026-12-13); a configba még fel kell venni | Fejlesztő |
| C3 | Cégjegyzékszám, adószám | régi szövegekben 13 09 189800, 26160874-2-13 | Megerősíteni | Ügyfél |
| C4 | E-mail címek | info@electrobusiness.hu, electrobusiness2000@gmail.com | Megerősíteni, a gmail cím maradjon-e nyilvánosan | Ügyfél |
| C5 | Telefonok névvel | Szuchánszki Benett, Gimesi Patrik, Frick Dániel + számlázás +36 20 480 0208 | Megerősítve (IG-003) | – |
| C6 | Nyitvatartás | H-P: 7:00-17:00 | Megerősíteni (a régi ÁSZF H-P 8:00-17:00 munkaidőt ír) | Ügyfél |
| C7 | Szlogen / tagline | „Villanyszerelési eszközök kis- és nagykereskedelme.” | Megerősíteni | Ügyfél |
| C8 | Tárhelyszolgáltató | Servergarden Kft. | Megerősítve (2026-12-13) | – |

## 3. Főoldal és közös felület szövegei (P2)

A **képeket** (hero, úszó banner, kategóriaképek) az ügyfél adja, azok nem részei ennek a listának. A szövegek jelenleg Codex által írt próbaszövegek, amelyek **üzleti állításokat** tartalmaznak; ezeket az ügyfélnek jóvá kell hagynia.

| # | Hely | Fájl | Jelenlegi szöveg | Mi kell | Ki adja | Megjegyzés |
|---|---|---|---|---|---|---|
| F1 | Hero felső címke | `pages/home-v6.blade.php` | „Courbi márkaképviselet” | Marad | – | Megerősítve (2026-12-13): az Electro Business hivatalos Courbi-képviselet. |
| F2 | Hero cím | `home-v6` + admin banner | „Biztos kapcsolat. Erős alapok.” (adminban felülírható) | Jóváhagyás | Ügyfél | A láblécben is szerepel. |
| F3 | Hero alcím | `home-v6` | „Villamossági alapanyagok szakembereknek, stabil elérhetőséggel és személyre szabott partnerárakkal.” | Jóváhagyás | Ügyfél | |
| F4 | Hero jelvények | `home-v6` | „✓ Nettó partnerárak ✓ 24–48 órás szállítás” | Átfogalmazás | Ügyfél → Fejlesztő | A 24–48 óra átlag, nem vállalás (felhasználó, 2026-12-13). Javaslat: „Átlagosan 24–48 órás kiszállítás”; a vállalt határidő az ÁSZF-ben marad. |
| F5 | Fejléc sáv | `components/home-v6/header.blade.php` | „Országos kiszállítás 24–48 órán belül” | Átfogalmazás | Ügyfél → Fejlesztő | Ugyanaz, mint F4 („átlagosan”). Országos-e a saját futár? |
| F6 | Előnysáv (4 elem) | `home-v6` | Gyors kiszállítás / Stabil elérhetőség / Megbízható minőség / Szakértői segítség + alcímek | Jóváhagyás | Ügyfél | |
| F7 | „EB / 2026 Szakmai beszerzés egyszerűbben.” | `home-v6` | ua. | Jóváhagyás | Ügyfél | |
| F8 | Ajánlatok blokk bevezető | `home-v6`, `pages/m20/offers.blade.php` | „Az aktuális kiemelések egy helyen…” | Jóváhagyás | Ügyfél | Az ajánlatok címét/leírását az admin kezeli. |
| F9 | Partner blokk | `home-v6` | „Többet vásárolsz? Jobb árat kapsz.”, „24–48 órás kiszállítás · B2B · 1:1 szakmai segítség” | Jóváhagyás | Ügyfél | |
| F10 | Katalógus / GYIK blokk | `home-v6` | „Offline katalógus – Teljesebb kínálat…” + 3 GYIK link | Jóváhagyás | Ügyfél | |
| F11 | Lábléc | `components/home-v6/footer.blade.php`, `components/v6/footer.blade.php` | „Szakmai beszerzés átláthatóan, partnerként.” | Jóváhagyás | Ügyfél | |
| F12 | Belépés oldal | `pages/login.blade.php` | „Beszerzés egyszerűbben.”, 3 előny | Jóváhagyás | Ügyfél | |
| F13 | Regisztráció oldal | `pages/register.blade.php` | „Építsünk jobb beszerzést.”, 3 előny, „A kérelmet jóváhagyás után aktiváljuk.” | Jóváhagyás | Ügyfél | |
| F14 | Kategóriák | admin | Kategóriák nevei, sorrend | Jóváhagyás | Ügyfél | M22.14 |

## 4. Tájékoztató oldalak (P2)

| # | Oldal | URL | Jelenlegi szöveg | Mi kell | Ki adja |
|---|---|---|---|---|---|
| T1 | Szállítás és fizetés | `/info/szallitas`, `/info/fizetes` | Általános: „a szállítási mód és díj … partneri egyeztetés alapján kerül véglegesítésre” | Valós szállítási feltételek (terület, határidő, díj, minimum rendelés), fizetési módok (átutalás, készpénz, fizetési határidő) | Ügyfél |
| T2 | GYIK | `/gyik` | 3 kérdés-válasz próbaszöveg | Végleges kérdések és válaszok (pl. partnerregisztráció menete, szállítás, fizetés, számla, reklamáció) | Ügyfél |
| T3 | Katalógus | `/info/katalogus` | „A katalógus jelenleg nincs feltöltve.” | PDF katalógus (`public/files/catalogus.pdf`) és megjelenési dátum | Ügyfél |
| T4 | Kapcsolat | `/contact` | „Beszéljünk a beszerzésről. Közvetlen segítség termékekhez…” | Jóváhagyás | Ügyfél |
| T5 | Közös info bevezető | `pages/m14/info.blade.php` | „Az Electro Business beszerzési folyamatához kapcsolódó tájékoztató.” | Jóváhagyás | Ügyfél |

## 5. E-mailek (P1–P2)

Feladó minden levélnél a noreply cím (D11). A tárgysorok az `app/Mail/*` osztályokban vannak.

| # | Levél | Címzett | Fájl | Tárgy most | Mi kell | Ki adja | Megjegyzés |
|---|---|---|---|---|---|---|---|
| E1 | Sikeres rendelés | partner | `emails/SuccesOrderCustomer(.blade/-text).php`, `app/Mail/SuccesOrderCustomerMail.php` | „Sikeres Rendelés” | Végleges tárgy és szöveg, aláírás | Ügyfél → Fejlesztő | Az e-mail és telefon **bele van égetve** (info@…, +36 20 292 3769), a configból kellene venni. „ElectroBusiness Kft.” írásmód eltér a cégnévtől. |
| E2 | Új rendelés (belső) | admin | `emails/SuccesOrderAdmin*` | „Új rendelés érkezett a webshopból!” | Jóváhagyás, címzett(ek) | Ügyfél | Belső levél, rá is ér. |
| E3 | Rendelés állapota változott | partner | `emails/order-status-changed*` | „Rendelés állapota frissítve: …” | Szöveg jóváhagyása | Ügyfél → Fejlesztő | Ellenőrizni, hogy az állapot magyar néven jelenik-e meg, nem belső kóddal. |
| E4 | Automatikus értesítés (partner jóváhagyva, ticket) | partner | `emails/automation-notification*` | eseménytől függ | Különösen a **„Partnerfiók jóváhagyva”** levél üdvözlő szövege | Ügyfél | Most általános „A rendszerben új értesítés érkezett.” |
| E5 | Kosár emlékeztető | partner | `emails/cart-reminder*` | „A kosaradban még vannak termékek” | Jóváhagyás | Ügyfél | |
| E6 | Kampánylevél | partner | `emails/campaign*` | adminban adható | Lábléc: „Marketing email · Leiratkozás” mellé cégadatok | Jogász/Ügyfél | Marketinglevélben kötelező a feladó azonosíthatósága. |
| E7 | E-mail hitelesítés | partner | `app/Providers/AuthServiceProvider.php` | „Hitelesítsd az Email címedet!” | Szöveg jóváhagyása | Ügyfél | Egyetlen sor szöveg van. |
| E8 | Jelszó-visszaállítás | partner | Laravel alapértelmezett | „Jelszó-visszaállítás” | Kész (2026-12-13, helyben, kiadásra vár) | – | `lang/hu.json` + a levélsablon alsó szövege és lábléce magyar. Teszt: `HungarianLocaleTest`. |
| E9 | Kapcsolat űrlap (belső) | admin | `emails/contact.blade.php` | „Új üzenet érkezett a kapcsolatfelvételi űrlapról” | Rendben | – | A régi `vendor/notifications/ContactForm.blade.php`-ben „Ünezet” elírás (valószínűleg nem használt). |
| E10 | Közös levélsablon | mind | `vendor/notifications/email.blade.php`, `vendor/mail/html/*` | – | Logó, lábléc cégadatokkal | Ügyfél | |

## 6. Rendszer- és hibaoldalak (P2)

| # | Oldal | Fájl | Jelenlegi szöveg | Mi kell | Ki adja |
|---|---|---|---|---|---|
| H1 | 404 | `errors/404.blade.php` | „Ez az oldal nem található.” | Rendben, jóváhagyás | Ügyfél |
| H2 | 500 | `errors/500.blade.php` | „Átmeneti szerverhiba” | Kész (2026-12-13): önálló, adatbázis nélkül is működő oldal | – |
| H3 | 403, 419, 429, 503 | `errors/403…503.blade.php` | Magyar oldalak elkészültek (2026-12-13, helyben, kiadásra vár) | Szöveg jóváhagyása | Ügyfél |
| H4 | Sikeres rendelés | `pages/orderSuccess.blade.php` | „A rendelésedet rögzítettük…” | Jóváhagyás (pl. mikor jön visszaigazolás) | Ügyfél |
| H5 | Üzenet elküldve | `pages/contactSucces.blade.php` | „Hamarosan felvesszük veled a kapcsolatot…” | Jóváhagyás (válaszidő?) | Ügyfél |
| H6 | Fiók aktiválása szükséges | `pages/no-cart.blade.php` | „töltsd ki az adataidat, majd hitelesítsd az email-címedet” | Jóváhagyás | Ügyfél |
| H7 | Leiratkozás | `pages/email-unsubscribed.blade.php` | kész | – | – |
| H8 | Checkout szállítási opció | `pages/checkout.blade.php` | „Árazatlan szállító, közvetlen partneri szállítással” | Érthetőbb megnevezés | Ügyfél |

## 7. Megszólítás és hangnem (döntés)

A felület tegez („Lépj be”, „Kosarad”), a régi ÁSZF és jogi szövegek magáznak. B2B webshopnál mindkettő elfogadott, de egységesen kell. **Döntés kell az ügyféltől: tegezés vagy magázás.**

---

## Összefoglaló: mit kérjünk az ügyféltől egy csomagban

1. Cégadatok: székhely, engedélyszám, tárhely megerősítve; még kérdéses a nyilvános gmail cím és a nyitvatartás (7:00 vagy 8:00 kezdés) (2. pont).
2. Jogász által ellenőrzött ÁSZF, Adatkezelési tájékoztató, Elállási tájékoztató + nyilatkozatminta (1. pont).
3. Szállítási és fizetési feltételek pontosan (terület, határidő, díj, fizetési határidő), mert ez a főoldali „24–48 óra” állítást is eldönti.
4. Jóváhagyás a főoldali, belépési és regisztrációs marketingszövegekre (a „Courbi márkaképviselet” megerősítve).
5. GYIK kérdések és válaszok, katalógus PDF.
6. Tegezés vagy magázás.

Fejlesztői teendők a szövegek nélkül is: E1 beégetett elérhetőségek configból, székhely a configba, F4/F5 „átlagosan” átfogalmazás. (E8 és H2–H3 2026-12-13-án elkészült.)

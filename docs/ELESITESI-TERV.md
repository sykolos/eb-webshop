# Élesítési terv – Electrobusiness webshop

Készült: 2026-12-13. Állapot: **TERV**. Ez a dokumentum kódot, staginget és éles rendszert nem módosít; minden itt leírt éles művelet külön, kifejezett jóváhagyást igényel.

Kapcsolódó anyagok: [DEPLOYMENT.md](../DEPLOYMENT.md), [STAGING-RUNBOOK.md](STAGING-RUNBOOK.md), [M21-ATADAS.md](M21-ATADAS.md), [FEJLESZTESI-CHECKLIST.md](FEJLESZTESI-CHECKLIST.md) (IG-006, M21.06), [SZOVEGLELTAR-D08.md](SZOVEGLELTAR-D08.md), [NYITOTT-ADATPROBLEMAK.md](NYITOTT-ADATPROBLEMAK.md).

## Jelölések

| Jel | Jelentés |
|---|---|
| **[TE]** | A te teendőd (hozzáférés, döntés, kommunikáció, kézi próba, jóváhagyás). |
| **[AUTO]** | Automatizálható: szkript, GitHub Actions vagy Claude elvégzi, ha megadod a hozzáférést / jóváhagyod. |
| **[KÖZÖS]** | Claude előkészíti és futtatja, te ellenőrzöd vagy jóváhagyod. |
| ⛔ | Kemény kapu: ha nem teljesül, nincs továbblépés. |

## 1. Alapelvek

1. **Adatvesztés nélkül:** semmilyen éles lépés nem indul, amíg nincs ellenőrzött, a tárhelyen kívül is tárolt, visszaállítással kipróbált teljes mentés (adatbázis + feltöltött fájlok + .env + teljes public_html).
2. **Főpróba előtt nincs élesítés:** az éles adatbázis másolatán egyszer végig kell futtatni ugyanazt a kiadást (migrációk, adatellenőrzés, smoke teszt).
3. **Ugyanaz a commit megy élesre, ami stagingen ellenőrzött** (azonos SHA, azonos build).
4. **Az oldal zárva marad**, amíg a smoke tesztek és az adategyeztetés nem tiszták; a zárást csak a 10. fejezet feltételei szerint oldjuk fel.
5. **Visszaút mindig van:** a migráció előtti adatbázis-mentés és a régi kód pillanatképe a visszaállítási pont. A „visszafordíthatatlansági pont” az első valódi új rendelés az új rendszerben (lásd 9. fejezet).
6. A staging továbbra is csak develop pushból települ (D14); az éles kiadás külön workflow, kézi jóváhagyással.

## 2. Kiinduló helyzet és feltételezések

Amit a projekt doksijai alapján tudunk:

- A rendszer Laravel 12 (PHP ^8.2, CI-ban 8.2.31), MySQL. A migrációk 2014–2023 közötti alaptáblákra (users, products, orders, items, user_shippings stb.) épülnek, majd 2026-os bővítések jönnek (kosár/rendelés snapshot, fiók, admin, ticket, ajánlat, banner, jobs tábla, IG-006 indexek). Összesen 49 migráció.
- A jelenlegi éles oldal **feltételezhetően ugyanennek a kódbázisnak egy régebbi változata**, a régi (2023–2024-es) sémával. Az élesítés így nem adatköltöztetés két rendszer között, hanem a meglévő éles adatbázison lefutó, nagyszámú migráció + kódcsere.
- A staging deploy (`scripts/deploy/remote.sh`) jól védett: zárolás, ellenőrzött csomag, jelölt-előellenőrzés a valódi .env másolatával, karbantartási mód, **migráció előtti DB-mentés** (IG-006), kódpillanatkép, hibánál visszaállás élő módba.
- IG-006 (helyben tesztelve, még nincs kiadva): napi DB-mentés 02:30, heti fájlmentés vasárnap 03:00, retention, TrustHosts/APP_URL, kötelező admin 2FA, `QUEUE_CONNECTION=database`, 12 órás session-plafon.

**Amit nem tudunk, és a 0. fázisban fel kell mérni [TE + KÖZÖS]:**

- Hol fut az éles oldal (ugyanaz a cPanel-tárhely, mint az ebtest, vagy másik szolgáltató), milyen könyvtárszerkezettel (app és public_html elhelyezése).
- Melyik commit/verzió fut élesen, és van-e rajta kézi, Gitben nem szereplő módosítás.
- Hol vannak élesen a feltöltött képek/fájlok (`storage/app/public`, `public_html/storage`, `public_html/img`, `public_html/files`, egyéb).
- PHP-verzió és -kiterjesztések, MySQL/MariaDB verzió, elérhető-e a `mysqldump` és a cron.
- Van-e a public_html-ben más, nem az alkalmazáshoz tartozó tartalom (Google/Meta ellenőrző fájl, régi landing, aldomain, .well-known).

## 3. Kockázatok, amelyeket a terv kezel

| # | Kockázat | Kezelés |
|---|---|---|
| K1 | Migráció elhasal vagy hibásan alakítja át az éles adatot | Főpróba éles másolaton (6. fejezet), migráció előtti dump, rollback (9. fejezet). |
| K2 | A deploy „public cleanup” lépése töröl mindent a public_html-ből a `storage`, `media`, `.well-known`, `index.php`, `.htaccess` kivételével. Ha élesen a képek pl. `public_html/img`-ben vannak, azok eltűnnek az élő helyükről. | 0. fázis leltár, teljes public_html mentés, a feltöltött fájlok áthelyezése `media`-ba a főpróbán; az éles szkript kizárási listája a leltár alapján. |
| K3 | A deploy szkript és a smoke/check jelenleg **stagingre van bedrótozva** (`/home/USER/ebtest/...` útvonal-ellenőrzés, `https://ebtest.dekor26.hu` URL a `check.php` és `smoke.php` fájlokban). Élesen így nem fut le. | Paraméterezés külön fejlesztési lépésként (5. fejezet). |
| K4 | Éles adatmásolattal futó teszt környezet valódi ügyfeleknek küld levelet (a staging mail-sink jelenleg kikapcsolva: `config/staging.php` `enabled=false`). | Főpróba `MAIL_MAILER=log` beállítással, automatizmusok/kampányok kikapcsolva. |
| K5 | Rossz vagy új APP_KEY élesen: titkosított adatok, sessionök, 2FA-titkok olvashatatlanok. | Az éles APP_KEY megtartása, soha nem generálunk újat vakon. |
| K6 | Az átállás alatt beérkező rendelés elveszik vagy duplikálódik. | Bejelentett leállási ablak, karbantartási mód a mentés előtt (fagyasztás). |
| K7 | A mentés csak ugyanazon a tárhelyen van; tárhelyhiba esetén elvész. | Legalább két, tárhelyen kívüli példány + kipróbált visszaállítás. |
| K8 | Admin kizárja magát (kötelező 2FA, TrustHosts, rossz APP_URL). | Előfeltétel-lista, 2FA beállítás a nyitás előtt, `php artisan down --secret` kerülőút. |
| K9 | Levelek nem érkeznek meg vagy spamben landolnak (noreply feladó). | SPF/DKIM/DMARC ellenőrzés, valódi próbalevél. |

## 4. Ütemterv áttekintése

| Mikor | Fázis | Fő eredmény |
|---|---|---|
| T−14…T−10 nap | 0. Éles környezet felmérése | Leltár, verzió, képek helye, hozzáférések |
| T−10…T−7 | 1. Előfeltételek | Éles .env, cron, mysqldump, DNS/SSL, levelezés |
| T−10…T−5 | 2. Éles deploy workflow | `deploy-production.yml`, paraméterezett szkriptek, verify zöld |
| T−7…T−3 | 3. Főpróba éles adatmásolaton | Migráció lefut, adategyeztetés OK, hibalista lezárva |
| T−2 | Go/No-Go előzetes döntés | 13. fejezet listája |
| T−1 | Bejelentés partnereknek | Leállási ablak kommunikálva |
| T napja | 4–8. Fagyasztás, mentés, blokkolás, kiadás, smoke | Új rendszer élesen, zárva |
| T + néhány óra | 10. Blokk feloldása | Nyitás |
| T+1…T+14 | 11. Monitorozás | Napi ellenőrzés, majd heti |

Javasolt időpont: hétköznap reggel vagy kora délután, nem péntek, nem hónapvége/zárás előtt; legyen utána legalább egy teljes munkanap a felügyeletre.

## 5. 0. fázis – Éles környezet felmérése (csak olvasás)

Cél: tudni, pontosan mit cserélünk le, és mit kell megőrizni. Semmit nem módosít.

- [ ] **[TE]** Éles tárhely hozzáférés megadása (cPanel és/vagy SSH: host, port, felhasználó). Jelszót chatbe ne írj; GitHub secretbe vagy személyesen a szerveren kell megadni.
- [ ] **[TE]** Megerősíteni: az éles oldal domainje (`electrobusiness.hu`, `www`?), és hogy ugyanez a kódbázis régi változata fut-e.
- [ ] **[AUTO]** Leltár SSH-n (csak olvasó parancsok):
  - könyvtárszerkezet: app útvonal, document root, `ls -la public_html`, `du -sh` a fő mappákra;
  - `php -v`, `php -m`, `mysql --version`, `which mysqldump`, `crontab -l`;
  - `php artisan --version`, `php artisan migrate:status` (melyik migráció fut már élesen);
  - `git rev-parse HEAD` vagy `REVISION` fájl, ha van; ennek hiányában a fájlok összevetése a repo címkéivel;
  - képek/feltöltések helye és darabszáma (`storage/app/public`, `public_html/storage`, `public_html/img`, `public_html/files`, egyéb);
  - szabad tárhely (a mentésekhez legalább a DB + média kétszerese kell).
- [ ] **[AUTO]** Az éles `.env` **kulcsainak** listája (értékek nélkül), összevetés a 6. fejezet listájával.
- [ ] **[AUTO]** Adatbázis méret és táblánkénti sorszám (`information_schema.tables`).
- [ ] **[KÖZÖS]** Eredmény: rövid leltár (`docs/ELESITES-LELTAR.md`), nyitott kérdések lezárása.

⛔ Kapu: ismert a képek helye, a futó verzió és a migrációs állapot.

## 6. 1. fázis – Előfeltételek

### 6.1 Éles .env (a meglévő éles .env bővítése, nem újragenerálása)

| Kulcs | Érték / szabály | Ki |
|---|---|---|
| `APP_ENV` | `production` | TE / AUTO |
| `APP_DEBUG` | `false` | ⛔ kötelező |
| `APP_KEY` | **a jelenlegi éles kulcs megtartása** | ⛔ soha ne cseréld |
| `APP_URL` | pontos éles cím, pl. `https://electrobusiness.hu` (TrustHosts ebből dolgozik; www/nem www döntés kell) | TE dönt |
| `APP_LOCALE` | `hu` | AUTO |
| `DB_*` | élő adatbázis | meglévő |
| `QUEUE_CONNECTION` | `database` (IG-006; a cron indítja a workert) | AUTO |
| `SESSION_LIFETIME` | `480` | AUTO |
| `SESSION_SECURE_COOKIE` | `true` (HTTPS) | AUTO |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` | a saját, eredeti levelezőszolgáltató adatai (D11) | TE adja meg a szerveren |
| `MAIL_FROM_ADDRESS` | `noreply@electrobusiness.hu` | ⛔ kötelező |
| `MAIL_FROM_NAME` | pl. `Electrobusiness` | TE dönt |
| `ADMIN_2FA_ENABLED` | nincs megadva = `false` (2026-12-14 döntés: a 2FA teljesen kikapcsolva; egyeztetés után `true`) | AUTO |
| `ADMIN_2FA_REQUIRED` | `false` (csak `ADMIN_2FA_ENABLED=true` mellett számít) | AUTO |
| `ANALYTICS_ENABLED` | `false` (D11) | AUTO |
| `BACKUP_ENABLED`, `BACKUP_PATH`, `BACKUP_KEEP_DATABASE=14`, `BACKUP_KEEP_FILES=4` | IG-006 mentések | AUTO |
| `LOG_CHANNEL` / `LOG_DAILY_DAYS` | napi napló, 14 nap | AUTO |

- [ ] **[TE]** Levelezési jelszó és egyéb titkok beírása közvetlenül a szerveren vagy GitHub secretbe (`ENV_PRODUCTION`), nem chatben.
- [ ] **[AUTO]** Ellenőrző szkript (a `check.php` éles módja): kötelező kulcsok megléte, `APP_DEBUG=false`, `APP_URL` egyezés, értékek kiírása nélkül.

### 6.2 Szerver

- [ ] **[TE/AUTO]** PHP 8.2+ a webes és a parancssori (cron) PHP-re is, kiterjesztések: mbstring, bcmath, fileinfo, curl, pdo_mysql, xml, gd, zip.
- [ ] **[TE]** Cron beállítása cPanelben: `* * * * * cd /ÉLES/APP && php artisan schedule:run >> /dev/null 2>&1`. Ez indítja a queue workert, a heartbeatet, a napi/heti mentést is.
- [ ] **[AUTO]** `mysqldump` elérhetőségének ellenőrzése a deploy felhasználóval (IG-006 `backup:database` erre épül; ha nincs, a deploy a mentésnél megáll, ami helyes viselkedés).
- [ ] **[AUTO]** Elegendő szabad hely: a migráció előtti dump + napi dumpok + heti fájlarchívum.

### 6.3 DNS, SSL, levelezés

- [ ] **[TE]** Érvényes SSL tanúsítvány a használt domain(ek)re (AutoSSL / Let's Encrypt); `.well-known` megőrzése (a deploy kíméli).
- [ ] **[TE]** www ↔ nem-www átirányítás egy irányba, egyezzen az `APP_URL`-lel.
- [ ] **[TE]** Levelezés: SPF, DKIM, DMARC rekord a `electrobusiness.hu` domainre a saját levelezőszolgáltatóhoz. A `noreply@` fiók létezik és tud küldeni.
- [ ] **[AUTO]** DNS-rekordok lekérdezése és ellenőrző lista (csak olvasás).
- [ ] **[TE]** Ha a DNS változik (új tárhely), TTL csökkentése 300 mp-re legalább 48 órával előtte.

### 6.4 Tartalom és adat

- [ ] **[TE]** D08 végleges szövegek ([SZOVEGLELTAR-D08.md](SZOVEGLELTAR-D08.md)): legalább a jogi oldalak (ÁSZF, adatkezelés, impresszum, elállás), kapcsolat, cím (Vác, Naszály út 18.).
- [ ] **[TE]** Főoldali képek / bannerek (a te feladatod).
- [ ] **[KÖZÖS]** [NYITOTT-ADATPROBLEMAK.md](NYITOTT-ADATPROBLEMAK.md): melyik hiba blokkoló élesítéskor, melyik javítható utólag.

### 6.5 Kód

- [ ] **[KÖZÖS]** IG-001…IG-006 és a nyitott M22/M23 pontok commitolva, stagingre kiadva (develop, külön jóváhagyással), stagingen átvéve.
- [ ] **[AUTO]** Staging SHA rögzítése: ez lesz a kiadási jelölt.

## 7. 2. fázis – Éles telepítés módja

Jelenleg a `.github/workflows/deploy.yml` csak develop pushra telepít, és csak stagingre. Élesre két út van; a javasolt az A.

### A) Javasolt: külön éles workflow (`.github/workflows/deploy-production.yml`)

- **Indítás:** csak `workflow_dispatch` (kézi), `main` ágról. Bemenet: a telepítendő SHA, amelynek egyeznie kell a `main` HEAD-del, és amelyet stagingen már ellenőriztünk.
- **Jóváhagyás:** GitHub Environment `production`, „Required reviewers” = te. Így a workflow minden futása megáll, amíg a GitHub felületen jóvá nem hagyod.
- **Secretek** (az environmentben, nem repository szinten): `PROD_SSH_HOST`, `PROD_SSH_USER`, `PROD_SSH_PORT`, `PROD_SSH_PASSWORD` (vagy jobb: SSH kulcs), `PROD_DEPLOY_PATH`, `PROD_PUBLIC_PATH`, `ENV_PRODUCTION` (csak első telepítéshez, ha nincs .env; meglévő .env-et nem ír felül), `PROD_SSH_KNOWN_HOSTS` (élesen erősen ajánlott, kézzel ellenőrzött hostkulcs).
- **Lépések:** ugyanaz a verify (tesztek, build, shellcheck, deploy-szcenáriók) → csomag → ugyanaz a `remote.sh` paraméterezve → éles smoke.
- **`main` ág:** develop → main merge (fast-forward vagy PR) csak sikeres staging QA után.

Szükséges kódváltozások (külön feladat, jóváhagyással, stagingen is kipróbálva):

1. `remote.sh`: a `/home/USER/ebtest/...` útvonal-minta helyett paraméterezett, de továbbra is szigorú ellenőrzés (pl. engedélyezett bázismappa lista: `ebtest` és az éles bázismappa).
2. `remote.sh` public cleanup: kizárási lista bővítése a 0. fázis leltára alapján (pl. ellenőrző fájlok, egyéb megőrzendő mappák), vagy éles első futásnál a régi public_html teljes archiválása (ez a kódpillanatképben már megtörténik, de a `media`-n kívüli feltöltéseket is menteni kell).
3. `check.php` és `smoke.php`: a várt URL környezeti változóból / argumentumból jöjjön, ne legyen `ebtest.dekor26.hu` fixen.
4. Éles smoke bővítése: `/health/live`, `/health/ready`, `/`, `/contact`, `/login`, egy terméklista oldal, egy termékkép URL (HTTP 200, helyes content-type).
5. A `tests/Deployment/remote.sh` szcenáriók kiegészítése az éles útvonallal.

**[AUTO]** Claude megírja a workflow-t és a módosításokat; **[TE]** létrehozod a GitHub environmentet, a reviewert és a secreteket (GitHub → Settings → Environments).

### B) Tartalék: kézi telepítés ugyanazzal a csomaggal

Ha az éles tárhely nem érhető el GitHub Actionsből (pl. IP-szűrés): a staging workflow által előállított, ellenőrzött csomag (artefaktum, SHA256) feltöltése kézzel, majd `remote.sh` futtatása SSH-n. Ugyanazok a védelmek érvényesek. **[KÖZÖS]**

## 8. 3. fázis – Főpróba éles adatmásolaton ⛔

Ez az M21.06 nyitott pontja. Cél: bizonyítani, hogy a migrációk az éles adaton hiba és adatvesztés nélkül futnak.

1. **[AUTO]** Friss éles DB-dump és fájlmásolat lehúzása (8.1 szerint, de még fagyasztás nélkül, forgalom közben – ez csak próba).
2. **[TE]** Külön próbaadatbázis és próbakörnyezet biztosítása. Javasolt: új MySQL adatbázis a tárhelyen (pl. `..._rehearsal`) és egy külön mappa/aldomain, **nem a meglévő staging DB felülírása** (a staging tartalom és tesztfiókok megmaradnak). Alternatíva: helyi gépen Docker MySQL.
3. **[AUTO]** Próbakörnyezet .env: `MAIL_MAILER=log` ⛔, `QUEUE_CONNECTION=database` worker nélkül vagy `sync` + automatizmusok kikapcsolva, `BACKUP_ENABLED=false`, noindex, hozzáférés-védelem. Valódi ügyfélnek levél nem mehet ki.
4. **[AUTO]** Előtte riport a régi sémán: táblánkénti darabszámok, rendelések száma és nettó/bruttó összege, partnerek, speciális árak, címek, termékek, képek száma (egyszerű SQL, mert a `data:integrity-report` parancs a régi kódban nincs).
5. **[AUTO]** Az új kód telepítése, `php artisan migrate --pretend` (SQL-terv mentése), majd `php artisan migrate --force` időméréssel.
6. **[AUTO]** Utána: `php artisan data:integrity-report --json`, `php artisan system:capacity-report --json`, és ugyanaz az SQL riport. Egyeztetés (M21-ATADAS.md szerint): felhasználók, publikált termékek, rendelések darabszáma és összegei, rendelési tételek, speciális árak, címek, média.
7. **[AUTO]** Médiaszinkron: minden termékképnek van fájlja a `media` alatt; hiányzók listája → [NYITOTT-ADATPROBLEMAK.md](NYITOTT-ADATPROBLEMAK.md).
8. **[KÖZÖS]** Funkcionális próba a próbakörnyezetben a 10. fejezet smoke listájával (néhány valódi partnerfiókkal, jelszó-visszaállítás nélkül, levelek a logban).
9. **[AUTO]** Visszaállítási próba: a próbaadatbázis eldobása, visszaállítás a dumpból, darabszámok egyeznek. Ezzel igazolt az M01.09 / M21.06 restore.
10. **[KÖZÖS]** Eredmény rögzítése: migrációs idő (ez adja a leállási ablak hosszát), eltérések, javítandók. Ha javítás kell, új commit → staging → **új főpróba**.

⛔ Kapu: nulla megmagyarázatlan eltérés a darabszámokban/összegekben, minden migráció lefut, a restore működik.

## 9. A kiadás napja

### 9.1 Kommunikáció (T−1 és T) [TE]

- Partnerek értesítése: leállás időpontja és várható hossza (főpróba ideje × 2 + 1 óra tartalék), sürgős rendelés módja telefonon/emailben.
- Belső csapat: ki mikor tesztel, ki dönt a nyitásról / visszaállásról.

### 9.2 Fagyasztás és blokkolás

Két szint, egymás után:

**1. szint – Karbantartási mód (a mentés és a kiadás alatt):**

- **[AUTO]** A régi alkalmazáson: `php artisan down --render=errors::503 --retry=600 --secret=<véletlen_titok>`. Hatása: mindenki 503 „karbantartás” oldalt lát (keresőbarát, nem indexel le), rendelés nem jöhet be, a titkos URL-lel (`https://domain/<titok>`) a csapat sütivel be tud jutni.
- Ha a régi kód Laravel-verziója nem ismeri a `--secret` kapcsolót, vagy nem Laravel: statikus `maintenance.html` + `.htaccess` átirányítás a te IP-címed kivételével (0. fázisban eldől).
- **[AUTO]** Cron ideiglenes felfüggesztése a régi alkalmazáson (ne fusson ütemezett feladat mentés közben).

**2. szint – Belső tesztelési zár (a kiadás után, a nyitásig):**

- A `remote.sh` a végén `artisan up`-ot futtat, tehát a kiadás után az oldal nyitva lenne. Ezért az éles futás végén **újra `artisan down --secret`**, vagy (jobb) a workflow egy `keep_down=true` bemenettel nem kapcsolja vissza élő módba. Így csak a titkos linkkel belépők tesztelnek. **[AUTO, a workflowba építve]**
- Alternatíva, ha partnerek is tesztelnének nyitás előtt: cPanel „Directory Privacy” (HTTP Basic jelszó) a document rootra + `X-Robots-Tag: noindex`. Figyelem: a deploy a public `.htaccess`-t a csomagból felülírja, ezért ezt a kiadás **után** kell bekapcsolni. **[TE]**

### 9.3 Teljes mentés és lehúzás (fagyasztás után) ⛔

A karbantartási mód bekapcsolása **után** készül, hogy a mentés és a kiadás között ne változzon adat.

**[AUTO]**, a szerveren (időbélyeges mappába, a webrooton kívül, pl. `~/elesites-mentes/2026XXXXTHHMM/`):

```bash
# 1. Adatbázis (konzisztens, InnoDB)
mysqldump --single-transaction --quick --routines --triggers --events \
  --hex-blob --default-character-set=utf8mb4 --no-tablespaces \
  ADATBAZIS | gzip > db-elotte.sql.gz

# 2. Feltöltött fájlok és storage (a 0. fázisban azonosított összes hely)
tar -czf storage-app.tgz -C /ÉLES/APP storage/app
tar -czf public_html-teljes.tgz -C /ÉLES public_html      # minden, ami a webrootban van

# 3. Teljes régi kód (a .env-vel együtt, ez a régi verzió visszaállítási pontja)
tar -czf app-teljes.tgz -C /ÉLES APP_MAPPA
cp /ÉLES/APP/.env env-elotte.backup ; chmod 600 env-elotte.backup

# 4. Integritás
sha256sum * > SHA256SUMS
# 5. Darabszám-riport a régi sémán (a főpróbán használt SQL)
```

- **[AUTO / TE]** Lehúzás a tárhelyen kívülre, **legalább két helyre**: (1) a te gépedre `D:\projektek\Electrobusiness-mentesek\` (nem a repo mappába, ne kerüljön Gitbe), (2) egy második helyre (külső lemez vagy felhőtárhely). A `.env` és a dump személyes adatot és jelszavakat tartalmaz: titkosított tárolás (pl. 7-Zip AES jelszóval) ajánlott. **[TE: második hely kiválasztása]**
- **[AUTO]** Letöltés után SHA256 ellenőrzés a helyi példányon.
- **[AUTO]** Gyors visszaállítási próba a letöltött dumpból egy eldobható adatbázisba (darabszám egyezik). A főpróbán már igazoltuk a folyamatot; itt csak a konkrét fájl épségét.
- Ezen felül a deploy maga is készít migráció előtti dumpot (`.db-backups`, IG-006) és kódpillanatképet (`.deploy-backups`). Ezek kiegészítők, nem helyettesítik a fenti teljes mentést.

⛔ Kapu: a mentés két külső helyen megvan, a checksumok egyeznek, a dump visszaállítható.

### 9.4 Kiadás és migráció

1. **[TE]** Jóváhagyás a GitHub `production` environmentben a rögzített SHA-ra.
2. **[AUTO]** A workflow: verify → csomag → feltöltés → jelölt előellenőrzés a valódi éles .env másolatával (még élő/karbantartási mód, kódcsere előtt) → migráció előtti dump → kódpillanatkép → kódcsere → médiaszinkron (`storage/app/public` → `public_html/media`, nem ír felül, nem töröl) → `check.php` → `optimize:clear` → `migrate --force` → config/view cache → **zárva marad** (9.2).
3. **[AUTO]** Ha a régi képek nem `storage/app/public`-ban voltak: egyszeri, a főpróbán kipróbált másoló lépés a `media` alá (nem törli a forrást).
4. **[AUTO]** Cron visszakapcsolása az új alkalmazás útvonalára (`schedule:run`), `php artisan queue:smoke` / `system:heartbeat` ellenőrzés.
5. **[AUTO]** Kiadási napló: SHA, időpontok, migrációs kimenet, mentések helye és checksumja.

**Migrációs sorrend:** a Laravel időbélyeg szerint futtatja a még nem futott migrációkat; a pontos listát a 0. fázis `migrate:status` és a főpróba `--pretend` kimenete adja. Kiemelten figyelendők: `..._backfill_default_shipping_addresses` (adatot ír), `..._create_carts_and_order_snapshots` és `..._add_order_management_fields` (meglévő rendeléseket érint), `2026_12_10_090000_add_order_item_lookup_indexes` (nagy táblán lassú lehet). Egy migráció hibájánál a folyamat megáll; **részlegesen lefutott sémára nem futtatunk újra vakon**, hanem a 9.5 szerint döntünk.

### 9.5 Visszaállítási (rollback) terv

| Helyzet | Döntés | Lépések |
|---|---|---|
| Előellenőrzés hibás (kódcsere előtt) | Nincs teendő az adaton | A régi kód fut, `artisan up` a régin, hiba elemzése. A szkript ezt automatikusan teszi. |
| Migráció közben hiba | **R2: teljes visszaállás** | Karbantartás marad → adatbázis eldobása/visszaállítása a fagyasztás utáni dumpból → régi kód visszaállítása az `app-teljes.tgz` / `.deploy-backups` pillanatképből (`.env` megtartva) → régi cron vissza → cache ürítés → ellenőrzés → nyitás a régi rendszerrel. |
| Migráció OK, smoke teszt kritikus hibát talál, nyitás előtt | Javítás vagy R2 | Ha 30–60 percen belül javítható és stagingen igazolható: hotfix. Különben R2. Mivel még nem nyitottunk, R2 adatvesztés nélküli. |
| Nyitás után kritikus hiba, **még nincs új rendelés** | R2 | Mint fent. |
| Nyitás után, **már vannak új rendelések** | Előre javítás (fix forward) | DB-visszaállítás ilyenkor elveszítené az új rendeléseket. Ha mégis vissza kell állni: előbb az új rendelések, regisztrációk, ticketek exportja (`/adminpanel/exports` vagy SQL), visszaállítás, majd kézi rögzítés. |

- **Ne futtasd a `migrate:rollback`-et** éles adaton: a down metódusok nincsenek éles adaton tesztelve, adatot vesztenek. A visszaút mindig a dump.
- **Becsült helyreállítási idő (RTO):** a főpróbán mért restore idő + 30 perc. **Adatvesztés (RPO):** nulla, mert a mentés a fagyasztás után készült.
- **[TE]** A rollback döntést te hozod; **[AUTO]** a végrehajtás szkriptelhető és a főpróbán kipróbált.

## 10. Élesítés utáni tesztek és vizsgálatok (smoke)

A zárt (titkos linkes) oldalon, a nyitás előtt. Mindent egy kiadási ellenőrzőlapon rögzítünk (ki, mikor, eredmény).

### 10.1 Automatikus [AUTO]

- [ ] `/health/live` és `/health/ready` 200 (DB, cache, queue, scheduler heartbeat).
- [ ] `/`, `/contact`, `/login`, terméklista, terméklap, kereső: HTTP 200, nincs 500 a naplóban.
- [ ] Minden aktív termék képe HTTP 200 (szkripttel végigkérve a `media` URL-eket); hiányzók listája.
- [ ] `php artisan migrate:status`: minden migráció lefutott.
- [ ] `data:integrity-report` és a darabszám-riport egyezik a fagyasztás előtti riporttal.
- [ ] `config:show app.debug` = false, `APP_URL` helyes, HTTPS átirányítás, HSTS/biztonsági fejlécek.
- [ ] Hamis `Host` fejlécre nem a domainnel válaszol (TrustHosts).
- [ ] Napló: `storage/logs/laravel-*.log` hibamentes, `performance-*.log` nincs kirívó lassú kérés.
- [ ] Queue: a `jobs` tábla kiürül, `failed_jobs` üres; scheduler heartbeat 5 percen belül.
- [ ] Mentés: kézzel egy `php artisan backup:database` lefut, a fájl létrejön (és másnap reggel a 02:30-as is).
- [ ] 390/768/1440 px vizuális ellenőrzés fő oldalakon (képernyőképek).

### 10.2 Kézi próbák [TE, Claude segít a böngészős részben]

**Vendég (nem belépett):**
- [ ] Főoldal, bannerek, kategóriák, kereső, terméklap; vendég nem lát partneri árat (az árazási szabály szerint).
- [ ] Regisztráció / érdeklődés űrlap; kapcsolati oldal (cím: Vác, Naszály út 18., telefonok).
- [ ] Jogi oldalak elérhetők, láblécből linkelve.

**Partner (2–3 valódi, eltérő árazású fiók, előre egyeztetve):**
- [ ] Belépés meglévő jelszóval (a régi jelszavak működnek!).
- [ ] Partneri és termékköri speciális ár helyesen jelenik meg; összevetés a régi rendszer 3–5 kiválasztott termékárával (fagyasztás előtt feljegyezve).
- [ ] Kosár: mennyiség, csomagolási egység, összeg, nettó/bruttó.
- [ ] Próbarendelés (belső partnerfiókkal vagy előre szólt partnerrel), szállítási cím, megjegyzés.
- [ ] Rendelési visszaigazoló levél megérkezik, feladó `noreply@electrobusiness.hu`, nem spam, tartalom és linkek helyesek.
- [ ] Korábbi rendelések listája a fiókban (régi rendelések megvannak, összegük egyezik).
- [ ] Kedvencek, lista nézet, fiókadatok, címek.
- [ ] Jelszó-visszaállító levél megérkezik és a link a helyes domainre mutat.

**Admin:**
- [ ] *(Kimarad, amíg `ADMIN_2FA_ENABLED=false`)* Belépés, **2FA beállítása minden admin fióknál** (D04: egyelőre mindenki admin, tehát mindenkinek kell hitelesítő app), 2FA kódos belépés újra.
- [ ] Dashboard, rendelések: a próbarendelés látszik, státuszváltás, értesítő levél.
- [ ] Termék szerkesztés, képfeltöltés (új kép a `media` alá kerül és megjelenik), banner.
- [ ] Partner felvétele / szerkesztése (IG-001), speciális ár módosítás → partner oldalon megjelenik.
- [ ] Export működik; automatizmusok és kampányok **kikapcsolva** maradnak (D12).
- [ ] Ticket létrehozás és válasz.

- [ ] **[TE]** A próbarendelés(ek) lezárása / törlése vagy megjelölése tesztként.

## 11. Monitorozás

**Első nap [AUTO + TE]:** óránként napló (`laravel-*.log`, 500-as hibák, `Order notification failed`, `Queued job failed`, `Login failed` hullám), `/health/ready`, beérkező rendelések és levelek. A `X-Request-Id` alapján a felhasználói hibajelzés visszakereshető.

**Első hét:** naponta reggel: éjszakai DB-mentés megvan (02:30), mentés lehúzva a tárhelyről, hibanapló, `failed_jobs`, lassú kérések, tárhely-használat; partnerek visszajelzései egy helyen gyűjtve.

**Utána (M21-ATADAS szerint):** hetente log/queue/scheduler/backup; havonta csomag-audit, restore-próba, riport.

**Javasolt automatizálás:** külső uptime-figyelő a `/health/ready` címre (pl. UptimeRobot ingyenes csomag) e-mail riasztással **[TE: fiók]**; ütemezett mentés-lehúzás a tárhelyről (pl. a helyi gépen időzített feladat vagy szolgáltatói távoli mentés) **[KÖZÖS]**.

## 12. Mikor oldható fel a blokk?

A zárást (karbantartás / titkos link / Basic auth) akkor oldjuk fel, ha **mind** igaz:

1. Minden 10.1 automatikus ellenőrzés zöld.
2. A 10.2 kézi lista kritikus pontjai OK: belépés (partner + admin; az admin 2FA opcionális, amíg ki van kapcsolva), partneri árak egyeznek, rendelés leadható, visszaigazoló levél megérkezik, régi rendelések megvannak, képek megjelennek.
3. Darabszám- és összegegyeztetés eltérés nélkül.
4. A naplóban nincs megmagyarázatlan hiba az elmúlt 30 percből.
5. A napi mentés be van állítva és egy kézi mentés sikeres volt.
6. **[TE]** kimondod a „nyitás” döntést.

Nyitás: `php artisan up` (vagy Basic auth kikapcsolása cPanelben), majd azonnal egy vendég és egy partner próba nyílt böngészőből, és értesítés a partnereknek.

Nem blokkoló, de nyitás után 1–3 napon belül: nem kritikus szöveg- és képhibák (D08, NYITOTT-ADATPROBLEMAK).

## 13. Go / No-Go ellenőrzőlista

**T−2 nap (előzetes):**

- [ ] 0. fázis leltár kész, képek helye ismert, nincs megőrzendő idegen tartalom a public_html-ben (vagy kizárva).
- [ ] Éles .env kulcsai a 6.1 szerint, APP_KEY változatlan, APP_DEBUG=false.
- [ ] Cron, mysqldump, PHP-verzió, szabad hely OK.
- [ ] Nyitott (nem blokkoló): 2FA kikapcsolva (ADMIN_2FA_ENABLED=false), bekapcsolás egyeztetés után (2026-12-14 döntés: a kód és a meglévő 2FA-titkok megmaradnak, csak nem kéri).
- [ ] SSL érvényes, SPF/DKIM/DMARC rendben, próbalevél a noreply címről megérkezett.
- [ ] Éles workflow kész, verify zöld, environment jóváhagyás és secretek beállítva.
- [ ] A kiadási SHA stagingen telepítve és átvéve.
- [ ] Főpróba sikeres: migráció lefut, egyeztetés OK, restore kipróbálva, migrációs idő ismert.
- [ ] Jogi oldalak és kötelező szövegek véglegesek.
- [ ] Blokkoló adatproblémák (NYITOTT-ADATPROBLEMAK) rendezve.
- [ ] Partnerértesítés kiment, belső szerepek kiosztva, rollback döntéshozó: te.

**T napján, kiadás előtt:**

- [ ] Karbantartási mód él, titkos link működik.
- [ ] Teljes mentés kész, két külső helyen, checksum OK.
- [ ] Fagyasztás előtti riport (darabszámok, összegek, 3–5 referenciaár) elmentve.

**T napján, nyitás előtt:** a 12. fejezet feltételei.

Bármelyik „nem” → No-Go: az oldal a régi rendszerrel nyit újra (ha még nem volt kódcsere), vagy R2 visszaállás.

## 14. Felelősség összesítve

| Te [TE] | Automatizálható / Claude [AUTO] |
|---|---|
| Éles hozzáférés, secretek, jelszavak beírása | Leltár szkriptek, `.env` kulcs-ellenőrzés |
| Domain, www, APP_URL döntés; SSL, DNS, SPF/DKIM | DNS/SSL ellenőrző lekérdezések |
| Cron beállítása cPanelben (ha SSH-n nem megy) | Éles workflow, szkriptparaméterezés, tesztek |
| Próbakörnyezet/próba DB létrehozása cPanelben | Főpróba futtatása, riportok, egyeztetés |
| Második mentési hely, titkosítási jelszó | Mentés, lehúzás, checksum, restore próba |
| Partnerkommunikáció, leállási ablak | Karbantartási mód, kiadás, cron átállítás |
| GitHub jóváhagyás a kiadásra | Automatikus smoke, képellenőrzés, naplófigyelés |
| Kézi partner/admin próbák, 2FA beállítás | Kiadási napló, monitorozási riport |
| Go/No-Go, nyitás és rollback döntés | Rollback végrehajtása a kipróbált lépésekkel |
| D08 szövegek, főoldali képek | — |

## 15. Nyitott kérdések hozzád

1. Hol fut most az éles oldal (ugyanaz a tárhely, mint az ebtest?), és van-e SSH hozzáférés?
2. Végleges domain: `electrobusiness.hu` vagy `www.electrobusiness.hu`?
3. Hova kerüljön a mentések második, tárhelyen kívüli példánya?
4. Főpróba: új adatbázis a tárhelyen (javasolt) vagy helyi gépen?
5. Partnerek tesztelnének-e nyitás előtt (akkor Basic auth kell, nem csak titkos link)?
6. Melyik napra tervezed a kiadást?

### Válaszok (2026-12-13)

1. Az éles oldal **teljesen más tárhelyen** fut, mint az ebtest. Következmény: az éles workflow teljesen új SSH/útvonal secreteket kap, a `remote.sh` útvonal-ellenőrzését erre a tárhelyre kell igazítani; az SSH elérhetőségét még tisztázni kell (ha nincs, a 7.B kézi út marad).
2. Domain: `electrobusiness.hu` → `APP_URL=https://electrobusiness.hu`, a `www` erre irányít át.
3. A mentések tárhelyen kívüli helye: a felhasználó gépe (`D:\projektek\Electrobusiness-mentesek\`, nem a repo mappában).
4. Az éles adatbázis a tárhely phpMyAdminjában érhető el; a főpróba adatbázisa ugyanott, külön adatbázisként hozható létre.
5. Partnerek nem tesztelnek nyitás előtt → elég a karbantartási mód titkos linkkel, Basic auth nem kell.
6. Kért időpont: 2026-12-13 (vasárnap).

### Nyitott pontok

- [ ] 2FA kikapcsolva (ADMIN_2FA_ENABLED=false), bekapcsolás egyeztetés után (2026-12-14 döntés: a kód és a meglévő 2FA-titkok megmaradnak, csak nem kéri).

## Összefoglaló

Az élesítés lényegében a meglévő éles adatbázison lefutó nagyobb migráció és kódcsere, ezért három dolog véd az adatvesztés ellen: (1) **főpróba** az éles adat másolatán, adategyeztetéssel és kipróbált visszaállítással; (2) **fagyasztás utáni teljes mentés** (DB + storage/media + teljes public_html + régi kód + .env), két tárhelyen kívüli helyre lehúzva; (3) **zárt kiadás**: karbantartási mód, majd titkos linkes belső teszt, és csak tiszta smoke teszt és egyeztetés után nyitás. Élesre egy új, kézi jóváhagyású `deploy-production.yml` workflow visz a `main` ágról, `ENV_PRODUCTION` és külön éles secretekkel; ehhez a meglévő deploy szkriptekből ki kell venni a stagingre bedrótozott útvonalat és URL-t, és a public cleanup kizárási listáját az éles leltárhoz kell igazítani. Visszaút a nyitásig adatvesztés nélkül mindig van (dump + kódpillanatkép); az első valódi új rendelés után már előre javítunk. Következő lépés: a 0. fázis felmérése az éles tárhelyen, ehhez a hozzáférésedre és a 15. fejezet válaszaira van szükség.

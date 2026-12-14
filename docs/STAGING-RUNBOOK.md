# Git push és staging tesztkiadás

Ez az útmutató az Electrobusiness GitHub tárolójához és a tesztwebshophoz tartozik. A kiadási szabályt a [D14 döntés](FEJLESZTESI-CHECKLIST.md#eltérések-és-döntési-napló), az eseményeket és feltételeket a [workflow](../.github/workflows/deploy.yml), a szerveroldali részleteket a [DEPLOYMENT.md](../DEPLOYMENT.md) rögzíti. Kiadás előtt a ténylegesen pusholandó commitban is olvasd el a workflow-t.

## Melyik Git művelet mit indít?

| GitHub esemény | Eredmény |
| --- | --- |
| Push egy `codex/**` ágra | `verify` fut, staging telepítés nélkül. |
| Pull request a `develop` ágra | `verify` fut, staging telepítés nélkül. |
| Push vagy PR-merge a `develop` ágra | Sikeres `verify` után automatikus `deploy` a stagingre. Ez dokumentációs változásnál is megtörténik. |
| Kézi indítás `develop` ágon | A workflow ugyanezen feltételekkel telepít. A szokásos kiadásnál elég a `develop` push. |

A workflow az [ebtest.dekor26.hu](https://ebtest.dekor26.hu) címre telepít a meglévő D14 beállításokkal. A szokásos kiadáshoz elég a GitHub push-hozzáférés és a meglévő CI-konfiguráció. Az éles kiadás külön engedélyezett művelet.

## Push előkészítése

1. Az aktuális feladatban tisztázd a megadott Git-felhatalmazás célját. A már engedélyezett művelethez használd a meglévő hozzáférést. A GitHub push-jog a használt fiókhoz vagy Git-hitelesítéshez tartozik. A staging szerver SSH-titkait a GitHub Actions használja.
2. Nézd meg a munkafát, a tárolót és az ágakat. Frissítsd az `origin/develop` hivatkozást a távoli tárolóból. Új feladathoz a friss távoli ágról indíts saját `codex/` ágat. Őrizd meg a meglévő, más munkához tartozó helyi változtatásokat.

   ```powershell
   git status --short --branch
   git remote get-url origin
   git worktree list
   git fetch origin
   git log --oneline origin/develop..HEAD
   git diff --stat origin/develop...HEAD
   ```

3. Ha a fetch hibázik, ellenőrizd a `git config --show-origin --get core.sshCommand` beállítást. Régi gépről áthozott checkoutnál előfordulhat, hogy az ott megadott kulcsútvonal már nem létezik. Használj az adott gépen elérhető, engedélyezett GitHub SSH-hozzáférést vagy HTTPS-hitelesítést. SSH hostkulcshibánál a GitHub hivatalos ujjlenyomatával ellenőrizd a kapcsolatot. Az ág alapját sikeres fetch után ellenőrizd újra.

   A távoli ág SHA-ja az SSH-beállítástól függetlenül olvasható a `git ls-remote https://github.com/sykolos/eb-webshop.git refs/heads/develop` paranccsal. A HTTPS-es pushhoz a tárolón írási joggal rendelkező fiókot és a helyi Git credential helpert használd.
4. Futtasd a hatókör szerinti ellenőrzéseket. PHP-változásnál a célzott PHPUnit teszteket az izolált tesztkonfigurációval, frontendes változásnál a Vite buildet és az érintett képernyők próbáját, dokumentációnál a link- és diff-ellenőrzést. A `phpunit.xml` SQLite memóriatesztet állít be. A CI PHP 8.2.31 alatt fut `pdo_sqlite`, GD és ZIP bővítménnyel. A helyi környezeti hibát és a CI tényleges eredményét rögzítsd.
5. Csak a feladat fájljait add a commithoz. Ellenőrizd a teljes staged diffet és a `develop` fölé kerülő commitokat. A ZIP, a helyi kivonatok, az egyéb feladatfájlok, a `.env` és az adatmentések maradjanak a kiadáson kívül.

   ```powershell
   git diff --check
   git diff --cached --check
   git diff --cached
   ```

## Kiadás a tesztoldalra

1. Futtathatsz előzetes CI-t a saját `codex/` ág pushával. Staging kiadáshoz a jóváhagyott commitokat a `develop` ágba kell integrálni. Használj PR-t, ha a tároló ágbeállításai vagy az aktuális feladat ezt írják elő.
2. Ha a közvetlen `develop` push engedélyezett és az ellenőrzött `HEAD` minden, az imént fetch-elt `origin/develop` commitot tartalmaz, a kiadás indítható a munkaágról is. Ekkor a helyi `develop` ágat nem kell átváltani vagy mozgatni, különösen, ha másik worktree használja. Az ősfeltételhez a következő ellenőrzésnek sikerrel kell kilépnie, és a listában csak a célzott kiadási commitoknak szabad szerepelniük.

   ```powershell
   git merge-base --is-ancestor origin/develop HEAD
   git log --oneline origin/develop..HEAD
   git rev-parse HEAD
   ```

   Az ellenőrzések után `git push origin HEAD:refs/heads/develop`. Ha a push elutasítást kap, fetch után nézd át és integráld a közben érkezett változásokat, majd ellenőrizd az új kiadást. Kerüld a force push-t.
3. A [GitHub Actions futások](https://github.com/sykolos/eb-webshop/actions/workflows/deploy.yml?query=branch%3Adevelop) között keresd meg a `develop` ágon elindult futást a teljes kiadási SHA alapján. Ha elérhető a hitelesített GitHub CLI, a futást `gh run watch <futásazonosító> --exit-status` paranccsal is követheted. Várd meg a `verify` és `deploy` eredményét. A `verify` buildet, szigetelt PHPUnit teszteket és telepítőszkript-próbákat futtat. A `deploy` ugyanahhoz a SHA-hoz tartozó asseteket és ellenőrzött csomagot használ, a szerveren egyezteti a `REVISION` értéket, futtatja a migrációkat, újraépíti a cache-t, majd HTTP smoke teszteli a főoldalt, kapcsolatot és belépést.
4. Futtasd a módosított folyamat staging próbáját. A publikus smoke és a health válasz az elérhetőséghez ad bizonyítékot. Képernyőváltozásnál a checklist szerinti méreteken ellenőrizd a megfelelő vendég/partner/admin állapotot. A bejelentkezett próbához a már jóváhagyott tesztfiókokat használd. Az adott feladathoz szükséges üzleti műveleteket tesztadatokkal végezd.
5. Rögzítsd a `develop` SHA-t, a futás linkjét, a verify/deploy eredményét, a tényleges staging próbákat és a nyitva maradt kapukat a [checklistben](FEJLESZTESI-CHECKLIST.md). Egy utólagos naplócommit újabb staging futást indít, ha maga is a `develop` ágra kerül.

## Hibás kiadás

Verify hiba esetén a deploy kimarad. Deploy hiba esetén nézd meg a meghiúsult lépést, a távoli fázisjelzőket és a staging aktuális állapotát. A távoli preflight még a kódcsere előtt megállhat. Későbbi hibánál a telepítő megkísérli a karbantartási állapot feloldását, a kód- és adatbázisállapotot külön kell ellenőrizni. A mentett kódcsomag és az adatbázismentés külön helyreállítási lehetőség. Javítás vagy újrafuttatás előtt tisztázd, melyik revision és migrációs állapot maradt a szerveren. [Helyreállítás és deploy részletek](../DEPLOYMENT.md#recovery-and-remaining-work)

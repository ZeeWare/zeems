# ZeeMS – arkitekturförslag

> Status: utkast / diskussionsunderlag. Inget här är huggen i sten.

## 1. Grundbeslut: ett CMS, två renderingslägen

Bygg **inte** två separata CMS. Bygg en kärna med två sätt att leverera sajten:

| Läge | Vad händer | Passar för |
|---|---|---|
| **Dynamic** | Laravel renderar sidorna vid varje request (med cache) | Sajter med formulär, inloggning, sök, e-handel |
| **Static** | Samma teman renderas till ren HTML vid publicering och deployas till valfri host | Bloggar, marknadssajter, dokumentation – snabbt, billigt, säkert |

Allt annat delas: admin, innehållsmodell, teman, plugins, SEO och GA4. Läget blir en inställning per sajt, inte en egen produkt. Samma upplägg har Statamic (Laravel + SSG-tillägg).

**Namn:** *ZeeMS* som produkt. "ZeeMS Static" kan fortfarande användas i marknadsföringen som namn på det statiska läget eller som en distribution, men koden är en och samma. Kolla att namnet är ledigt (GitHub, Packagist, npm, domän, varumärke) innan ni bestämmer er.

## 2. Tech stack

| Del | Val | Varför |
|---|---|---|
| Språk | PHP 8.3+ | Går på nästan alla webbhotell, vilket gör egen hosting enkel |
| Ramverk | **Laravel** (inte något eget) | Auth, köer, migrationer, cache, events, filsystem (S3/FTP), schemaläggning, stort ekosystem. Ett eget ramverk tar år innan CMS-arbetet ens kan börja |
| Databas | MariaDB/MySQL (primärt), SQLite (för test och snabb provkörning) | Laravel ger SQLite och Postgres nästan gratis |
| Admin-frontend | **Vue 3 + Inertia.js + Tailwind** | En enda Laravel-app, inget separat API behövs för admin. Vue som ni vill använda |
| Diagram i admin | ECharts eller Chart.js | För GA-lika dashboards |
| Editor | TipTap (ProseMirror) med blockstöd | Bra Vue-stöd och utbyggbart med plugin-block |
| Publika teman | **Blade** (servergenererad HTML) + valfria Vue-"öar" | Se nedan |
| Statisk build | `php artisan zeems:build` → `/dist` | Renderar alla routes till HTML |

### Varför inte Gridsome / VuePress / Nuxt för de publika sidorna?

- **Gridsome** underhålls inte längre (har stått still sedan ~2021). Använd det inte.
- **VuePress** är byggt för dokumentation, inte för ett allmänt CMS.
- **Nuxt** är bra, men då kräver dynamiskt läge en Node-server *utöver* PHP. Två runtimes gör egen hosting mycket krångligare, och teman skulle behöva skrivas två gånger: Blade för dynamiskt läge och Vue för statiskt.

Med Blade-teman renderar **samma mall** både dynamiskt och statiskt, och den färdiga HTML:en är optimal för SEO. Den som ändå vill köra Nuxt eller Astro kan använda ZeeMS **headless** via det publika REST-API:t (se [API.md](API.md)).

## 3. Installation (likt Nextcloud / Craft)

Två distributioner:

1. **Zip för webbhotell**: packa upp, peka webbroten mot `public/` och surfa till sajten → webbinstallationen startar.
2. **Docker**: `docker compose up` med app, MariaDB och (valfritt) Redis.

Webbinstallationens steg:

1. **Systemkrav**: PHP-version, extensions (pdo_mysql, gd/imagick, intl, zip …), skrivrättigheter.
2. **Databas**: anslutningsuppgifter + "testa anslutning".
3. **Sajt**: namn, URL, språk, läge (Dynamic/Static).
4. **Admin-konto**.
5. **Tema**: välj startt­ema (valfritt med demoinnehåll).
6. Klart. Installationen skriver `.env`, kör migrationer och **låser sig själv** (lockfil).

Ett CLI-alternativ (`php artisan zeems:install`) ska finnas för den som hellre jobbar i terminalen och för CI.
Uppdateringar sker med en knapp i admin (backup → ladda ner → migrera) eller med `composer update`.

## 4. SEO (ett av huvudfokusen)

Inbyggt i kärnan, inte som plugin:

- Titel och metabeskrivning per sida, med **förhandsvisning av sökresultatet** och längdvarning
- Open Graph / Twitter Cards, med automatiskt genererade OG-bilder (valfritt)
- Canonical-URL:er, `noindex`/`nofollow` per sida
- **JSON-LD**: Organization, WebSite, Article, BreadcrumbList, FAQ, Product. Utbyggbart via plugins
- `sitemap.xml` (med uppdelning för stora sajter) och `robots.txt`, genererade automatiskt
- **Redirect-hanterare** (301/302) + **404-logg** med förslag på redirect. Ändrad slug ger automatiskt en redirect
- Flerspråk med `hreflang`
- Bilder: automatiska WebP/AVIF, `srcset`, lazy-loading, varning för saknad alt-text
- Innehållsanalys: rubrikhierarki, interna länkar, nyckelord, läsbarhet
- Prestanda: minimal JS som standard i teman (Core Web Vitals)
- Google Search Console-integration (fas 2): visningar, klick och positioner per sida

## 5. GA4-integration (det andra huvudfokuset)

**Spårning (frontend)**
- Ange Measurement ID i admin, så injiceras gtag/GTM automatiskt i temat
- **Consent Mode v2** + inbyggd cookie-banner (ett krav i EU/Sverige p.g.a. GDPR)
- Färdiga events: formulärskick, nedladdningar, utgående länkar, scroll, sökningar. Plugins kan registrera egna
- Dynamiskt läge: serverside-events via **Measurement Protocol** (t.ex. lyckade formulär och köp)

**Statistik i admin**
- Koppla GA4 via OAuth eller service-konto → **GA4 Data API**
- Dashboard i GA-stil: besökare, sessioner, engagemang, topp-sidor, källor och konverteringar
- **Statistik per sida direkt i editorn** ("den här sidan: 1 240 visningar senaste 28 dagarna")
- Datan cachas i databasen (en schemalagd jobbkö) för att hålla sig inom API-kvoter

## 6. Teman

```
themes/zee-starter/
├── theme.json          # namn, version, krav, inställningsschema (färger, typsnitt, logga …)
├── templates/          # Blade: layout, page, post, archive, 404 …
├── partials/
├── blocks/             # renderingsmallar för editorblock
├── assets/             # css/js (byggs med Vite)
└── screenshot.png
```

- Inställningar ur `theme.json` visas automatiskt som formulär i admin (Teman → Anpassa), se [THEMES.md](THEMES.md)
- **Child themes** som ärver och skriver över mallar
- Ett tema måste fungera i båda lägena. Interaktiva delar görs som progressiva Vue-öar

## 7. Plugin-system och plugin-store

**Plugin-API (först)**
- Plugin = Composer-paket med en `zeems`-sektion i `composer.json` + en ServiceProvider
- Krokar: Laravel-events + filter (likt WordPress `add_filter`, fast typat)
- Plugins kan lägga till: fälttyper, editorblock, adminsidor/widgets, routes, schema-typer, GA-events, deploy-mål
- Livscykel: install → enable → disable → uninstall (med egna migrationer)

**Store** (byggd, se [STORE.md](STORE.md))
- Ett register (eget "mini-Packagist"): ett JSON-index + en webbplats för listning
- Bläddra, installera och uppdatera direkt från admin
- Webbhotell utan Composer/CLI: erbjud även **färdigbyggda zip-filer** (med signatur/checksumma)
- Säkerhet: signerade releaser, granskning, "verifierad utvecklare"-märkning
- Teman distribueras via samma store

## 8. Statiskt läge – detaljer

- Fullt bygge: `zeems:build` crawlar alla publicerade routes och skriver ut HTML + assets
- **Inkrementellt bygge** vid publicering (köjobb) så att bara påverkade sidor byggs om
- Deploy-mål (pluggbara): lokal mapp, SFTP/FTP, S3/R2, Netlify, Cloudflare Pages, Git-push
- Dynamiska behov i statiskt läge: formulär postas till admin-instansen (som körs privat) eller till en extern tjänst. Sök görs med ett klientside-index (t.ex. Pagefind)

## 9. Admin / backoffice – design i GA-stil

- Vänster navigering (ikoner + etiketter, hopfällbar), toppbar med sajtväljare och **datumintervall**
- Startsidan är en dashboard: KPI-kort (användare, sessioner, engagemangsgrad, konverteringar) med trendpil, linjediagram över tid, tabeller med topp-sidor och kanaler, och en SEO-hälsopanel (404:or, sidor utan metabeskrivning …)
- Ljust, luftigt Material-inspirerat formspråk, tydliga kort och mörkt läge
- Widgets är pluggbara så att plugins kan lägga till egna kort

## 10. Licens och repo

- Licens: **MIT** (enklast för ett plugin-ekosystem, även kommersiella plugins) eller **GPL-3.0** (tvingar forks att förbli öppna). Välj innan första release.
- Monorepo: `packages/core`, `packages/admin`, `themes/zee-starter`, `apps/installer`, `docker/`

## 11. Roadmap (förslag)

| Fas | Innehåll |
|---|---|
| **0** | Laravel-skelett, webbinstallation, auth, roller |
| **1 – MVP** | Sidor/inlägg, media, block-editor, ett starttema, SEO-grunder (meta, sitemap, redirects), GA4-spårning med consent |
| **2** | Statiskt läge (build + 2–3 deploy-mål), GA4-dashboard i admin, plugin-API v1 |
| **3** | Flerspråk, anpassade innehållstyper/fält, Search Console, temainställningar |
| **4** | Plugin-/tema-store, headless-API, auto-uppdateringar |

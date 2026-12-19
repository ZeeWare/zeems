# ZeeMS – roadmap

Det som är byggt står i [README.md](../README.md). Här är det som ska byggas,
i den ordning det ska byggas.

## Klart

- Installation i webbläsaren och terminalen
- Sidor med blockredigerare, schemaläggning och förhandsvisning
- SEO: meta, canonical, Open Graph, JSON-LD, sitemap, robots, omdirigeringar
- GA4 med Consent Mode v2 och statistik i admin (GA4 Data API)
- Teman, mediebibliotek med responsiva bilder
- Statiskt läge, och att skicka den statiska webbplatsen till FTP/SFTP, S3 och Netlify
- Roller: administratör, redaktör, skribent och analytiker, med granskning
- Plugins: plugin-API med block, krokar, adminsidor, inställningar och
  migrationer, installation från zip, och tre medföljande plugins
  (se [PLUGINS.md](PLUGINS.md))
- Plugin- och temabutik: teman som paket med förhandsvisning, ett register med
  signerade releaser (SHA-256 och Ed25519), butiken i admin, dagliga
  uppdateringar med automatisk återställning och `zeems:package` för
  utvecklare (se [STORE.md](STORE.md))
- MCP-server: personliga åtkomsttokens med användarens roll, verktyg för allt
  i admin, resurser och promptmallar, Streamable HTTP och stdio, logg över
  allt AI:n gör, granskning av ändringar på publicerade sidor, verktyg från
  plugins och förslag från butiken som en administratör godkänner (se
  [MCP.md](MCP.md))
- Egna innehållstyper, fas 1: typer med egna fält skapas i admin (fem färdiga
  mallar), poster med roller och granskning, post- och arkivsidor, schema.org
  från fälten, sitemap, statiska byggen, blocket "Lista med innehåll" och
  MCP-verktyg (se [INNEHALLSTYPER.md](INNEHALLSTYPER.md))
- Egna innehållstyper, fas 2: kopplingar mellan poster, kategori- och
  taggsidor med filter, RSS-flöden, AI-förslag för poster, och innehållstyper
  från teman och plugins
- Egna innehållstyper, fas 3: upprepningsbara fältgrupper (t.ex. program för
  evenemang), och export och import av typer och poster som JSON

## Nästa

### 1. Uppdatera ZeeMS från admin

Som i WordPress: när en ny version av ZeeMS finns visar admin det, med vad
som är nytt, och en administratör uppdaterar med ett klick, utan FTP eller
terminal.

- **Kolla efter nya versioner** dagligen (som butiken gör för plugins och
  teman), och visa det på översikten och i menyn. Säkerhetsuppdateringar märks
  tydligt.
- **Signerade releaser**: samma SHA-256 och Ed25519 som i butiken, så att bara
  officiella releaser installeras.
- **Säkert genomförande**: underhållsläge medan filerna byts, en kopia av
  nuvarande version, migrationer, rensning av cachar, en kontroll att sidan
  svarar efteråt, och automatisk återställning om något går fel.
- **Kompatibilitet**: varna i förväg för plugins och teman som inte fungerar
  med den nya versionen, och för PHP-versionen.
- **Automatiska uppdateringar** som val: säkerhetsuppdateringar och
  felrättningar (1.2.3 → 1.2.4) direkt, större versioner manuellt.
- **Terminal**: `php artisan zeems:self-update`.
- **Installationer med Composer** eller Git uppdateras på sitt sätt; admin
  visar då bara att en ny version finns och hur man uppdaterar.

### Sedan

- Flerspråkiga webbplatser
- Google Search Console i statistiken
- Temainställningar (färger, typsnitt, logotyp) i admin
- Inkrementella statiska byggen och fler deploy-mål (Cloudflare Pages, Git)
- Formulär som fungerar även i statiskt läge
- Headless-API

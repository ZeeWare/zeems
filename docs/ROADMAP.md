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
- Uppdatera ZeeMS från admin: nya versioner visas på översikten och i menyn
  (säkerhetsuppdateringar i rött), signerade releaser, uppdatering med ett
  klick i underhållsläge med migrationer, kontroll att sidan svarar och
  automatisk återställning, varningar för plugins, teman och PHP-version,
  automatiska uppdateringar av felrättningar som val, `zeems:self-update`,
  `zeems:release` för att bygga releaser, och instruktioner för Git- och
  Composer-installationer (se [UPDATES.md](UPDATES.md))
- Flerspråkiga webbplatser, fas 1: språk i admin med huvudspråk utan
  prefix, översättning av sidor och poster med ett klick, adresser och
  namn per språk för innehållstyper, `hreflang`, sitemap med alla språk,
  språkväljare i temat, statiska byggen per språk, admins språk per
  användare och MCP-verktyg för översättning (se [FLERSPRAK.md](FLERSPRAK.md))
- Flerspråkiga webbplatser, fas 2: inaktuella översättningar med vad som
  ändrats, fält och innehållstyper som är samma på alla språk, översatta
  fältnamn, val och adresser för kategori- och taggsidor, alt-text per språk,
  användare som bara får arbeta med vissa språk, statistik per språk, ordning
  på språken och prefix även för huvudspråket
- Flerspråkiga webbplatser, fas 3: egen domän per språk (även statiskt, med
  eget deploy-mål), XLIFF för översättningsbyråer, en banderoll som föreslår
  besökarens språk och språk som skrivs från höger till vänster
- Google Search Console i statistiken: klick, visningar, klickfrekvens och
  position jämfört med perioden före, klick per dag, sökningar, sidor och
  möjligheter (sökningar där en sida visas ofta men hamnar på plats 4–20),
  per språk, ett kort per sida i redigeraren, och MCP-verktyget
  `search_console_report` med promptmallen `improve_search_results`

- Temainställningar: logotyp och ikon (favicon) från mediebiblioteket,
  färger, typsnitt och andra val som temat beskriver i sin `theme.json`,
  förhandsvisning medan man väljer, kontrastvarningar enligt WCAG, egna
  färger för mörkt läge, typsnitt utan nedladdning (eller temats egna woff2),
  logotypen i strukturerad data och MCP-verktygen `get_theme_settings` och
  `update_theme_settings` (se [THEMES.md](THEMES.md))

- Inkrementella statiska byggen: efter första bygget renderas bara det en
  ändring påverkar (sidan, posten med listor, kopplade poster och sidor med
  postlistor, sidor som visar en mediefil), gamla adresser tas bort, utkast
  behöver inget bygge, och allt byggs om av sig självt när menyer, tema,
  inställningar, plugins eller mallar ändras (ett fingeravtryck fångar även
  ändringar som görs direkt på servern). "Bygg om allt" i admin,
  `zeems:build --full` och `full` i MCP-verktyget `build_site`

- Fler deploy-mål: Cloudflare Pages (direktuppladdning som `wrangler pages
  deploy`, bara filer som saknas skickas, `_redirects` och cacheregler,
  förhandsgrenar med egen adress) och Git (en gren i valfritt repo för
  GitHub Pages, GitLab Pages m.fl., commit bara när något ändrats, rör inte
  README eller CNAME, token aldrig på kommandoraden)

- Formulär som fungerar även i statiskt läge: formulär byggs i admin och
  visas med ett block, vanlig HTML som postar till ZeeMS (även från statiska
  sidor, med CORS), svar sparas och skickas med e-post och webhook, CSV,
  gallring efter ett antal dagar, skydd mot skräp utan CAPTCHA, GA4-händelsen
  `generate_lead`, krokar för plugins och MCP-verktyg (se [FORMULAR.md](FORMULAR.md))

- Headless-API: publicerat innehåll som JSON under `/api/v1` med sidor,
  poster, innehållstyper, meny, sök, media och formulär, SEO-data och
  JSON-LD, en router för adresser, språk, nycklar eller öppet, förhandsvisning
  av utkast, frontendens adress, CORS, ETag, OpenAPI-beskrivning och
  webhooks när innehåll ändras (se [API.md](API.md))

## Nästa

- Inget planerat just nu. Förslag tas emot.

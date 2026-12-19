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

## Nästa

Inget är bestämt i detalj än. Förslag:

- Flerspråkiga webbplatser
- Egna innehållstyper och fält (t.ex. inlägg, produkter, evenemang): pågår,
  se [INNEHALLSTYPER.md](INNEHALLSTYPER.md)
- Google Search Console i statistiken
- Temainställningar (färger, typsnitt, logotyp) i admin
- Inkrementella statiska byggen och fler deploy-mål (Cloudflare Pages, Git)
- Formulär som fungerar även i statiskt läge
- Headless-API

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

## Nästa

### 1. Plugin- och temabutik

En butik i admin där administratörer hittar, installerar och uppdaterar
plugins och teman, utan att ladda ner zip-filer själva.

- **Teman som paket**: teman får samma hantering som plugins: installera och
  uppdatera från zip, aktivera, ta bort, med krav på ZeeMS-version i
  `theme.json`. Förhandsvisa ett tema på den egna webbplatsen innan det aktiveras.
- **Register**: ett JSON-index med alla plugins och teman, deras versioner,
  krav, skärmbilder och nedladdningsadresser. Adressen till registret går att
  ändra, så att företag kan ha ett eget.
- **Signerade releaser**: varje zip-fil har en SHA-256-summa och en
  Ed25519-signatur. ZeeMS installerar bara det som stämmer med registrets
  publika nyckel.
- **Butiken i admin**: sök, kategorier, beskrivningar och skärmbilder, och
  installera med ett klick. Det som inte fungerar med serverns ZeeMS- eller
  PHP-version visas men går inte att installera.
- **Uppdateringar**: ZeeMS kollar registret dagligen och visar vilka
  plugins och teman som har nya versioner, med vad som ändrats. Uppdatera ett
  i taget eller alla på en gång, med automatisk återställning om
  uppdateringen misslyckas.
- **För utvecklare**: `php artisan zeems:package` bygger och signerar en zip.
  Ett plugin eller tema publiceras genom en pull request till registrets
  repo, och märks som verifierat efter granskning.

### 2. MCP-server – låt en AI sköta webbplatsen

En inbyggd [MCP-server](https://modelcontextprotocol.io) så att en AI-assistent
(Claude, eller en annan MCP-klient) kan göra allt som går att göra i admin,
direkt och utan att klicka i gränssnittet.

- **Verktyg för allt i admin**: skapa, ändra, granska och publicera sidor och
  deras block, ladda upp media och sätta alt-texter, hantera omdirigeringar,
  läsa SEO-hälsan, bygga och skicka den statiska webbplatsen, hämta
  GA4-rapporter, hantera användare, inställningar och plugins.
- **Samma behörigheter som i admin**: varje användare skapar en personlig
  åtkomsttoken under Mitt konto, och AI:n får exakt den användarens roll. En
  skribent-token kan alltså bara skicka sidor för granskning, och en
  analytiker-token kan bara läsa statistik.
- **Resurser**: sidor, block-scheman, temats mallar och statistik som
  MCP-resurser, så att AI:n kan läsa in sammanhang innan den ändrar något.
- **Promptmallar**: färdiga flöden som "skriv en sida om …", "förbättra
  metabeskrivningarna på sidor som saknar dem", "sammanfatta förra veckans
  trafik".
- **Transport**: Streamable HTTP på `/mcp` (för fjärrklienter) och stdio via
  `php artisan zeems:mcp` (för lokala klienter).
- **Spårbarhet**: allt AI:n gör loggas med vilken token som gjorde det, och
  ändringar på publicerade sidor kan kräva granskning, precis som för skribenter.
- **Plugins kan lägga till egna verktyg**, så att funktioner från plugins också
  blir åtkomliga för AI:n.
- **Butiken via AI**: AI:n kan söka i butiken och föreslå plugins och teman,
  men en administratör godkänner installationen.

### 3. Sedan

- Flerspråkiga webbplatser
- Egna innehållstyper och fält (t.ex. inlägg, produkter, evenemang)
- Google Search Console i statistiken
- Temainställningar (färger, typsnitt, logotyp) i admin
- Inkrementella statiska byggen och fler deploy-mål (Cloudflare Pages, Git)
- Formulär som fungerar även i statiskt läge
- Headless-API

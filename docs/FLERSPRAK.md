# Plan: flerspråkiga webbplatser

Idag har en ZeeMS-webbplats ett språk, inställningen `site.locale`. Samma
inställning styr både webbplatsen och admin. Med flera språk kan en webbplats
finnas på till exempel svenska, engelska och tyska. Varje sida och post får
då en översättning per språk, med egen adress, egna SEO-fält och egen status,
och sökmotorerna får veta vilka sidor som hör ihop.

## Mål

- En administratör lägger till språk i admin, utan att skriva kod, och väljer
  vilket som är huvudspråket.
- Redaktörer och skribenter översätter en sida eller post med ett klick, och
  ser direkt vilka översättningar som saknas eller kan vara inaktuella.
- Varje språk har egna adresser (`/en/about`), en egen startsida, egen meny
  och eget namn och egen slogan för webbplatsen.
- Sökmotorerna får `hreflang`, rätt `lang` och `og:locale`, och en sitemap
  med alla språkversioner, så att rätt språk visas i rätt land.
- Allt fungerar i både dynamiskt och statiskt läge.
- En webbplats med ett språk fungerar och ser ut precis som idag. Inget
  ändras förrän ett andra språk läggs till.
- AI:n kan översätta via MCP, och följer samma roller och samma granskning
  som för allt annat.

## Begrepp

| Begrepp | Betydelse |
| --- | --- |
| **Språk** | Ett språk som webbplatsen finns på. Har en kod (`sv`), ett namn ("Svenska"), en region för sökmotorer (`sv-SE`, valfri) och en adressdel (`en`). |
| **Huvudspråk** | Språket som webbplatsen skrevs på från början. Det har inget prefix i adressen (`/om-oss`) och är det sökmotorerna får när inget annat språk passar (`x-default`). |
| **Översättning** | En sida eller post på ett språk. Alla översättningar av samma sak bildar en **översättningsgrupp**. |
| **Källa** | Översättningen som en annan översattes från. Används för att visa när en översättning kan vara inaktuell. |

## Datamodell

**En rad per översättning.** Varje översättning är en vanlig sida eller post,
med egen rubrik, adress, status, block, SEO-fält, författare och granskning.
Två nya kolumner kopplar ihop dem:

- `locale`: språkkoden (`sv`), med index.
- `translation_group`: en UUID som alla översättningar av samma sak delar.
- `translated_from_id` och `source_updated_at` (valfria): vilken översättning
  den översattes från, och när källan senast var ändrad då. Ändras källan
  efter det visas "kan vara inaktuell".

Det gäller tabellerna `pages` och `entries`. Adresser blir unika per språk
i stället för globalt: `unique(locale, slug)` för sidor och
`unique(content_type_id, locale, slug)` för poster. `is_home` gäller per
språk.

Alternativet, att lagra alla språk i JSON-kolumner på samma rad, förkastas.
Då skulle varje fält, block, SEO-fält och sitemap behöva läsa "rätt språk ur
JSON", status och granskning skulle bli gemensamma för alla språk, och en
skribent som bara översätter skulle kunna råka skriva över huvudspråket. Med
en rad per översättning fungerar listor, roller, förslag, schemaläggning och
MCP i stort sett som de är.

**Språken** lagras i inställningen `site.languages` (JSON): kod, namn,
region, prefix, ordning och om språket är publicerat. `site.default_language`
pekar ut huvudspråket. Ett språk som inte är publicerat syns bara för
inloggade, så att en ny översättning kan byggas upp i lugn och ro.

**Inställningar per språk**: webbplatsens namn och slogan lagras som
`site.name` och `site.name.en`, och så vidare. Finns ingen översättning
används huvudspråkets värde.

**Befintligt innehåll**: migreringen ger alla sidor och poster
`locale = site.locale` och var sin egen `translation_group`. Huvudspråket
blir det som `site.locale` är idag.

**Webbplatsens språk och admins språk skiljs åt.** Idag styr `site.locale`
båda. Admin får i stället ett språk per användare (under Mitt konto), med
webbplatsens huvudspråk som standard. Admin finns fortfarande bara på de språk
ZeeMS är översatt till (`config('zeems.locales')`), medan webbplatsen kan
ha vilka språk som helst.

## Adresser

- **Huvudspråket har inget prefix**: `/om-oss`, `/evenemang/varkonsert`.
- **Övriga språk har sitt prefix**: `/en/about-us`, `/en/events/spring-concert`.
- **Startsidan** för ett språk ligger på `/en/`.
- **Innehållstypernas prefix översätts**: en typ har ett prefix per språk
  (`evenemang`, `events`, `veranstaltungen`). Det gäller också segmenten för
  kategori- och taggsidor (`kategori`, `category`) och `feed.xml`.
- **Krockar kontrolleras per språk**, och språkens prefix räknas som
  reserverade adresser, precis som `admin` och `mcp`. En sida på huvudspråket
  kan alltså inte heta `en`.
- **Omdirigeringar**: ändras en adress, ett typprefix eller ett språks prefix
  läggs 301-omdirigeringar till automatiskt.
- **Vald i inställningarna**: prefix även för huvudspråket (`/sv/om-oss`).
  Då visar `/` en enkel språkväljare i statiskt läge och skickar till rätt
  språk i dynamiskt läge, med `Accept-Language` och sedan huvudspråket.
  Standard är utan prefix, eftersom befintliga adresser då inte ändras.

Egna domäner per språk (`example.de`) kommer i fas 3.

Ingen automatisk omdirigering efter webbläsarens språk på vanliga sidor.
Det förvirrar besökare och sökmotorer, och fungerar inte statiskt. Fas 3 kan
ge en diskret banderoll ("Den här sidan finns på svenska").

## Saknade översättningar

En sida som saknas på ett språk visar 404 på det språket. Den visar inte
huvudspråkets innehåll, eftersom det ger dubblettinnehåll med fel `lang`.
Språkväljaren länkar då till språkets startsida.

Innehållstyper kan välja **"Samma på alla språk"**: posterna har då bara en
översättning, som visas under alla språks adresser med canonical till
huvudspråket. Det passar till exempel medarbetare där bara namn och bild
finns. Standard är att posterna översätts.

## Admin

- **Språk** (under Inställningar, `settings.manage`): lägg till, ta bort,
  ordna och publicera språk, och välj huvudspråk. En lista med vanliga språk
  fyller i kod, namn och region. Ett språk med innehåll kan inte tas bort
  förrän innehållet är borttaget eller flyttat, så att inget försvinner av
  misstag. Byta huvudspråk varnar för att adresserna ändras och lägger till
  omdirigeringar.
- **Listorna över sidor och poster** visar en kolumn per språk med status:
  publicerad, utkast, granskning, kan vara inaktuell eller saknas. Ett
  språkfilter överst visar bara ett språk, och väljs ett språk där visas
  översättningarna med rubriken på det språket.
- **Översätt**: från en sida väljer man "Översätt till engelska". Det skapar
  ett utkast på engelska med källans block, fält och bilder, och öppnar det i
  redigeraren. Rubrik, adress och SEO-fält fylls i från källan och markeras som
  oöversatta.
- **Redigeraren** visar språket överst, länkar till de andra översättningarna
  och, när källan har ändrats, "Källan har ändrats sedan översättningen" med
  en jämförelse av blocken som ändrats.
- **Menyn per språk**: dagens automatiska meny (publicerade sidor) visar bara
  sidor på det aktuella språket. En redigerbar meny är ett eget
  roadmap-område och ingår inte här.
- **Behörigheter** följer dagens roller. En skribent kan översätta och skicka
  för granskning, en redaktör publicerar. Att begränsa en användare till vissa
  språk (t.ex. en översättare som bara ser tyska) kommer i fas 2.
- **Fält som är "samma på alla språk"** (pris, datum, bild …) kan markeras i
  innehållstypen. De visas låsta i översättningar och uppdateras i alla
  översättningar när huvudspråket sparas (fas 2).

## Webbplatsen och temat

- **`<html lang="sv">`** följer sidans språk, och `app()->getLocale()` sätts per
  anrop av en ny middleware som läser prefixet. `__('front.…')`, datum och
  "Läs mer" blir därmed rätt språk.
- **Temats texter**: ZeeMS texter för webbplatsen (`lang/*/front.php`) finns
  på svenska och engelska. Teman och plugins kan ta med egna översättningar
  i en `lang/`-mapp. Saknas ett språk används engelska. Fler språk för
  `front.php` kan sedan bidras.
- **I mallarna**:
  - `$translations` ger sidans översättningar, med språk, namn och adress.
  - `$languages` ger alla publicerade språk, med adressen till sidan på det
    språket, eller till språkets startsida om sidan saknas.
  - `@include('partials.language-switcher')` i `zee-starter` visar en enkel
    språkväljare med riktiga länkar, och syns bara om det finns fler än ett
    språk.
  - `$site['name']`, `$site['tagline']` och `$navigation` är redan på rätt språk.
- **Relationsfält och "Lista med innehåll"** visar översättningen på samma
  språk som sidan. Saknas den visas inget, inte huvudspråkets post.
- **Arkiv, kategori- och taggsidor och RSS** finns per språk och listar bara
  posterna på det språket.
- **Valfältens etiketter** kan översättas i innehållstypen, så att kategorin
  "Pressmeddelanden" blir "Press releases" på engelska.
- **Bilder**: alt-text per språk på mediet (fas 2). Till dess används
  mediets alt-text, och blocken kan som idag ha egen alt-text.

## SEO

- **`hreflang`**: varje sida får `<link rel="alternate" hreflang="…">` för alla
  publicerade översättningar, sig själv inräknad, plus `x-default` för
  huvudspråket. Länkarna är alltid ömsesidiga, vilket Google kräver.
- **`og:locale`** och `og:locale:alternate` byggs från språkens region i
  stället för dagens fasta `sv_SE`/`en_US`.
- **Canonical** pekar på sidan själv på sitt eget språk, aldrig på
  huvudspråket. Undantaget är typer som är "samma på alla språk".
- **JSON-LD** får `inLanguage`, och `WebSite` får webbplatsens namn på
  språket. `BreadcrumbList` börjar på språkets startsida.
- **Sitemap**: alla översättningar, med `xhtml:link`-alternativ för varje
  adress. Stora webbplatser delas upp i en sitemap per språk under ett
  sitemap-index.
- **Förhandsvisningen av Googles resultat** i redigeraren visar adressen
  med språkprefix.

## Statiskt läge

Bygget går igenom språk för språk och sätter språket innan varje sida
renderas. Huvudspråket skrivs till roten och de andra till sin mapp
(`/en/about-us/index.html`). Omdirigeringsfilerna (`_redirects`, `.htaccess`)
får med de automatiska omdirigeringarna. Med "prefix även för huvudspråket"
blir `/index.html` språkväljaren. Opublicerade språk tas inte med.

## Statistik

GA4 fungerar som idag, eftersom språket syns i sökvägen. Statistiken i admin
får ett filter per språk och en tabell med besök per språk (fas 2).

## Plugins

- `Locale::current()` och `Locale::all()` ger aktuellt och alla språk, och
  `RenderContext` får språket så att block kan rendera rätt.
- Plugins tar med översättningar i `lang/<språk>/`, som idag.
- Kroken `translation.created` körs när en översättning skapas, så att ett
  plugin till exempel kan skicka den till en översättningstjänst.

## MCP

- `list_languages` och resursen `zeems://languages` beskriver språken.
- `list_pages`, `get_page`, `list_entries` och `get_entry` får filtret
  `locale`, och svaren tar med språk och översättningar.
- `create_translation` skapar en översättning från en befintlig sida eller
  post, med rubrik, adress, block, fält och SEO-fält på det nya språket. Den
  skapas som utkast, eller som granskning för en skribent.
- Ändringar i publicerade översättningar går via förslag när granskning
  krävs, precis som idag.
- Promptmallen **"Översätt sidan"** ber AI:n översätta en sida eller post till
  ett språk, behålla blockens struktur och skriva egna SEO-fält för språket
  i stället för att direktöversätta dem.
- **"Vad behöver översättas?"** listar saknade och inaktuella översättningar.

## Export och import

Exporten av innehållstyper och poster får med `locale`, `translation_group`
och typernas prefix per språk. Vid import till en webbplats som saknar ett
språk hoppas posterna på det språket över, med ett tydligt besked.

## Faser

### Fas 1: grunden (klar)

1. Språk i admin, `site.languages`, huvudspråk och inställningar per språk.
   Admin får eget språk per användare.
2. Migrering: `locale`, `translation_group` och de nya unika indexen på
   `pages` och `entries`. Befintligt innehåll får huvudspråket.
3. Adresser och middleware: prefix, startsida per språk, typprefix och
   segment per språk, reserverade adresser och automatiska omdirigeringar.
4. Admin: språkkolumner och filter i listorna, "Översätt till …",
   länkar mellan översättningar i redigeraren.
5. Webbplatsen: `lang`, meny, arkiv, kategorier, RSS, relationsfält och
   "Lista med innehåll" per språk, `$translations`, `$languages` och
   språkväljaren i `zee-starter`.
6. SEO: `hreflang`, `x-default`, `og:locale`, `inLanguage` och sitemap med
   alternativ.
7. Statiska byggen med alla publicerade språk.
8. MCP: `list_languages`, språkfilter, `create_translation` och promptmallen
   "Översätt sidan".
9. Tester (en webbplats med ett språk ska ge exakt samma HTML som idag) och
   dokumentation.

Så blev det, där det skiljer sig från planen:

- **Huvudspråket är fortfarande `site.locale`**, och ingen ny inställning
  `site.default_language`. Alla befintliga installationer har den redan.
  `site.languages` listar språken med namn, region, prefix och om de är
  publicerade.
- **Startsidan för ett annat språk ligger på `/en`**, utan snedstreck på
  slutet, som alla andra adresser i ZeeMS. `/EN` och `/en/` skickas dit.
- **En webbplats med ett språk ger samma HTML som före språken.** Det
  kontrollerades genom att rendera samma innehåll före och efter. Det enda
  som skiljer är `zee-starter`s versionsnummer (0.3.0) och CSS:en för
  språkväljaren.
- **Segmenten för kategori- och taggsidor och `feed.xml` översätts inte i
  fas 1**: `/en/news/kategori/press`. De hör ihop med valfältens etiketter,
  som översätts i fas 2, så båda flyttas dit.
- **Språken ligger i den ordning de lades till.** Att ordna om dem kommer
  i fas 2. Ett opublicerat språk syns för inloggade, både i språkväljaren
  och på sina adresser.
- **Innehållstypernas adress och namn per språk** ligger i en egen kolumn,
  `content_types.languages`, så att typer från plugins och teman behåller
  dem när filen läses in igen. På webbplatsen ger `$type->name_plural`
  namnet på språket som visas, i admin huvudspråkets.
- **"Översätt till …"** kopierar rubrik, adress, block, fält och SEO-fält
  till ett utkast med den som översätter som skribent. Fälten markeras inte
  som oöversatta; redigeraren visar i stället vilket språk det översattes
  från. `translated_from_id` och `source_updated_at` sparas redan, så att
  "kan vara inaktuell" i fas 2 inte kräver någon ny migrering.
- **Relationsfält**: en översättning behåller källans kopplingar, och på
  webbplatsen visas de kopplade posternas översättning på samma språk.
  Redigeraren visar posterna på postens språk, plus det den redan pekar på.
- **Admins språk** väljs under Mitt konto. Standard är webbplatsens
  huvudspråk om ZeeMS finns på det, annars engelska.
- **Byta huvudspråk** flyttar också webbplatsens namn och slogan och
  innehållstypernas adress och namn, så att varje språk behåller sina.
- **Plugins** får `App\Languages\Languages::current()` och `::all()` (inte
  `Locale`, som krockar med PHP:s egen klass), `$context->locale()` i block
  och kroken `translation.created`. Teman kan ha egna texter i `lang/`, som
  `__('theme::fil.nyckel')`.
- **MCP** fick också promptmallen "Vad behöver översättas?"
  (`missing_translations`), och `get_page` hittar en sida på dess adress på
  alla språk (`/en/about-us`).
- **Export och import** tar med språk och översättningsgrupper. Kopplingar
  till poster på andra språk än huvudspråket skrivs `event:konsert@en`.

### Fas 2: arbeta med översättningar (klar)

- "Kan vara inaktuell", med jämförelse av vad som ändrats i källan.
- Översatta segment för kategori- och taggsidor (`/en/news/category/press`).
- Ordna om språken.
- Fält som är "samma på alla språk" och typer som är "samma på alla språk".
- Översatta etiketter för valfält.
- Alt-text per språk i mediebiblioteket.
- Användare som bara får arbeta med vissa språk.
- Statistik per språk.
- Prefix även för huvudspråket, med språkväljare på `/`.

Så blev det, där det skiljer sig från planen:

- **"Kan vara inaktuell"** jämför källans text (rubrik, SEO-titel,
  metabeskrivning, fält och block) med en ögonblicksbild som sparas när
  översättningen görs, i kolumnen `source_snapshot`. Att bara publicera
  eller byta adress på källan räknas alltså inte. Blocken jämförs på sina
  id:n, som översättningen behåller. Markeringen tas bort med "Markera som
  uppdaterad", inte när översättningen sparas, så att en rättad stavning
  inte döljer en ändring som inte är översatt. Det fungerar för
  översättningar som gjorts med "Översätt till …" eller `create_translation`.
- **Fält som är samma på alla språk** kopieras till översättningarna när
  huvudspråkets post sparas. I en översättning visas de låsta, och
  `EntryInput` tar alltid huvudspråkets värde. De räknas inte i "kan vara
  inaktuell".
- **Typer som är samma på alla språk** är inställningen `translatable`
  (av). Posterna finns bara på huvudspråket, men visas på alla språks
  adresser (`/en/team/anna`) med huvudspråkets adress som canonical och
  utan hreflang. Bara huvudspråkets adress står i sitemapen. Statiska byggen
  skriver dem på alla språk.
- **Fältens etiketter, val och segment per språk** ligger i typens
  `languages`-kolumn, under `fields`, och redigeras i en utfällbar tabell per
  språk i formuläret för innehållstypen. Byts ett segment läggs ingen
  omdirigering till, precis som för huvudspråket.
- **Ordningen** gäller alla språk, även huvudspråket: det är
  språkväljarens ordning. Huvudspråket är bara först tills man ändrar den.
- **Prefix för huvudspråket** är inställningen `site.prefix_main`. Då skickar
  `/` besökaren vidare med 302 och `Vary: Accept-Language`, till första
  språket som passar webbläsaren, annars huvudspråket. I statiskt läge är
  `/` en sida där man väljer språk (`language-choice`, som teman kan ha en
  egen av). Startsidornas `x-default` blir `/`. Adresser utan prefix ger 404
  eller går till sin omdirigering.
- **Användare per språk** är kolumnen `users.languages`. Ingen lista, eller
  alla språk, betyder alla språk, och administratörer får alltid alla. Andra
  språk kan läsas i admin men inte ändras, och listorna öppnar på ett språk
  personen får skriva på.
- **Statistik per språk** filtrerar alla GA4-rapporter på sidornas sökväg:
  under språkets prefix, eller för ett huvudspråk utan prefix, under inget
  annat språks. Tabellen "Sidvisningar per språk" räknas ihop från
  sidornas sökvägar.

### Fas 3: större webbplatser (klar)

- Egen domän per språk (`example.de`), också för statiska deploy-mål.
- Export och import av översättningar som XLIFF, för översättningsbyråer.
- Banderoll som föreslår besökarens språk, utan omdirigering.
- Språk som skrivs från höger till vänster (`dir="rtl"`) i `zee-starter`.

Så blev det:

- **Egen domän** anges per språk under Språk (inte för huvudspråket, som har
  webbplatsens adress). Språket har då inget prefix, och sidan avgör språket
  från domänen: `https://example.de/about` är tyska. Länkar mellan domänerna
  (språkväljaren, hreflang, canonical) är hela adresser, med huvudsidans
  adress från `site.url`. Varje domän har sin egen sitemap. Får ett språk en
  domän läggs omdirigeringar från de gamla adresserna (`/de/…`) till den nya
  domänen. Omdirigeringar som läggs till efter det gäller sökvägen på alla
  domäner, eftersom tabellen inte vet om domäner.
- **Statiskt läge**: varje domän får en egen webbplats, byggd i en mapp
  bredvid huvudsidans (`static-example.de`), med egna tillgångar, egen
  sitemap och egen 404-sida. Den skickas till samma sorts mål som
  huvudsidan, med samma inloggning, men en egen mapp (FTP och SFTP), egen
  bucket (S3) eller egen Netlify-sajt. Ett språk med domän men utan eget mål
  hoppas över, med ett tydligt besked. Nedladdningen som zip gäller bara
  huvudsidan.
- **XLIFF** är version 1.2, som de flesta översättningsverktyg läser. En
  `<file>` per sida eller post (`original="page:12"`), och ett
  `<trans-unit>` per text: rubrik, SEO-titel, metabeskrivning, textfält
  (också i fältgrupper) och texterna i blocken (`block.<id>.markdown`, och
  `block.<id>.items.0.answer` i FAQ-block). Bilder, länkar, val och fält som
  är samma på alla språk följer inte med. Vid import följer översättningens
  block och fält källans struktur; nya översättningar blir utkast med en
  adress från den översatta rubriken. Filen läses utan entiteter och utan
  nätverk. Användare som bara får skriva på vissa språk kan bara exportera
  och importera till dem.
- **Banderollen** är komponenten `<x-zeems.language-suggestion>`. Den
  jämför webbläsarens språk med sidans och visar, på besökarens språk, att
  sidan (eller webbplatsen, om sidan inte är översatt) finns där. Den syns
  inte för inloggade, och stängd förblir den stängd. Den kan stängas av
  under Språk. Texterna finns på svenska och engelska; andra språk får den
  engelska texten med språkets namn.
- **Höger till vänster**: arabiska, hebreiska, persiska, urdu med flera får
  `dir="rtl"` på `<html>` i `zee-starter`, vars CSS nu använder logiska
  egenskaper (`padding-inline-start` och så vidare). I admin skrivs texterna
  på sådana språk från höger till vänster i redigeraren. En webbplats med
  ett språk ger fortfarande samma HTML som före språken, frånsett temats
  versionsnummer (0.4.0).

## Att bestämma innan fas 1

- **Huvudspråket utan prefix** (föreslaget) eller prefix för alla språk.
  Utan prefix ändras inga befintliga adresser.
- **404 för saknade översättningar** (föreslaget) eller huvudspråkets innehåll
  som reserv.
- **Admins språk per användare** (föreslaget) eller kvar som en inställning
  för hela webbplatsen.

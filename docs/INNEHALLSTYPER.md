# Plan: egna innehållstyper

Idag har ZeeMS en sorts innehåll: **sidor**. Egna innehållstyper låter en
administratör skapa fler sorter, som inlägg, evenemang, produkter eller
medarbetare. Var och en får egna fält, en egen adress (`/evenemang/…`), en
lista i admin, mallar i temat och rätt strukturerad data för sökmotorer.

## Mål

- En administratör skapar en innehållstyp i admin, utan att skriva kod: namn,
  adress, fält och hur den syns för sökmotorer.
- Redaktörer och skribenter fyller i ett formulär med riktiga fält (datum,
  pris, bild …) och samma blockredigerare som för sidor.
- Webbplatsen visar varje post på en egen adress och listar posterna på en
  arkivsida, sorterade och sidindelade. Det fungerar i både dynamiskt och statiskt läge.
- Fälten blir strukturerad data (schema.org), så att ett evenemang kan synas
  med datum och plats i Googles resultat.
- Samma roller, granskning, SEO, omdirigeringar, sitemap och MCP-stöd som sidor
  redan har.

## Begrepp

| Begrepp | Betydelse |
| --- | --- |
| **Innehållstyp** | En sort innehåll, t.ex. "Evenemang". Har ett namn i singular och plural, en adressdel (`evenemang`) och en lista med fält. |
| **Fält** | En uppgift som varje post har, t.ex. "Startdatum". Har en nyckel (`start`), en fälttyp, en etikett, om det är obligatoriskt och ev. en schema.org-egenskap. |
| **Post** | En sak av en innehållstyp, t.ex. evenemanget "Vårkonsert". Har rubrik, adress, status, fältvärden, block och SEO-fält, precis som en sida. |
| **Arkiv** | Sidan som listar en typs poster, på typens adress (`/evenemang`). |

## Datamodell

Två nya tabeller. Fältvärden lagras som JSON, så att en ny typ eller ett nytt
fält inte kräver någon databasmigrering. MariaDB, MySQL och SQLite kan alla
sortera och filtrera på JSON-värden.

**`content_types`**: `id`, `handle` (unik, t.ex. `event`), `name`,
`name_plural`, `prefix` (adressdel, unik), `fields` (JSON), `settings` (JSON:
om posterna har block, standardsortering, antal per arkivsida, schema.org-typ,
om arkivet visas), tidsstämplar.

**`entries`**: `id`, `content_type_id`, `title`, `slug` (unik inom typen),
`status` (utkast, granskning, publicerad), `published_at`, `author_id`,
`fields` (JSON), `blocks` (JSON), `meta_title`, `meta_description`,
`canonical_url`, `noindex`, `og_image`, tidsstämplar.

Sidor stannar som de är. Att göra om sidor till "bara en innehållstyp" vore
renare på sikt, men det skulle röra allt som redan fungerar. Det kan göras
senare, när innehållstyperna har satt sig.

## Fälttyper

Fas 1: text, flerradig text, Markdown, nummer, datum, datum och tid,
kryssruta, val ur lista, länk (URL), e-post och bild (från mediebiblioteket).

Varje fälttyp är en klass med samma upplägg som blocktyperna, och sköter fyra
saker:

- **formulärfältet** i admin,
- **kontroll och rensning** av det som skickas in (obligatoriskt, rätt format,
  tillåtna länkar),
- **visning** i temat (datum i webbplatsens språk, Markdown som HTML, bild som
  responsiv `<picture>`),
- **värdet för schema.org** (datum som ISO 8601, bild som URL).

Plugins kan senare registrera egna fälttyper på samma sätt som de lägger till
blocktyper.

## Admin

- **Innehållstyper** (bara administratörer, ny behörighet
  `content_types.manage`): skapa, ändra och ta bort typer. Fälten byggs i en
  lista där de kan läggas till, ordnas om och tas bort. Fem färdiga mallar
  finns att utgå från: Inlägg, Evenemang, Produkt, Medarbetare och Referens.
- **Varje typ i menyn** (t.ex. "Evenemang") med lista, filter (alla, mina,
  väntar på granskning, utkast) och redigerare. Redigeraren har typens fält
  överst, sedan blocken (om typen har block) och SEO-fälten, med samma
  förhandsvisning av Googles resultat som för sidor.
- **Behörigheter**: samma som sidor (`pages.create`, `pages.edit_any`,
  `pages.publish`). Skribenter skriver egna poster och skickar dem för
  granskning, redaktörer publicerar.
- **Ta bort en typ** går bara när den saknar poster, så att inget innehåll
  försvinner av misstag.
- **Ändra ett fält**: ett borttaget fält försvinner ur formuläret, men värdena
  ligger kvar i posterna tills de sparas. Om fältet läggs tillbaka med samma
  nyckel kommer värdena tillbaka.

## Webbplatsen och temat

- **Adresser**: `/{prefix}` är arkivet, `/{prefix}/{slug}` en post,
  `/{prefix}/page/2` nästa arkivsida (en sökväg och ingen `?page=`, så att det fungerar statiskt). Ett prefix får inte krocka med en sida
  eller med det ZeeMS använder (`admin`, `mcp` …), och tvärtom: en sida kan
  inte få en adress som en typ redan använder.
- **Mallar** letas upp från det mest specifika till det allmänna:
  `entry-{handle}` → `entry` för en post, och `archive-{handle}` → `archive`
  för arkivet. `zee-starter` får `entry` och `archive`, som visar fälten i en
  enkel faktaruta.
- **I mallarna**: `$entry->field('start')` ger värdet,
  `$entry->display('start')` ger det färdigformaterat (t.ex. "12 mars 2027"),
  och `$entry->fieldList()` alla ifyllda fält med etiketter.
- **Ett nytt block, "Lista med innehåll"**, visar de senaste eller kommande
  posterna av en typ på vilken sida som helst. Det kan till exempel vara "tre
  senaste nyheterna" på startsidan.
- **Omdirigeringar**: ändras en posts adress eller en typs prefix läggs
  301-omdirigeringar till automatiskt, precis som för sidor.

## SEO

- Titel, beskrivning, canonical, Open Graph och noindex per post, som för sidor.
- **schema.org**: typen väljer en schema.org-typ (`Article`, `BlogPosting`,
  `NewsArticle`, `Event`, `Product`, `Person`, `CreativeWork` eller ingen), och
  varje fält kan kopplas till en egenskap (`startDate`, `location`, `price`,
  `jobTitle` …). Mallarna för Evenemang, Produkt och de andra har detta ifyllt.
  Därtill kommer `BreadcrumbList`: webbplats › arkiv › post.
- Arkivet får `CollectionPage` och `rel="next"`/`rel="prev"`.
- Posterna och arkiven tas med i `sitemap.xml`.

## Statiskt läge

Byggen skriver alla publicerade poster och alla arkivsidor. Det statiska
läget byggs om när en post eller en typ ändras, och schemalagda poster går
live på samma sätt som schemalagda sidor.

## MCP

- `list_content_types` beskriver typerna och deras fält, så att AI:n vet vad
  den ska fylla i. Samma information finns som resursen `zeems://content-types`.
- `list_entries`, `get_entry`, `create_entry`, `update_entry` och
  `delete_entry` följer samma regler som verktygen för sidor.
- Granskningsregeln gäller också poster. I fas 1 kan AI:n inte ändra en
  publicerad post när granskning krävs; den får ett tydligt besked om det.
  Förslag som en människa godkänner kommer i fas 2.

## Faser

### Fas 1: grunden (klar)

1. Tabeller, modeller och fälttyperna ovan.
2. Innehållstyper i admin, med fältbyggare och fem färdiga mallar.
3. Poster i admin: lista, redigerare, roller och granskning.
4. Webbplatsen: post- och arkivsidor, mallar i temat, `zee-starter`-mallar.
5. SEO: metadata, schema.org med fältkoppling, brödsmulor, sitemap,
   automatiska omdirigeringar.
6. Statiska byggen med poster och arkiv.
7. Blocket "Lista med innehåll".
8. MCP-verktyg och resurs för typer och poster.
9. Tester och dokumentation.

Så blev det, där det skiljer sig från planen:

- Fälttyperna är en klass, `App\Content\Field`, med en gren per typ. Det blev
  enklare än en klass per typ, och plugins kan få registrera egna typer i fas 2.
- Teman som saknar `entry` och `archive` (även de som gjordes före
  innehållstyperna) får ZeeMS egna mallar i `resources/views/content/`.
- Valutan för `price` tas från fältet med `priceCurrency`, annars SEK.
- Fältvärdena är också sorterbara efter text, nummer och val, inte bara datum.

### Fas 2: koppla ihop innehåll (klar)

- **Relationsfält**: en post pekar på en annan, t.ex. ett evenemang som pekar på
  en plats eller ett inlägg som pekar på en medarbetare som författare.
- **Kategorier och taggar** (taxonomier), med egna arkivsidor
  (`/nyheter/kategori/press`).
- **Filter i arkivet** på fält, t.ex. kommande evenemang eller produkter i lager.
- **Förslag för poster**: AI-ändringar på publicerade poster väntar på
  granskning, som för sidor.
- **Typer i kod**: ett tema eller plugin tar med egna typer i en
  `content-types/*.json`, t.ex. ett eventplugin med "Evenemang".
- **Flöden**: RSS eller Atom per typ, t.ex. för nyheter.

Så blev det:

- **Relationsfält** är fälttypen "Koppling till en post", till en eller flera
  poster av en vald typ. På posten blir kopplingen en länk, och i schema.org
  den kopplade postens typ (en plats under `location` blir en `Place`). Den
  kopplade posten visar vad som pekar på den (`$entry->linkedFrom()`).
- **Kategorier och taggar** är inte egna tabeller. Ett valfält eller ett
  taggfält kan få "en sida för varje värde": `/nyheter/kategori/press` och
  `/nyheter/tagg/lansering`, med egna sidor, canonical och sitemap. Mallen
  "Nyheter" har båda.
- **Filter i arkivet** är länkar till kategori- och taggsidorna. De fungerar
  även statiskt, vilket filter med `?kategori=` inte skulle göra. "Kommande
  evenemang" fanns redan i fas 1 (dölj passerade). Blocket "Lista med
  innehåll" kan visa bara en kategori eller tagg.
- **Förslag** gäller nu både sidor och poster: tabellen heter `proposals`.
- **Typer i kod**: `content-types/*.json` i ett aktiverat plugin eller i det
  aktiva temat läses in när pluginet aktiveras, temat byts eller listan med
  innehållstyper öppnas. Fält och inställningar följer filen. Namn och adress
  kan ändras i admin, och "Gör den till vår egen" kopplar loss typen. En
  typ som skapats i admin tas aldrig över.
- **Flöden** är RSS 2.0, på `/<prefix>/feed.xml`, med kategorier och taggar,
  och en `<link rel="alternate">` på typens sidor. Det slås på per typ, och är
  på för mallen "Nyheter".

### Fas 3: export, import och grupper (klar)

- **Upprepningsbara fältgrupper**: fälttypen "Upprepad grupp" har egna
  delfält, ett per rad som `kodnamn | etikett | typ | schema.org-egenskap`.
  I redigeraren läggs rader till, flyttas och tas bort, och tomma rader tas
  bort när posten sparas. På webbplatsen blir gruppen en tabell under en egen
  rubrik. schema.org-egenskapen kan ange typen på raderna, så att
  `subEvent:Event` gör programpunkterna till egna `Event`. Mallen Evenemang
  har ett program. Delfälten kan vara enkla värden, men inte taggar,
  kopplingar eller nya grupper.
- **Export och import** av innehållstyper och poster som JSON, under
  Innehållstyper och med `php artisan zeems:content:export` och
  `zeems:content:import`.
  - Kopplingar skrivs som `typ:adress` i stället för id, så att de fungerar på
    en annan webbplats. De återställs när alla poster finns på plats.
  - Det som redan finns lämnas orört, om man inte kryssar i att det ska
    uppdateras. Typer från plugins och teman uppdateras aldrig.
  - Allt kontrolleras med samma regler som i admin. Det som inte gick att
    importera listas med orsak.
  - Mediefiler ingår inte: bilder behåller sina adresser.

Headless-API och flerspråkighet bygger på innehållstyperna, men är egna
punkter på roadmapen.

## Beslut och öppna frågor

- **Beslutat**: fältvärden i JSON i stället för en tabell per typ. Det är
  enklare att installera och ändra, och räcker för de mängder en
  ZeeMS-webbplats har. Blir det långsamt för stora typer kan virtuella
  kolumner med index läggas till för enskilda fält.
- **Beslutat**: sidor förblir egen modell i fas 1.
- **Öppet**: ska skribenter kunna skapa innehållstyper? Förslaget är nej, bara
  administratörer.
- **Öppet**: ska ett arkiv kunna vara startsida? Förslaget är att det inte
  behövs: blocket "Lista med innehåll" på startsidan täcker det.

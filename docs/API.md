# Headless-API

Webbplatsens publicerade innehåll som JSON under `/api/v1`, för en egen
frontend (Nuxt, Next, Astro, SvelteKit, en app). Slås på under
**Headless-API** i admin (behörigheten `settings.manage`). `ZEEMS_API=false`
i `.env` stänger av det helt på servern.

API:t är bara för läsning. Innehåll ändras i admin eller av en AI-assistent
via MCP-servern (se [MCP.md](MCP.md)). Formulär är undantaget: de tar emot
svar (se [FORMULAR.md](FORMULAR.md)).

## Ändpunkter

| | |
| --- | --- |
| `GET /api/v1` | vad som finns |
| `GET /api/v1/site` | namn, slogan, språk, logotyp, ikon, SEO för startsidan |
| `GET /api/v1/navigation` | menyn som temat visar den: sidor, sedan innehållstyper med arkiv |
| `GET /api/v1/pages` | publicerade sidor (sammanfattningar) |
| `GET /api/v1/pages/{id}` | en sida med block, HTML, SEO och översättningar |
| `GET /api/v1/content-types` | innehållstyper med fält, val och kategorier |
| `GET /api/v1/content-types/{handle}` | en innehållstyp |
| `GET /api/v1/content/{handle}` | poster i typens ordning; `filter[fält]=värde` |
| `GET /api/v1/content/{handle}/{id eller slug}` | en post med fält, formaterade värden, kopplingar, block, HTML och SEO |
| `GET /api/v1/route?path=/en/events/konsert` | vad som finns på en adress |
| `GET /api/v1/search?q=jazz` | sidor och poster |
| `GET /api/v1/media`, `/media/{id}` | filer med storlekar och responsiva varianter |
| `GET /api/v1/forms/{handle}` | ett formulärs fält, för att rita det |
| `POST /api/v1/forms/{handle}` | skicka ett formulär |
| `GET /api/v1/openapi.json` | OpenAPI 3.1, med varje innehållstyps fält |

Parametrar: `?lang=en` (huvudspråket annars), `?page=` och `?per_page=`
(högst 100) för listor, `?html=0` för att slippa den renderade HTML:en.

Listor:

```json
{"data": [...], "meta": {"page": 1, "per_page": 20, "total": 42, "last_page": 3},
 "links": {"prev": null, "next": "https://cms.example.com/api/v1/pages?page=2"}}
```

Fel: `{"error": {"code": "not_found", "message": "…"}}` med 401, 404 eller 422.

## Routern

En frontend som speglar webbplatsen behöver bara en catch-all-route som
frågar `GET /api/v1/route?path=<adressen>`:

| `type` | |
| --- | --- |
| `page` | en sida (även startsidan, för `/` och `/en`) |
| `entry` | en post |
| `archive` | en innehållstyps arkiv, eller en kategori- eller taggsida, med `entries` och `meta` |
| `home` | startsidan när ingen sida är vald som startsida |
| `redirect` | `{"to": "/ny-adress", "status": 301}` |

Allt annat är 404. Språk med egen domän: skicka hela adressen,
`?path=https://example.de/uber-uns`.

## SEO

Sidor, poster och arkiv har `seo`: titel, beskrivning, kanonisk URL,
`noindex`, Open Graph-typ och -språk, bild, `alternates` (hreflang) och
`json_ld`, samma strukturerade data som temana skriver ut. En headless-sajt
skriver ut dem i `<head>` och förlorar ingenting.

## Åtkomst

- **Öppet** (standard): publicerat innehåll syns ändå på webbplatsen.
- **Med nyckel**: stäng av "Publicerat innehåll kan läsas utan nyckel" och
  skapa nycklar under Headless-API. En nyckel (`zapi_…`) läser bara
  publicerat innehåll. Skicka den som `Authorization: Bearer zapi_…` eller
  `?key=`. Bara en SHA-256-hash sparas.
- **Förhandsvisning**: en personlig åtkomsttoken (`zeems_…`, från Mitt
  konto) för någon som får redigera alla sidor, med `?preview=1`, visar även
  utkast och schemalagt innehåll. Svaren får då `Cache-Control: private`.

`ZEEMS_API_PER_MINUTE` (300) anrop per minut och nyckel eller adress.

## Frontendens adress

Med **Frontendens adress** satt (t.ex. `https://www.example.com`) pekar
länkar, kanoniska URL:er och hreflang dit, medan bilder och filer
fortfarande pekar på ZeeMS (`/media/…` finns bara där). Utan den pekar allt
på ZeeMS.

## Cache och CORS

- Varje svar har en `ETag`; med `If-None-Match` blir svaret `304` utan
  innehåll. Publika svar: `Cache-Control: public, max-age=60, stale-while-revalidate=300`.
- CORS: alla webbplatser får läsa API:t från webbläsaren, eller bara de som
  listas. Formulär tar alltid bara emot från webbplatsens egna adresser,
  frontendens adress och de listade.

## Webhooks

Adresser under **Webhooks** får en POST när sidor, poster, media,
omdirigeringar eller innehållstyper ändras, en gång per ändring i admin
(efter svaret):

```json
{"event": "content.changed", "site": "https://cms.example.com",
 "changes": [{"type": "page", "id": 4, "locale": "sv", "path": "/om-oss", "published": true, "action": "updated"}],
 "sent_at": "2026-12-20T12:00:00+00:00"}
```

Utkast som förblir utkast skickas inte. Kroppen signeras med HMAC-SHA256 och
hemligheten som visas i admin: `X-ZeeMS-Signature: sha256=<hex>`. En build
hook hos Netlify, Vercel eller Cloudflare Pages bygger då om frontenden.

## Exempel

Nuxt:

```js
// pages/[...slug].vue
const route = useRoute()
const { data } = await useFetch('https://cms.example.com/api/v1/route', {
  query: { path: route.path },
})
useHead({ title: data.value.data.seo.title })
```

Typer för TypeScript: `npx openapi-typescript https://cms.example.com/api/v1/openapi.json -o zeems.d.ts`.

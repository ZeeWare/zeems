# Formulär

Formulär byggs under **Formulär** i admin och visas på sidor med blocket
**Formulär**. Samma formulär fungerar i dynamiskt läge, i statiskt läge och
från en headless-frontend.

## Fält

| Typ | Kontroll |
| --- | --- |
| Text, längre text | högst 500 respektive 10 000 tecken |
| E-post, telefon, webbadress, tal, datum | rätt format |
| Rullgardinsmeny, radioknappar | ett av alternativen |
| Kryssrutor | några av alternativen (sparas som lista) |
| Kryssruta | ja/nej, t.ex. samtycke (obligatorisk = måste kryssas i) |

Varje fält har etikett, nyckel (används i JSON, CSV och webhooken),
exempeltext och hjälptext. Alternativ skrivs ett per rad, `värde|Text` om
det som sparas ska skilja sig från det som visas.

## Hur det fungerar

Blocket är ett vanligt `<form method="post">` mot `/zeems/forms/<kortnamn>`:

- **Utan JavaScript** postar webbläsaren formuläret. Gick det bra skickas
  besökaren tillbaka till sidan med `#zeems-form-<kortnamn>-sent`, och CSS
  (`:target`) visar tackmeddelandet och döljer formuläret, även på en statisk
  sida. Annars visar ZeeMS en enkel sida med vad som behöver rättas och en
  länk tillbaka (webbläsarens bakåt behåller det man skrivit).
- **Med JavaScript** skickar ett litet inbäddat skript formuläret i
  bakgrunden (`Accept: application/json`), visar fel vid varje fält med
  `aria-invalid` och `aria-describedby`, flyttar fokus och rapporterar
  `generate_lead` till GA4.
- Felmeddelanden kommer på sidans språk (`_zeems_locale`).

## Statiskt läge

En statisk värd kör ingen kod, så formuläret skickas till ZeeMS på dess egen
adress: **Inställningar → Adress som formulär skickas till**, annars
webbplatsens adress (`site.url`). ZeeMS behöver alltså vara nåbart för
besökare på den adressen, även om admin i övrigt ligger bakom inloggning.

Webbläsare skickar `Origin`, och ZeeMS tar bara emot formulär från
webbplatsens egna adresser: ZeeMS själv, den statiska webbplatsen, språkens
egna domäner, headless-frontendens adress och adresserna under Headless-API →
CORS. Svaren har CORS-huvuden för samma adresser.

Vill man inte att ZeeMS tar emot svar alls kan ett formulär skickas till en
annan tjänst (Formspree, Netlify Forms …) med **Skicka till en annan tjänst
i stället**. Då används varken skriptet, skräpskyddet eller svarslistan.

## Svaren

- **Sparas** i admin, med antal nya i menyn. Kan stängas av per formulär.
- **E-post** till valfria adresser; svar på e-posten går till besökarens
  e-postfält. Kräver `MAIL_*` i `.env`.
- **Webhook**: en POST med JSON för varje svar:

  ```json
  {"event": "form.submitted",
   "form": {"id": 1, "handle": "kontakt", "name": "Kontakt"},
   "submission": {"id": 12, "data": {"namn": "Ada"}, "answers": [{"key": "namn", "label": "Namn", "value": "Ada"}],
                  "page_url": "https://example.com/kontakt", "locale": "sv", "created_at": "…"}}
  ```

- **CSV** med en kolumn per fält (UTF-8 med BOM för Excel; celler som börjar
  med `=`, `+`, `-` eller `@` skyddas mot formler).
- **Gallring**: svar äldre än formulärets antal dagar tas bort varje natt
  (`schedule:run`). Spara inte personuppgifter längre än nödvändigt.

E-post och webhook skickas efter att besökaren fått sitt svar, så en
långsam e-postserver gör inte formuläret långsamt.

## Skräp

- Ett dolt fält (`_zeems_website`) som bara robotar fyller i.
- Skriptet anger när formuläret visades; under två sekunder är ingen människa.
- Högst `ZEEMS_FORMS_PER_MINUTE` (10) formulär per minut och besökare.

Skräp får samma svar som ett riktigt formulär men sparas och skickas inte.
Ingen CAPTCHA och inga kakor.

## För utvecklare

- Krokar: `form.data` (filter, ändra svaren innan de sparas) och
  `form.submitted` (action, t.ex. skicka vidare till ett CRM).
- Teman kan ersätta `blocks/form.blade.php` med `templates/blocks/form.blade.php`.
- Headless: `GET /api/v1/forms/<kortnamn>` beskriver fälten, och
  `POST /api/v1/forms/<kortnamn>` (eller `/zeems/forms/<kortnamn>`) tar emot
  JSON och svarar `{"ok": true, "message": "…"}` eller 422 med `errors` per fält.
- MCP: `list_forms`, `get_form`, `save_form` och `list_form_submissions`
  (behörigheten `forms.manage`: administratörer och redaktörer).

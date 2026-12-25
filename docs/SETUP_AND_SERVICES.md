# Externe diensten, hosting en environment variables

Wat Numico nodig heeft om buiten de ontwikkelmachine te draaien. Een dienst activeren of betalen is een beslissing van de eigenaar.

## 1. Externe diensten

| Dienst | Nodig voor | Status | Kosten | Actie eigenaar |
|---|---|---|---|---|
| **Vercel** | Frontend (mynumico.com) | Actief | bestaand | Eerst testen in Vercel Preview; productie pas na acceptatie |
| **Hosting backend** (Laravel Cloud) | API, queue-worker, scheduler, database, privéopslag | **Live**: Laravel Cloud, app `numico`, omgeving `production`, eu-central-1; database, Valkey-cache en privébucket `numico-receipts-production` (R2, EU) gekoppeld (23 dec). Worker (1×) en scheduler draaien sinds 23 dec; hibernatie uit (± $6–8 per maand); `RECEIPTS_ASYNC_EXTRACTION=true` | betaald | Back-upherstel testen; ongebruikte WebSocket-server verwijderen (± $5 per maand) (zie §2 en §5) |
| **OpenAI** | Bonnen uitlezen, assistent | Actief: de assistent antwoordt live (23 dec) | per gebruik | Maandbudget + melding bij 80% in het OpenAI-dashboard |
| **Mailprovider** (Resend via Laravel Cloud) | Wachtwoordherstel, e-mailverificatie; fase 6 ook inkomende mail | Domein `mynumico.com` geverifieerd in Resend (EU, 23 dec); Laravel Cloud zet `MAIL_MAILER`, afzender `no-reply@mynumico.com` (Numico) en de sleutel zelf. Vereist het pakket `resend/resend-php` | gratis binnen de Resend-limieten | DMARC-record `_dmarc` toevoegen bij Vercel DNS |
| **GitHub Actions** | CI | Workflow toegevoegd | gratis binnen de limieten | — |
| Inkomende mail-webhook (fase 6) | Bonnen doorsturen | Later | provider-afhankelijk | Beslissen in fase 6; bij voorkeur dezelfde provider |

Juridisch, ook vóór de eerste pilotgebruiker: een **privacyverklaring** die OpenAI als subverwerker noemt, de opslaglocatie en bewaartermijn vastlegt, en een **korte schriftelijke pilotafspraak**. De privacyverklaring staat op `/privacy`. Voor de gegevens van anderen in bonnen en bankafschriften is ook een verwerkersovereenkomst met de klant nodig: zie het concept in [`VERWERKERSOVEREENKOMST_CONCEPT.md`](VERWERKERSOVEREENKOMST_CONCEPT.md).

**Back-ups en bewaartermijn (gecontroleerd 25 dec 2026):** de databasecluster heeft dagelijkse snapshots met `retention_days` 7 (op 25 dec verhoogd van 1). Volgens de documentatie van Laravel Cloud blijven binaire logs ongeveer 8 dagen staan. Van de bonbestanden staat elke nacht een kopie in de privébucket `numico-receipts-backup` (R2, EU), als `RECEIPTS_BACKUP_DISK` is ingevuld. Wijzig je de bewaartermijn of maak je een handmatige back-up (die blijft staan tot je hem verwijdert), pas dan `Privacy.tsx` en het concept aan. Na het terugzetten van een back-up kunnen verwijderde accounts terugkomen: draai dan eerst `php artisan accounts:reapply-deletions` en daarna hetzelfde met `--force`. De merktekens blijven 30 dagen staan; stel de bewaartermijn van back-ups nooit langer in.

**Database herstellen (getest 25 dec 2026):**

1. Zet de back-up terug als nieuwe cluster. De bestaande database blijft staan.
2. Controleer aantallen en totalen per gebruiker. Verbind vanaf de app via het interne adres (`…eu-central-1.db.laravel.cloud`); het adres met `.public.` weigert de verbinding.
3. Koppel de nieuwe cluster aan de omgeving en deploy.
4. Draai `php artisan migrate --force`: een oudere back-up mist de nieuwste migraties.
5. Draai `php artisan accounts:reapply-deletions`, en met `--force` als er accounts terug zijn.
6. Verwijder de oude cluster pas als alles klopt.

Wat na de back-up is ingevoerd, is weg. Ontbreken er bonbestanden, zet ze dan terug met `php artisan receipts:backup --restore`.

**Verwerkersovereenkomsten met leveranciers (voorwaarden gelezen 25 dec 2026).** Bewaar per dienst de geldende versie met een factuur in één map en controleer dat het account op naam van BS Designer staat.

| Dienst | Contractpartij | Waar | Actie eigenaar |
|---|---|---|---|
| Laravel Cloud (incl. Cloudflare R2, via Laravel afgenomen) | Laravel Holdings Inc. | trust.laravel.com, "Data Processing Agreement"; de Cloud-voorwaarden verwijzen ernaar | Downloaden en waarborg voor doorgifte bevestigen |
| OpenAI | OpenAI Ireland Ltd. voor klanten in de EER | openai.com/policies/data-processing-addendum | Op een API-factuur controleren welke organisatie en contractpartij erop staan |
| Resend | Plus Five Five, Inc. | resend.com/legal/dpa; getekende versie volgens de AVG-controle onder Settings → Documents | Downloaden |
| Vercel | Vercel Inc. | vercel.com/legal/dpa | Controleren dat het team voor BS Designer handelt |

## 2. Hostingeisen

De gekozen omgeving moet:

1. PHP 8.3 met `mbstring`, `pdo` + driver van de gekozen database, `zip`, `fileinfo`, `curl`, `openssl`.
2. Een **permanente worker** draaien: `php artisan queue:work --tries=3 --timeout=120` (vanaf fase 1).
3. Een **scheduler** draaien: elke minuut `php artisan schedule:run` (vanaf fase 1).
4. **Privéopslag** die API en worker allebei lezen (gedeelde disk of S3-compatibele opslag), niet publiek bereikbaar.
5. Een database met **dagelijkse back-ups**, plus een geteste **hersteloperatie** (database én bestanden samen).
6. HTTPS op een eigen domein, bijvoorbeeld `api.mynumico.com`.

Uploadlimiet: PHP `upload_max_filesize ≥ 10M` en `post_max_size ≥ 12M` (zie `backend/public/.user.ini`).

### Eerste deploy: besloten staging

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env   # en vul de waarden uit §3 in
php artisan key:generate
php artisan migrate --force          # alleen additieve migraties
php artisan config:cache && php artisan route:cache
```

Voer dit uit op een **lege stagingomgeving** met een eigen database en privéopslag. Gebruik geen productiegegevens of echte bonnetjes. Stel `VITE_API_BASE_URL` alleen voor de besloten Vercel Preview in, met de HTTPS-URL van de staging-API. Zet `APP_URL` op diezelfde API-URL en gebruik voor `FRONTEND_URL` en `CORS_ALLOWED_ORIGINS` de exacte HTTPS-origin van de preview.

Controleer vóór je productie koppelt:

1. Registreer een testaccount via de preview. Open de verificatielink vanuit een echte testinbox, ook zonder actieve sessie, en log daarna in. Een geslaagde registratie of `/up` met HTTP 200 bewijst geen mailbezorging.
2. Vraag een wachtwoordreset aan via de preview. Open de ontvangen link, wijzig het wachtwoord en log in met het nieuwe wachtwoord.
3. Upload een fictieve PDF. Download het origineel en controleer na een redeploy dat het bestand en het origineel in de ZIP-export byte voor byte kloppen. Controleer met een tweede testaccount dat dit bestand niet toegankelijk is.

Pas als deze controles slagen, stel je `VITE_API_BASE_URL` voor productie in en bouw je de frontend opnieuw.

## 3. Environment variables

### Backend (`backend/.env`) — voorbeeld in `backend/.env.example`

| Variabele | Productiewaarde | Waarom |
|---|---|---|
| `APP_ENV` | `production` | |
| `APP_DEBUG` | `false` | **Verplicht** — anders lekken foutdetails |
| `APP_KEY` | via `php artisan key:generate` | Versleuteling, ondertekende links |
| `APP_URL` | `https://api.mynumico.com` | Basis van de verificatielink in de mail |
| `FRONTEND_URL` | `https://mynumico.com` | Links in herstel- en verificatiemails, redirect na verificatie |
| `CORS_ALLOWED_ORIGINS` | `https://mynumico.com,https://www.mynumico.com` | Zonder dit weigert de browser elke API-aanroep |
| `TRUSTED_PROXIES` | `*` op Laravel Cloud / achter een load balancer; leeg als PHP direct aan internet hangt | Juiste client-IP voor rate limits, HTTPS en ondertekende links |
| `DB_CONNECTION` + `DB_*` | van de host | SQLite is niet geschikt voor API + worker op meerdere machines |
| `QUEUE_CONNECTION` | `database` | |
| `DB_QUEUE_RETRY_AFTER` | `150` | Zie `ARCHITECTURE.md` §4 |
| `CACHE_STORE` | `database` (of `redis`) | Locks en de AI-circuit breaker moeten tussen API en worker gedeeld worden; **niet** `file` bij meerdere servers |
| `RECEIPTS_DISK` | `local` (gedeelde persistente schijf) of `s3` | Privéopslag voor upload, uitlezen, download en ZIP-export |
| `MAIL_MAILER` | `smtp` met `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME` en `MAIL_PASSWORD` van de gekozen provider | Herstel- en verificatiemails |
| `MAIL_FROM_ADDRESS` | `no-reply@mynumico.com` | Moet bij de provider geverifieerd zijn |
| `OPENAI_API_KEY` | geheim | Alleen op de server |
| `OPENAI_MODEL` | `gpt-6-luna` | |
| `OPENAI_TIMEOUT`, `OPENAI_CONNECT_TIMEOUT`, `AI_REQUEST_TIME_LIMIT`, `AI_LOCK_SECONDS` | `100`, `10`, `120`, `180` | Samen aanpassen |
| `AI_QUOTA_PAUSE_MINUTES` | `15` | Pauze na `insufficient_quota` |
| `RECEIPTS_BACKUP_DISK` | naam van een tweede privéschijf (productie: `receipts-backup`) of leeg | Nachtelijke kopie van originele bonnen; leeg = geen back-up |
| `RECEIPTS_ASYNC_EXTRACTION` | `false` tot worker en scheduler draaien, daarna `true` | Fase 1: uitlezen in een queue-job in plaats van in het HTTP-verzoek. Zie §5 |
| `OPENAI_PRICE_INPUT_MICROS_PER_MILLION`, `OPENAI_PRICE_OUTPUT_MICROS_PER_MILLION` | prijs van `OPENAI_MODEL` per miljoen tokens in micro-dollars (2,50 USD = `2500000`) | Kosten per bon in `processing_runs.cost_micros`. Leeg: alleen tokens worden vastgelegd |
| `AI_MONTHLY_BUDGET_MICROS` | maandbudget in micro-dollars (10 USD = `10000000`) | Waarschuwing bij 80% (bonnen en assistent samen, kalendermaand Nederlandse tijd). Werkt alleen met beide `OPENAI_PRICE_*`; het blokkeert niets. Leeg: geen bewaking |
| `ALERT_EMAIL` | mailadres van de beheerder | Ontvangt het weekbericht, nieuws over verbeteringen en alle waarschuwingen. Leeg: geen mails, waarschuwingen alleen als `critical`-regel in de log |
| `AUTOPILOT_ENABLED` | `true` | `false` zet alle regel- en koppelvoorstellen voor iedereen uit (na een deploy) |
| `OPENAI_BASE_URL` | **niet zetten** in staging of productie | Alleen voor een lokale nepserver bij het testen van een echte worker zonder kosten |
| `SANCTUM_EXPIRATION` | `43200` (30 dagen) | Levensduur van een login |
| `LOG_LEVEL` | `warning` | Geen documentinhoud of bankomschrijvingen in logs |
| `INBOUND_EMAIL_DOMAIN` | ontvangstdomein in Resend, bijvoorbeeld `in.mynumico.com` (of het `<id>.resend.app`-adres) | Fase 6: adressen `bon-<token>@<domein>`. Leeg = bonnen mailen staat uit. Zie §6 |
| `RESEND_INBOUND_WEBHOOK_SECRET` | geheim (`whsec_…`) van de `email.received`-webhook | Alleen ondertekende webhooks worden aangenomen. Leeg = webhook antwoordt 404 |
| `RESEND_INBOUND_API_KEY` | leeg, of een Resend-sleutel die ontvangen mail mag lezen | Valt terug op `RESEND_KEY` (gezet door Laravel Cloud) |
| `INBOUND_EMAIL_POLL` | `true` zolang er geen webhook is | De scheduler haalt elke minuut nieuwe mail op bij Resend (`inbound:poll`). Het gratis Resend-abonnement heeft maar één webhook, en die gebruikt Laravel Cloud al |
| `INBOUND_EMAIL_DAILY_LIMIT` | `50` | Maximaal aantal verwerkte mails per adres per dag |

**Mail testen.** `MAIL_MAILER=log` bezorgt niets. Voor lokaal testen met Mailpit: `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025` als Laravel en Mailpit op dezelfde machine draaien; laat `MAIL_URL` en SMTP-inloggegevens leeg. Dat controleert de mails en links, niet bezorging bij een echte inbox. Gebruik voor staging SMTP volgens de instellingen van de gekozen provider. Wil je rechtstreeks de Postmark- of Resend-API gebruiken, voeg dan eerst de [Laravel-mailafhankelijkheden](https://laravel.com/docs/12.x/mail#driver-prerequisites) toe: de huidige lockfile bevat geen `symfony/postmark-mailer` of `resend/resend-php`.

Bij `s3`: gebruik een privébucket zonder openbare toegang en vul `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION` en `AWS_BUCKET` in. Stel daarnaast `AWS_ENDPOINT` en zo nodig `AWS_USE_PATH_STYLE_ENDPOINT` in bij S3-compatibele opslag. Gebruik bij de standaardinstelling [Bucket owner enforced](https://docs.aws.amazon.com/AmazonS3/latest/userguide/about-object-ownership.html) van Amazon S3 ook `RECEIPTS_S3_BUCKET_OWNER_ENFORCED=true`. Gebruik dezelfde configuratie voor de API en worker. Gebruik nooit de schijf `public` voor bonnetjes.

Laat `RECEIPTS_DISK=local` staan zolang er nog bestanden op de lokale schijf staan die niet zijn overgezet. Kopieer en verifieer bestaande bestanden op hetzelfde relatieve pad vóór je wisselt; de instelling verplaatst geen bestanden. Test in staging met een voorbeeldbon: upload, lees terug na een redeploy, download als eigenaar en maak een ZIP-export. Reserveer voor externe opslag voldoende tijdelijke schijfruimte voor zowel de opgehaalde bestanden als de ZIP (samen tot circa 400 MB per export).

### Frontend (Vercel → Project Settings → Environment Variables)

| Variabele | Waarde | Waarom |
|---|---|---|
| `VITE_API_BASE_URL` | `https://api.mynumico.com` | Zonder deze waarde zijn de accountfuncties in productie uitgeschakeld. Wordt tijdens de build ingebakken: na wijzigen opnieuw deployen. |

### GitHub

Geen secrets nodig. CI gebruikt geen OpenAI-sleutel; alle HTTP-aanroepen in tests zijn gefaket.

## 4. Beheerdersmeldingen

Bij een opgebruikt AI-tegoed of een ongeldige sleutel schrijft de backend een `critical`-regel naar de log (maximaal één per 15 minuten bij quota). Laat de hosting die regels doorsturen naar e-mail of Slack (bijvoorbeeld via een log-kanaal in `config/logging.php`); anders ziet niemand ze. Dit is een instelling bij de host, geen codewijziging.

`operations:watch` draait elke 5 minuten via de scheduler en waarschuwt bij taken langer dan 10 minuten (hoogstens elke 6 uur) en bij 80% van het AI-budget (één keer per maand). De melding bevat alleen aantallen en bedragen en gaat ook naar `ALERT_EMAIL`. Als de scheduler zelf stilstaat, komt er geen waarschuwing.

## 5. Achtergrondverwerking aanzetten (fase 1)

Met `RECEIPTS_ASYNC_EXTRACTION=false` (standaard) werkt alles zoals vóór fase 1: uitlezen gebeurt in het HTTP-verzoek. Zet de schakelaar pas aan als het volgende in de omgeving klopt:

1. `php artisan migrate --force` heeft migratie M1 (`2026_12_23_000001_add_background_processing_tables`) uitgevoerd. Vergelijk vooraf en achteraf het aantal bonnen en de totalen per gebruiker en status.
2. Er draait een **permanente worker**: `php artisan queue:work --tries=3 --timeout=120`, met `QUEUE_CONNECTION=database` en `DB_QUEUE_RETRY_AFTER=150`.
3. De **scheduler** draait elke minuut (`php artisan schedule:run`). Die voert `receipts:recover-extractions` uit: bonnen met een verlopen claim of zonder opgepakte taak gaan opnieuw in de wachtrij.
4. API en worker gebruiken dezelfde database, dezelfde `CACHE_STORE` (niet `file` bij meerdere servers) en dezelfde privéopslag.
5. Upload in staging een fictieve bon, herstart de worker terwijl die wordt uitgelezen en controleer dat de bon één keer op *Controleren* komt en dat `processing_runs` tokens bevat.

Terugdraaien kan zonder datamigratie: zet de schakelaar weer op `false`. Bonnen die op dat moment in `processing` staan, kun je dan opnieuw laten uitlezen.

**Lokaal testen met een echte worker, zonder kosten:** gebruik een kopie van de database (`DB_DATABASE`), zet `OPENAI_BASE_URL` naar een lokale nepserver, `OPENAI_API_KEY` op een nepwaarde en verlaag de time-outs (bijvoorbeeld `AI_REQUEST_TIME_LIMIT=10`, `DB_QUEUE_RETRY_AFTER=25`). Op Windows met Herd start je `php.exe` rechtstreeks; anders stopt `Stop-Process` alleen het tussenprogramma.


## 6. Bonnen mailen aanzetten (fase 6)

Ontvangen zit in elk Resend-abonnement, ook het gratis abonnement. Iedere ontvangen mail telt wel mee voor dezelfde limiet als verzonden mail (gratis: 3.000 per maand, 100 per dag). Zolang de variabelen leeg zijn, staat de functie uit en ziet niemand de kaart *Bonnen mailen*.

1. Kies het ontvangstdomein. Aanrader: het subdomein `in.mynumico.com`, zodat de mail van `mynumico.com` zelf ongemoeid blijft. In Resend: Domains → domein toevoegen of openen → *Receiving* aanzetten → het getoonde **MX-record** én het **DKIM-record** (TXT `resend._domainkey.in`) toevoegen bij de DNS van `mynumico.com` (Vercel DNS; de waarschuwing over de wildcard mag je bevestigen). Resend bewaart ontvangen mail pas als het hele domein *verified* is → *I've added the record* → wachten tot het groen is. Snel testen kan ook zonder DNS met het `<id>.resend.app`-adres (Emails → Receiving).
2. **Ophalen of webhook.** Op het gratis Resend-abonnement is de enige webhookplek al bezet door Laravel Cloud. Zet dan `INBOUND_EMAIL_POLL=true`: de scheduler (die al draait voor `receipts:recover-extractions`) haalt elke minuut nieuwe mail op, en sla stap 2b over. Een mail komt dan binnen ongeveer een minuut binnen.
   2b. Met een vrije webhookplek: Webhooks → *Add Webhook* → URL `https://api.mynumico.com/api/inbound/resend`, gebeurtenis `email.received`. Kopieer het *signing secret* (`whsec_…`).
3. In Laravel Cloud (Environment → Variables): `INBOUND_EMAIL_DOMAIN` en `INBOUND_EMAIL_POLL` of `RESEND_INBOUND_WEBHOOK_SECRET`. Controleer of `RESEND_KEY` ontvangen mail mag lezen; anders een sleutel met *Full access* in `RESEND_INBOUND_API_KEY`. Daarna opnieuw deployen.
4. Er moet een queue-worker draaien (zie §5): de webhook zet alleen een taak klaar.
5. Test: maak in Numico je adres aan, stuur vanaf je accountadres een mail met een pdf, en controleer dat die als bon onder *Controleren* komt en onder *Laatst ontvangen* staat.

Uitzetten: maak `INBOUND_EMAIL_POLL` en `RESEND_INBOUND_WEBHOOK_SECRET` leeg en deploy, of verwijder de webhook in Resend.

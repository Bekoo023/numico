# Externe diensten, hosting en environment variables

Wat Numico nodig heeft om buiten de ontwikkelmachine te draaien. **Niets hiervan is in fase 0 geactiveerd of betaald**; dat is een beslissing van de eigenaar.

## 1. Externe diensten

| Dienst | Nodig voor | Status | Kosten | Actie eigenaar |
|---|---|---|---|---|
| **Vercel** | Frontend (mynumico.com) | Actief | bestaand | `VITE_API_BASE_URL` instellen zodra de backend draait |
| **Hosting backend** (Laravel Cloud, of VPS + Laravel Forge) | API, queue-worker, scheduler, database, privéopslag | **Ontbreekt** | betaald | Kiezen in week 1; zie §2 |
| **OpenAI** | Bonnen uitlezen, assistent | Sleutel aanwezig, **tegoed op** (21 okt) | per gebruik | Tegoed aanvullen; maandbudget + melding bij 80% in het OpenAI-dashboard |
| **Mailprovider** (Postmark, Resend of Amazon SES — Laravel ondersteunt ze alle drie standaard) | Wachtwoordherstel, e-mailverificatie; fase 6 ook inkomende mail | **Ontbreekt** (`MAIL_MAILER=log`) | meestal gratis tot een paar duizend mails/maand | Account, afzenderdomein verifiëren (SPF/DKIM op mynumico.com) |
| **GitHub Actions** | CI | Workflow toegevoegd | gratis binnen de limieten | — |
| Inkomende mail-webhook (fase 6) | Bonnen doorsturen | Later | provider-afhankelijk | Beslissen in fase 6; bij voorkeur dezelfde provider |

Juridisch, ook vóór de eerste pilotgebruiker: een **privacyverklaring** die OpenAI als subverwerker noemt, de opslaglocatie en bewaartermijn vastlegt, en een **korte schriftelijke pilotafspraak**.

## 2. Hostingeisen

De gekozen omgeving moet:

1. PHP 8.3 met `mbstring`, `pdo` + driver van de gekozen database, `zip`, `fileinfo`, `curl`, `openssl`.
2. Een **permanente worker** draaien: `php artisan queue:work --tries=3 --timeout=120` (vanaf fase 1).
3. Een **scheduler** draaien: elke minuut `php artisan schedule:run` (vanaf fase 1).
4. **Privéopslag** die API en worker allebei lezen (gedeelde disk of S3-compatibele opslag), niet publiek bereikbaar.
5. Een database met **dagelijkse back-ups**, plus een geteste **hersteloperatie** (database én bestanden samen).
6. HTTPS op een eigen domein, bijvoorbeeld `api.mynumico.com`.

Uploadlimiet: PHP `upload_max_filesize ≥ 10M` en `post_max_size ≥ 12M` (zie `backend/public/.user.ini`).

### Eerste deploy, in volgorde

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env   # en vul de waarden uit §3 in
php artisan key:generate
php artisan migrate --force          # alleen additieve migraties
php artisan config:cache && php artisan route:cache
```

Daarna in Vercel `VITE_API_BASE_URL=https://api.mynumico.com` zetten en de frontend opnieuw deployen. Controleer: `https://api.mynumico.com/up` geeft 200, registreren en inloggen op mynumico.com werken, een herstelmail komt aan.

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
| `MAIL_MAILER` + provider-sleutel | bijv. `postmark` + `POSTMARK_TOKEN`, of `resend` + `RESEND_KEY` | Herstel- en verificatiemails |
| `MAIL_FROM_ADDRESS` | `no-reply@mynumico.com` | Moet bij de provider geverifieerd zijn |
| `OPENAI_API_KEY` | geheim | Alleen op de server |
| `OPENAI_MODEL` | `gpt-6-luna` | |
| `OPENAI_TIMEOUT`, `OPENAI_CONNECT_TIMEOUT`, `AI_REQUEST_TIME_LIMIT`, `AI_LOCK_SECONDS` | `100`, `10`, `120`, `180` | Samen aanpassen |
| `AI_QUOTA_PAUSE_MINUTES` | `15` | Pauze na `insufficient_quota` |
| `SANCTUM_EXPIRATION` | `43200` (30 dagen) | Levensduur van een login |
| `LOG_LEVEL` | `warning` | Geen documentinhoud of bankomschrijvingen in logs |

Bij `s3`: gebruik een privébucket zonder openbare toegang en vul `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION` en `AWS_BUCKET` in. Stel daarnaast `AWS_ENDPOINT` en zo nodig `AWS_USE_PATH_STYLE_ENDPOINT` in bij S3-compatibele opslag. Gebruik bij de standaardinstelling [Bucket owner enforced](https://docs.aws.amazon.com/AmazonS3/latest/userguide/about-object-ownership.html) van Amazon S3 ook `RECEIPTS_S3_BUCKET_OWNER_ENFORCED=true`. Gebruik dezelfde configuratie voor de API en worker. Gebruik nooit de schijf `public` voor bonnetjes.

Laat `RECEIPTS_DISK=local` staan zolang er nog bestanden op de lokale schijf staan die niet zijn overgezet. Kopieer en verifieer bestaande bestanden op hetzelfde relatieve pad vóór je wisselt; de instelling verplaatst geen bestanden. Test in staging met een voorbeeldbon: upload, lees terug na een redeploy, download als eigenaar en maak een ZIP-export. Reserveer voor externe opslag voldoende tijdelijke schijfruimte voor zowel de opgehaalde bestanden als de ZIP (samen tot circa 400 MB per export).

### Frontend (Vercel → Project Settings → Environment Variables)

| Variabele | Waarde | Waarom |
|---|---|---|
| `VITE_API_BASE_URL` | `https://api.mynumico.com` | **Verplicht.** Zonder deze waarde roept een productiebuild relatieve `/api`-paden aan en werkt niets. Wordt tijdens de build ingebakken: na wijzigen opnieuw deployen. |

### GitHub

Geen secrets nodig. CI gebruikt geen OpenAI-sleutel; alle HTTP-aanroepen in tests zijn gefaket.

## 4. Beheerdersmeldingen

Bij een opgebruikt AI-tegoed of een ongeldige sleutel schrijft de backend een `critical`-regel naar de log (maximaal één per 15 minuten bij quota). Laat de hosting die regels doorsturen naar e-mail of Slack (bijvoorbeeld via een log-kanaal in `config/logging.php`); anders ziet niemand ze. Dit is een instelling bij de host, geen codewijziging.

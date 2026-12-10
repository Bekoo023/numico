# Technische audit — fase 0

**Datum:** 10 december 2026 · **Branch:** `feature/autopilot-foundation` · **Basis:** `origin/main` @ `ed06516` (de commit uit het 90-dagenplan V2) plus het nog niet gecommitte dashboardwerk uit de werkmap.

Deze audit beschrijft wat er bij de start van fase 0 werkte, wat niet, en wat in deze branch is opgelost. Alles met **Opgelost** is gecontroleerd met een geautomatiseerde test of een herhaalbare controle (zie kolom *Bewijs*). Wat niet te verifiëren was, staat er expliciet bij.

---

## 1. Samenvatting

| | Bij de start | Na fase 0 |
|---|---|---|
| Productie (mynumico.com) bereikt een backend | **Nee** — de frontend roept `https://backend.test` aan | Nog steeds nee: wacht op hosting (§4.1) |
| Backendtests | 21, alleen lokaal | 39 (295 asserties), lokaal én in CI |
| Lint | 2 fouten | 0 |
| Bekende kwetsbaarheden in afhankelijkheden | composer: 14 pakketten · npm: 9 (1 kritiek) | 0 · 0 |
| Wachtwoordherstel / e-mailverificatie | Ontbreekt | Gebouwd en getest; mail vereist een mailprovider |
| Prijspagina | Belooft niet-bestaande functies | Toont alleen wat werkt |
| `insufficient_quota` | Bon → `failed`; elke nieuwe poging belt OpenAI opnieuw | Bon blijft wachten; OpenAI wordt 15 min niet aangeroepen; beheerder krijgt één `critical`-log |

**Conclusie:** de code is klaar voor fase 1. De pilot zelf kan pas starten als de punten in §4 (hosting, AI-tegoed, mailprovider, privacy) zijn geregeld; die vragen beslissingen of betalingen van de eigenaar.

---

## 2. Wat er is (inventaris)

**Frontend** — React 19, TypeScript 5.8, Vite 7, React Router 7, op Vercel (`frontend/vercel.json`). Publieke pagina's (home, prijzen, login, registratie) en een dashboard (overzicht, uploaden, bonnetjes, assistent, account). Sessie = Sanctum-token in `localStorage`.

**Backend** — Laravel 12, PHP 8.3, Sanctum-tokens, SQLite lokaal. Eigen gebruikerstabel `gebruikers` (niet `users`). Bonnen in `receipts`, chatberichten in `administration_messages`. Bestanden op de private `local`-disk.

**AI** — OpenAI Responses API via `App\Services\AdministrationAi`: bonnen uitlezen met Structured Outputs (strict JSON-schema) en een assistent met `web_search` beperkt tot belastingdienst.nl, overheid.nl en kvk.nl. `store: false`.

**Werkende functies (lokaal geverifieerd via tests):** registreren, inloggen, uitloggen, profiel wijzigen, uploaden (JPG/PNG/WebP/PDF, 10 MB, dubbel-detectie per gebruiker op SHA-256), AI-uitlezing, handmatig controleren/corrigeren, totalen per periode en valuta, ZIP-export met CSV en originelen, assistent met bronnen.

**Niet aanwezig:** queue-jobs (de `jobs`-tabel bestaat, maar niets gebruikt hem), scheduler-taken, bankimport, regels, mailinvoer, accountverwijdering, frontendtests.

---

## 3. Bevindingen

Ernst: **K** kritiek (product werkt niet of datalek) · **H** hoog (veiligheid of misleiding) · **M** middel · **L** laag.

### 3.1 Productie en infrastructuur

| # | Ernst | Bevinding | Status | Bewijs |
|---|---|---|---|---|
| P1 | K | De live bundle op mynumico.com bevat `https://backend.test/api`, een lokaal Herd-domein. `VITE_API_BASE_URL` is in Vercel niet gezet en de code viel stil terug op het dev-domein. Gevolg: inloggen, registreren en het hele dashboard werken in productie niet. | **Code opgelost**, productie open | `curl` van de live bundle (10 dec); productiebuild bevat nu 0× `backend.test` |
| P2 | K | Er draait geen publieke backend. `api.`, `backend.` en `app.mynumico.com` geven 404. | Open — eigenaar (§4.1) | `curl` op `/up` |
| P3 | H | CORS stond hard op `localhost`; een productie-origin kon niet zonder codewijziging. | Opgelost: `CORS_ALLOWED_ORIGINS` | `config/cors.php` |
| P4 | M | Achter een load balancer kloppen client-IP (rate limits), HTTPS-detectie en ondertekende links niet zonder trusted proxies. | Opgelost: `TRUSTED_PROXIES` | `bootstrap/app.php` |
| P5 | M | Productie-instellingen van Laravel (`APP_DEBUG`, `APP_ENV`, database, back-ups) zijn niet te controleren: er is geen productieomgeving. | Open — bij hosting | — |

### 3.2 Authenticatie en accounts

| # | Ernst | Bevinding | Status | Bewijs |
|---|---|---|---|---|
| A1 | H | Geen wachtwoordherstel. Een vergeten wachtwoord = verloren account. | Opgelost | `AuthTest::test_password_reset_*`, `test_forgot_password_*` |
| A2 | H | Geen e-mailverificatie; de kolom `email_verified_at` ontbrak zelfs (het model castte hem wel). | Opgelost; additieve migratie | `AuthTest::test_email_verification_*` |
| A3 | H | Geen rate limit op `/login` en `/register`: wachtwoorden raden kon onbeperkt. | Opgelost (10/min login, 5/min registratie en herstel) | `AuthTest::test_login_is_rate_limited` |
| A4 | H | API-tokens verliepen nooit (`sanctum.expiration = null`). | Opgelost: 30 dagen, instelbaar | `config/sanctum.php` |
| A5 | H | **Bug:** registreren met `Naam@Domein.nl` terwijl `naam@domein.nl` al bestaat gaf HTTP 500 (unieke-check op ruwe invoer, insert in kleine letters). | Opgelost | `AuthTest::test_registration_validates_input` |
| A6 | H | **Bug:** elke niet-ingelogde API-aanroep zonder `Accept: application/json` gaf HTTP 500 (`Route [login] not defined`). | Opgelost; API-fouten altijd JSON | `AuthTest::test_api_errors_are_json_*` |
| A7 | M | Minimaal 6 tekens voor een wachtwoord. | Opgelost: 10 (frontend en backend) | `AuthTest` |
| A8 | M | Aanhef verplicht; leeftijd was al optioneel. | Opgelost: beide optioneel, "Geen voorkeur" | `AuthTest::test_registration_works_without_*` |
| A9 | M | E-mail wijzigen behield de verificatiestatus van het oude adres. | Opgelost | `AuthTest::test_changing_email_requires_new_verification` |
| A10 | L | Inloggen trekt alle tokens in: één apparaat tegelijk. Bewuste keuze, wel merkbaar voor gebruikers met telefoon én laptop. | Ongewijzigd, gedocumenteerd | — |
| A11 | L | Token in `localStorage` is leesbaar bij XSS. Er zijn geen `dangerouslySetInnerHTML`/`innerHTML`/`eval` in de frontend; React escapet AI-tekst. Acceptabel voor de pilot. | Geaccepteerd risico | `git grep` |

### 3.3 Toegang tussen accounts

Alle bon-, export-, chat- en profielqueries lopen via `ReceiptController::owned()` of `where('user_id', …)`. Getest met een toegangsmatrix (`RegressionFlowTest::test_no_route_exposes_or_changes_another_accounts_data`) met echte tokens: lijst, zoeken, download, wijzigen, uitlezen, export, chatgeschiedenis, profiel (ook met een vervalst `id`) en e-mailovername. **Geen lekken gevonden.**

### 3.4 AI-integratie

| # | Ernst | Bevinding | Status | Bewijs |
|---|---|---|---|---|
| I1 | K | Het OpenAI-tegoed was op 21 oktober op (`insufficient_quota`). Niet opnieuw live getest: een echte aanroep kost geld en vereist jouw toestemming. | Open — eigenaar (§4.2) | `ADMINISTRATION.md` |
| I2 | H | Bij `insufficient_quota` werd de bon `failed` en kon iedereen opnieuw proberen, met elke keer een betaalde, kansloze aanroep. | Opgelost: bon blijft `uploaded` (wachtend) met melding; circuit breaker stopt alle AI-aanroepen 15 min; één `critical`-log per pauze | `test_exhausted_quota_*`, `test_quota_pause_expires_*` |
| I3 | M | Een ongeldige API-sleutel markeerde bonnen als `failed`, hoewel het document in orde is. | Opgelost: blijft wachten | `test_invalid_api_key_keeps_receipt_waiting` |
| I4 | M | Alle fouten waren een kale `RuntimeException`; tijdelijk en permanent waren niet te onderscheiden — nodig voor de retry-logica in fase 1. | Opgelost: `AiException` met `reason`, `isTemporary()`, `isConfiguration()` | `app/Services/AiException.php` |
| I5 | M | Uitlezen gebeurt synchroon in het HTTP-verzoek (tot 120 s). | Open — fase 1 (job) | — |
| I6 | M | Tokens en kosten per aanroep worden niet geregistreerd. | Open — fase 1 (`processing_runs`) | — |
| I7 | L | Model `gpt-6-luna` is niet live geverifieerd (zelfde reden als I1). | Open | — |
| — | ✓ | Goed: strict JSON-schema, validatie van AI-uitvoer, documenttekst als onbetrouwbare invoer, geen providerdetails naar de gebruiker, `store: false`, AI-data telt pas mee na menselijke bevestiging. | — | bestaande tests |

### 3.5 Queue en time-outs

| # | Ernst | Bevinding | Status |
|---|---|---|---|
| Q1 | M | `retry_after` was 90 s terwijl de AI-client 100 s mag wachten: een job zou dubbel kunnen draaien. | Opgelost: 150 s (plan: client 100 · job 120 · retry_after 150 · lock 180) |
| Q2 | M | `after_commit` stond uit: een job kan starten voordat de bon in de database staat. | Opgelost: `true` |
| Q3 | M | Time-outs stonden verspreid als losse getallen (120, 130). | Opgelost: `config/numico.php` |
| Q4 | L | Er zijn nog geen jobs; de configuratie is voorbereid op fase 1. Tests draaien met `QUEUE_CONNECTION=sync` — fase 1 moet ook met een echte worker testen. | Open — fase 1 |

### 3.6 Codekwaliteit en repository

| # | Ernst | Bevinding | Status |
|---|---|---|---|
| R1 | H | Afhankelijkheden met bekende kwetsbaarheden (o.a. header-injectie in Symfony Mailer/Mime — relevant nu er mail wordt verstuurd —, host-injectie in de URL-generator, Guzzle host confusion op de OpenAI-client, kritieke `tar` in de buildketen). | Opgelost binnen bestaande versiegrenzen; 0 advisories |
| R2 | M | Geen CI. | Opgelost: `.github/workflows/ci.yml` (tests, lint, build, secret-scan) — lokaal gesimuleerd op een schone checkout. De eerste run op GitHub startte niet: het GitHub-account is geblokkeerd door een betalingsprobleem |
| R3 | M | Dode code: `Auth/RegisterController` (verwees naar `users.name`), `app/Http/Controllers/Kernel.php` (verkeerde namespace, nooit geladen), dubbele `pages/AuthContext.tsx`. | Opgelost: verwijderd |
| R4 | L | `frontend/.git_disabled/`: een gecommitte kopie van een oude geneste repository (`Bekoo023/smartx`). Geen geheimen. | Opgelost: uit Git, staat in `.gitignore`; de map staat nog lokaal |
| R5 | L | 2 lintfouten. | Opgelost |
| R6 | L | Geen frontendtests (alleen typecheck, lint en build). | Open — fase 1 of later |
| R7 | L | `ADMINISTRATION.md` bevatte verouderde informatie (o.a. "root-.gitignore sluit backend uit"). | Bijgewerkt |
| — | ✓ | **Geheimen:** volledige Git-historie gescand (OpenAI-, AWS-, GitHub-sleutels, private keys, `APP_KEY`): niets gevonden. Alleen `.env.example` is ooit gecommit. CI blokkeert voortaan getrackte `.env`-bestanden en sleutelpatronen. | — |

### 3.7 Product en communicatie

| # | Ernst | Bevinding | Status |
|---|---|---|---|
| C1 | H | Prijspagina beloofde Exact- en Twinfield-integraties, multi-user, SLA, accountmanager, "onbeperkt"/"tot 100 bonnetjes", en prijzen voor abonnementen die niet af te sluiten zijn. | Opgelost: één Pilot-kaart met bestaande functies, één kaart "in ontwikkeling" zonder koopknop |
| C2 | H | Geen privacyverklaring; OpenAI verwerkt bonnen (en via de assistent gecontroleerde bongegevens) als subverwerker. | Open — eigenaar (§4.4) |
| C3 | M | Geen manier om een account en alle data te verwijderen (plan: "laat een tester bij vertrek zijn data verwijderen"). | Open — vóór de pilotstart (zie `PROGRESS.md`) |
| C4 | L | De homepage is feitelijk juist (geen beloftes over integraties). | Geen actie |

---

## 4. Wat de eigenaar moet regelen

Deze punten vragen een betaling, account of juridische beslissing. Details en env-variabelen: [`SETUP_AND_SERVICES.md`](SETUP_AND_SERVICES.md).

1. **Hosting** voor API, worker, scheduler en privéopslag (plan: Laravel Cloud of VPS + Forge). Daarna `VITE_API_BASE_URL` in Vercel, `CORS_ALLOWED_ORIGINS` en `FRONTEND_URL` in de backend, en een back-up-hersteltest.
2. **OpenAI-tegoed** aanvullen, een maandbudget met melding bij 80% instellen en één echte bon testen.
3. **Mailprovider** (bijv. Postmark, Resend of Amazon SES) met een geverifieerd afzenderdomein. Zonder provider worden herstel- en verificatiemails alleen gelogd.
4. **Privacyverklaring en pilotafspraak** (OpenAI als subverwerker, opslaglocatie, bewaartermijn).
5. **GitHub-account**: het betalingsprobleem oplossen; tot dan start GitHub Actions geen enkele job.
6. **Vijf pilotgebruikers** werven en hun bank en exportformaat vragen (nodig voor fase 4).

## 5. Controlebasis

Gelezen: alle bronbestanden in `backend/app`, `backend/routes`, `backend/config`, `backend/bootstrap`, `backend/database`, `backend/tests`, `frontend/src`, `frontend/vercel.json`, `ADMINISTRATION.md`, het 90-dagenplan V2. Uitgevoerd: `php artisan test`, `npm run lint`, `npm run build`, `composer audit`, `npm audit`, secret-scan van de volledige Git-historie, `curl` van mynumico.com en mogelijke backend-hostnamen, en een CI-simulatie op een schone checkout. Visueel gecontroleerd met headless Chrome tegen de productiebuild: prijzen, login, registratie, wachtwoord vergeten en herstellen, op 1440 en 600 px. **Niet** uitgevoerd: echte OpenAI-aanroepen (kosten), echte mailverzending (geen provider), visuele controle van de verificatiebanner in het dashboard (vereist een ingelogde sessie).
